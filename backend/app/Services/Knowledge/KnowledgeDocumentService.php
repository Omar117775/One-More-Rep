<?php

namespace App\Services\Knowledge;

use App\Enums\Enums\AuditAction;
use App\Enums\Enums\KnowledgeDocumentStatus;
use App\Enums\Enums\KnowledgeSourceStatus;
use App\Exceptions\ApiException;
use App\Jobs\IndexKnowledgeDocument;
use App\Models\KnowledgeChunk;
use App\Models\KnowledgeDocument;
use App\Models\KnowledgeSource;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Knowledge\Extraction\DocumentTextExtractor;
use App\Services\Knowledge\Extraction\KnowledgeExtractionException;
use App\Services\Knowledge\Retrieval\QueryTerms;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Document workflow: upload -> extract + chunk -> pending_review -> approve (queue indexing) -> indexed.
 * Files go to the private disk under a generated name (never the client's), are never served, and the client's
 * filename is stored only as sanitized display text. Every action is audited with ids/counts/codes, never content.
 *
 * Concurrency: every state transition runs in a transaction that locks the SOURCE row first and then the document row
 * (always in that order), and re-checks the status under the lock.
 */
class KnowledgeDocumentService
{
    /**
     * An `indexing` document whose heartbeat (`updated_at`, touched by the indexer after every embedded batch) is older
     * than this is treated as a dead run and may be retried. Far larger than one queue slice (about 85 s at most).
     */
    private const STALE_INDEXING_MINUTES = 30;

    /** Uploads in these states never block a re-upload of the same file. */
    private const NOT_LIVE_STATUSES = [KnowledgeDocumentStatus::FAILED, KnowledgeDocumentStatus::REJECTED];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly DocumentTextExtractor $extractor,
    ) {}

    public function upload(User $actor, KnowledgeSource $source, UploadedFile $file): KnowledgeDocument
    {
        if ($source->status === KnowledgeSourceStatus::RETIRED) {
            throw new ApiException(409, __('A retired source cannot receive documents.'), 'knowledge_conflict');
        }

        // Ephemeral hosting (Render free): the stored file would be lost at the next spin-down or redeploy.
        if (! config('filesystems.persistent', true)) {
            throw ValidationException::withMessages(['file' => __('File uploads are disabled on this server because it has no persistent storage.')]);
        }

        $extension = strtolower((string) $file->getClientOriginalExtension());
        $realPath = (string) $file->getRealPath();
        $sha = hash_file('sha256', $realPath);

        if ($sha === false) {
            throw ValidationException::withMessages(['file' => __('The file could not be read.')]);
        }

        $disk = (string) config('ai.knowledge.disk', 'local');
        $path = Storage::disk($disk)->putFileAs('knowledge/'.$source->id, $file, Str::uuid()->toString().'.'.$extension);

        if ($path === false) {
            throw new ApiException(500, __('The file could not be stored.'), 'knowledge_storage_failed');
        }

        try {
            $document = DB::transaction(function () use ($actor, $source, $file, $sha, $path) {
                $locked = $this->lockSource($source->id);

                if ($locked->status === KnowledgeSourceStatus::RETIRED) {
                    throw new ApiException(409, __('A retired source cannot receive documents.'), 'knowledge_conflict');
                }

                $this->assertNotDuplicate($locked, $sha);
                $version = (int) KnowledgeDocument::query()->where('source_id', $source->id)->max('version') + 1;

                $document = new KnowledgeDocument;
                $document->forceFill([
                    'source_id' => $source->id,
                    'version' => $version,
                    'original_filename' => $this->displayName((string) $file->getClientOriginalName()),
                    'storage_path' => $path,
                    'sha256' => $sha,
                    'mime' => mb_substr((string) $file->getMimeType(), 0, 100),
                    'byte_size' => max(1, (int) $file->getSize()),
                    'status' => KnowledgeDocumentStatus::UPLOADED->value,
                    'created_by' => $actor->id,
                ])->save();

                $this->audit->log($actor, AuditAction::KNOWLEDGE_DOCUMENT_UPLOADED->value, $document, [
                    'source_id' => $source->id, 'version' => $version, 'bytes' => $document->byte_size, 'sha256' => $sha,
                ]);

                return $document;
            });
        } catch (UniqueConstraintViolationException) {
            Storage::disk($disk)->delete($path);

            throw ValidationException::withMessages(['file' => __('This file was already uploaded for this source.')]);
        } catch (Throwable $e) {
            Storage::disk($disk)->delete($path);

            throw $e;
        }

        $this->extractAndChunk($document, $realPath, $extension);

        return $document->refresh();
    }

    /**
     * Approve the reviewed chunks and queue embedding + activation. Also the retry path of a failed (or dead) indexing
     * run. Every check is re-evaluated under the source and document locks, so a double click or two documents of one
     * source cannot both start: the loser gets 409 and only one job is dispatched.
     */
    public function approveAndIndex(User $actor, KnowledgeDocument $document): KnowledgeDocument
    {
        return DB::transaction(function () use ($actor, $document) {
            $source = $this->lockSource($document->source_id);
            $document = $this->lock($document);

            $retryable = $document->status === KnowledgeDocumentStatus::PENDING_REVIEW
                || ($document->status === KnowledgeDocumentStatus::FAILED && $document->chunks()->exists())
                || $this->isStaleIndexing($document);

            if (! $retryable) {
                throw new ApiException(409, __('This document is not waiting for review.'), 'knowledge_conflict');
            }

            if ($source->status !== KnowledgeSourceStatus::APPROVED) {
                throw new ApiException(409, __('The source must be approved before indexing.'), 'knowledge_conflict');
            }

            $this->assertNoRunningIndex($document);

            // A failed original can only come back if no live upload of the same file took its place (partial unique index).
            if ($document->status === KnowledgeDocumentStatus::FAILED && $document->reindex_of_id === null) {
                $this->assertNotDuplicate($source, $document->sha256, $document->id);
            }

            $document->forceFill([
                'status' => KnowledgeDocumentStatus::INDEXING->value,
                'error' => null,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
                'updated_at' => now(), // heartbeat: a retried (possibly stale) run starts a fresh window
            ])->save();

            $this->audit->log($actor, AuditAction::KNOWLEDGE_DOCUMENT_APPROVED->value, $document, ['source_id' => $document->source_id, 'version' => $document->version]);
            IndexKnowledgeDocument::dispatch($document->id)->afterCommit();

            return $document;
        })->refresh(); // on the sync queue the run has finished here; with a real queue this still reads `indexing`
    }

    public function reject(User $actor, KnowledgeDocument $document): KnowledgeDocument
    {
        return DB::transaction(function () use ($actor, $document) {
            $this->lockSource($document->source_id);
            $document = $this->lock($document);

            if (! in_array($document->status, [KnowledgeDocumentStatus::PENDING_REVIEW, KnowledgeDocumentStatus::FAILED], true)) {
                throw new ApiException(409, __('Only a document under review (or failed) can be rejected.'), 'knowledge_conflict');
            }

            $document->forceFill([
                'status' => KnowledgeDocumentStatus::REJECTED->value,
                'error' => null,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
            ])->save();

            $this->audit->log($actor, AuditAction::KNOWLEDGE_DOCUMENT_REJECTED->value, $document, ['source_id' => $document->source_id, 'version' => $document->version]);

            return $document;
        });
    }

    /**
     * New embedding run over already reviewed text (for example after changing the embedding model): a NEW document
     * version with copied chunks. The current indexed version is untouched until the new one is fully embedded.
     */
    public function reindex(User $actor, KnowledgeDocument $origin): KnowledgeDocument
    {
        $copy = DB::transaction(function () use ($actor, $origin) {
            $source = $this->lockSource($origin->source_id);
            $origin = $this->lock($origin);

            if (! in_array($origin->status, [KnowledgeDocumentStatus::INDEXED, KnowledgeDocumentStatus::SUPERSEDED], true)) {
                throw new ApiException(409, __('Only an indexed or superseded document can be re-indexed.'), 'knowledge_conflict');
            }

            if ($source->status !== KnowledgeSourceStatus::APPROVED) {
                throw new ApiException(409, __('The source must be approved before indexing.'), 'knowledge_conflict');
            }

            $this->assertNoRunningIndex($origin);

            $copy = new KnowledgeDocument;
            $copy->forceFill([
                'source_id' => $origin->source_id,
                'version' => (int) KnowledgeDocument::query()->where('source_id', $origin->source_id)->max('version') + 1,
                'reindex_of_id' => $origin->id,
                'original_filename' => $origin->original_filename,
                'storage_path' => $origin->storage_path,
                'sha256' => $origin->sha256,
                'mime' => $origin->mime,
                'byte_size' => $origin->byte_size,
                'page_count' => $origin->page_count,
                'status' => KnowledgeDocumentStatus::INDEXING->value,
                'created_by' => $actor->id,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
                'extracted_at' => $origin->extracted_at,
            ])->save();

            $now = now();
            KnowledgeChunk::query()->where('document_id', $origin->id)->orderBy('ordinal')
                ->select(['ordinal', 'page_start', 'page_end', 'heading', 'content', 'content_normalized', 'token_estimate', 'content_hash'])
                ->chunk(200, function ($rows) use ($copy, $now) {
                    DB::table('knowledge_chunks')->insert($rows->map(fn ($r) => [
                        'document_id' => $copy->id, 'ordinal' => $r->ordinal, 'page_start' => $r->page_start, 'page_end' => $r->page_end,
                        'heading' => $r->heading, 'content' => $r->content, 'content_normalized' => $r->content_normalized,
                        'token_estimate' => $r->token_estimate, 'content_hash' => $r->content_hash, 'embedding' => null,
                        'created_at' => $now, 'updated_at' => $now,
                    ])->all());
                });

            $this->audit->log($actor, AuditAction::KNOWLEDGE_DOCUMENT_REINDEX_REQUESTED->value, $copy, [
                'source_id' => $copy->source_id, 'version' => $copy->version, 'from_document_id' => $origin->id,
            ]);

            IndexKnowledgeDocument::dispatch($copy->id)->afterCommit();

            return $copy;
        });

        return $copy->refresh();
    }

    /**
     * Marks a document failed with a short machine code (never content) ONLY while it is still in one of `$fromStatuses`
     * (a single conditional UPDATE): a document that was meanwhile indexed, rejected or superseded is never overwritten.
     * Extraction failures pass `uploaded`; indexing failures use the default `indexing`.
     *
     * @param  list<KnowledgeDocumentStatus>  $fromStatuses
     * @return bool whether the document was changed
     */
    public function markFailed(KnowledgeDocument $document, string $code, array $fromStatuses = [KnowledgeDocumentStatus::INDEXING]): bool
    {
        $changed = KnowledgeDocument::query()
            ->whereKey($document->id)
            ->whereIn('status', array_map(fn (KnowledgeDocumentStatus $s) => $s->value, $fromStatuses))
            ->update(['status' => KnowledgeDocumentStatus::FAILED->value, 'error' => mb_substr($code, 0, 120), 'updated_at' => now()]) > 0;

        if ($changed) {
            $document->refresh();
        }

        return $changed;
    }

    private function failExtraction(KnowledgeDocument $document, string $code): void
    {
        // A document that failed extraction has no chunks and can never be retried: its private file is dead data.
        if ($this->markFailed($document, $code, [KnowledgeDocumentStatus::UPLOADED]) && $document->storage_path) {
            Storage::disk((string) config('ai.knowledge.disk', 'local'))->delete($document->storage_path);
        }
    }

    private function extractAndChunk(KnowledgeDocument $document, string $realPath, string $extension): void
    {
        try {
            $extracted = $this->extractor->extract($realPath, $extension);
            $chunks = array_values(array_filter(
                Chunker::fromConfig()->chunk($extracted['pages']),
                fn (Chunk $c) => preg_match('/[\p{L}\p{N}]/u', QueryTerms::normalize($c->content)) === 1, // symbol-only chunks are useless to both search modes
            ));

            if ($chunks === []) {
                throw new KnowledgeExtractionException('no_text');
            }

            if (count($chunks) > (int) config('ai.knowledge.max_chunks', 4000)) {
                throw new KnowledgeExtractionException('too_many_chunks');
            }
        } catch (KnowledgeExtractionException $e) {
            $this->failExtraction($document, $e->getMessage());

            return;
        } catch (Throwable) { // includes \Error (ValueError, TypeError): the document ends `failed`, never stuck in `uploaded`
            $this->failExtraction($document, 'extraction_failed');

            return;
        }

        try {
            DB::transaction(function () use ($document, $extracted, $chunks) {
                $now = now();

                foreach (array_chunk($chunks, 200) as $batch) {
                    DB::table('knowledge_chunks')->insert(array_map(fn (Chunk $c) => [
                        'document_id' => $document->id,
                        'ordinal' => $c->ordinal,
                        'page_start' => $c->pageStart,
                        'page_end' => $c->pageEnd,
                        'heading' => $c->heading,
                        'content' => $c->content,
                        'content_normalized' => QueryTerms::normalize($c->content),
                        'token_estimate' => max(1, (int) ceil(mb_strlen($c->content) / 4)),
                        'content_hash' => hash('sha256', $c->content),
                        'embedding' => null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ], $batch));
                }

                // Conditional: only a document still `uploaded` moves to review.
                $moved = KnowledgeDocument::query()->whereKey($document->id)
                    ->where('status', KnowledgeDocumentStatus::UPLOADED->value)
                    ->update(['status' => KnowledgeDocumentStatus::PENDING_REVIEW->value, 'page_count' => $extracted['page_count'], 'extracted_at' => $now, 'updated_at' => $now]);

                if ($moved === 0) {
                    throw new KnowledgeExtractionException('not_uploaded'); // rolls the chunks back
                }
            });
        } catch (QueryException|KnowledgeExtractionException) {
            $this->failExtraction($document, 'chunk_invalid');
        }
    }

    /** Row lock; only meaningful inside a transaction. Always taken source first, then document. */
    private function lockSource(int $sourceId): KnowledgeSource
    {
        return KnowledgeSource::query()->whereKey($sourceId)->lockForUpdate()->firstOrFail();
    }

    private function lock(KnowledgeDocument $document): KnowledgeDocument
    {
        return KnowledgeDocument::query()->whereKey($document->id)->lockForUpdate()->firstOrFail();
    }

    /** Evaluated under the source lock. A run whose heartbeat is older than the stale window does not count. */
    private function assertNoRunningIndex(KnowledgeDocument $document): void
    {
        $running = KnowledgeDocument::query()
            ->where('source_id', $document->source_id)
            ->where('status', KnowledgeDocumentStatus::INDEXING->value)
            ->where('id', '!=', $document->id)
            ->where('updated_at', '>=', now()->subMinutes(self::STALE_INDEXING_MINUTES))
            ->exists();

        if ($running) {
            throw new ApiException(409, __('Another version of this source is being indexed.'), 'knowledge_conflict');
        }
    }

    private function isStaleIndexing(KnowledgeDocument $document): bool
    {
        return $document->status === KnowledgeDocumentStatus::INDEXING
            && $document->updated_at !== null
            && $document->updated_at->lt(now()->subMinutes(self::STALE_INDEXING_MINUTES));
    }

    /**
     * Called under the source lock. A duplicate only counts while it is live: `failed` and `rejected` uploads never
     * block a re-upload, and an `uploaded` one older than `ai.knowledge.uploaded_stale_minutes` (a crashed extraction)
     * is marked failed first.
     */
    private function assertNotDuplicate(KnowledgeSource $source, string $sha, ?int $exceptId = null): void
    {
        $stale = now()->subMinutes(max(1, (int) config('ai.knowledge.uploaded_stale_minutes', 15)));

        KnowledgeDocument::query()
            ->where('source_id', $source->id)->where('sha256', $sha)->whereNull('reindex_of_id')
            ->where('status', KnowledgeDocumentStatus::UPLOADED->value)->where('updated_at', '<', $stale)
            ->update(['status' => KnowledgeDocumentStatus::FAILED->value, 'error' => 'extraction_abandoned', 'updated_at' => now()]);

        $exists = KnowledgeDocument::query()
            ->where('source_id', $source->id)->where('sha256', $sha)->whereNull('reindex_of_id')
            ->whereNotIn('status', array_map(fn (KnowledgeDocumentStatus $s) => $s->value, self::NOT_LIVE_STATUSES))
            ->when($exceptId !== null, fn ($q) => $q->where('id', '!=', $exceptId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages(['file' => __('This file was already uploaded for this source.')]);
        }
    }

    /** Display-only filename: base name, no control characters, bounded. */
    private function displayName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/[\p{C}]+/u', '', $name) ?? '';

        return mb_substr(trim($name) === '' ? 'document' : $name, 0, 200);
    }
}
