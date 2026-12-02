<?php

namespace App\Services\Knowledge;

use App\Enums\Enums\AuditAction;
use App\Enums\Enums\KnowledgeDocumentStatus;
use App\Enums\Enums\KnowledgeSourceStatus;
use App\Exceptions\AI\AiInvalidOutputException;
use App\Exceptions\ApiException;
use App\Models\KnowledgeChunk;
use App\Models\KnowledgeDocument;
use App\Models\KnowledgeSource;
use App\Services\Audit\AuditLogger;
use App\Services\Knowledge\Contracts\Embedder;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * One embedding run for a document in `indexing`. Chunks of THIS document are embedded batch by batch (a retry resumes
 * where it stopped); nothing is visible to retrieval until every chunk has a vector and a single transaction marks this
 * document `indexed` and the source's previous indexed version `superseded`. Any failure marks only this document
 * `failed` with a short code: the previous version stays active and untouched. Never logs content.
 */
class KnowledgeIndexer
{
    public function __construct(
        private readonly Embedder $embedder,
        private readonly KnowledgeDocumentService $documents,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  int|null  $budgetSeconds  stop starting new batches after this many seconds (queued runs stay inside the
     *                                   queue's retry window and continue in a follow-up job); null = run to completion
     * @return bool true when nothing is left to do for this document (indexed, failed or not indexing); false when
     *              embeddings remain and another slice must run
     */
    public function index(int $documentId, ?int $budgetSeconds = null, bool $firstSlice = true): bool
    {
        $document = KnowledgeDocument::query()->find($documentId);

        if ($document === null || $document->status !== KnowledgeDocumentStatus::INDEXING) {
            return true;
        }

        try {
            return $this->run($document, $budgetSeconds === null ? null : microtime(true) + max(1, $budgetSeconds), $firstSlice);
        } catch (Throwable $e) {
            $this->fail($document, $this->codeFor($e));

            return true;
        }
    }

    /** Marks a document still in `indexing` as failed (e.g. the queue gave up on its job). The active version is untouched. */
    public function fail(KnowledgeDocument $document, string $code): void
    {
        // Conditional UPDATE (status must still be `indexing`): an indexed, rejected or superseded document is never touched.
        if (! $this->documents->markFailed($document, $code, [KnowledgeDocumentStatus::INDEXING])) {
            return;
        }

        $this->audit->log(null, AuditAction::KNOWLEDGE_DOCUMENT_INDEX_FAILED->value, $document, ['source_id' => $document->source_id, 'version' => $document->version, 'code' => $code]);
    }

    private function run(KnowledgeDocument $document, ?float $deadline, bool $firstSlice): bool
    {
        $this->assertSourceApproved($document->source_id);

        $model = $this->embedder->model();
        $dims = $this->embedder->dimensions();

        // Under the source + document locks (same order as the service) and only while still `indexing`: vectors of
        // another model must never be mixed with this run's, and nobody else may be changing the document meanwhile.
        $document = DB::transaction(function () use ($document, $model, $dims, $firstSlice) {
            KnowledgeSource::query()->whereKey($document->source_id)->lockForUpdate()->first();
            $current = KnowledgeDocument::query()->whereKey($document->id)->lockForUpdate()->firstOrFail();

            if ($current->status !== KnowledgeDocumentStatus::INDEXING) {
                throw new RuntimeException('not_indexing');
            }

            if ($current->embedding_model !== null && ($current->embedding_model !== $model || $current->embedding_dims !== $dims)) {
                // A model change is only legitimate when a run starts (e.g. an admin retry after changing the model).
                // Mid-run it means two workers disagree: fail instead of wiping each other's vectors forever.
                if (! $firstSlice) {
                    throw new RuntimeException('embedding_model_changed');
                }
                KnowledgeChunk::query()->where('document_id', $current->id)->update(['embedding' => null]);
            }

            $current->forceFill(['embedding_model' => $model, 'embedding_dims' => $dims, 'updated_at' => now()])->save();

            return $current;
        });

        $batchSize = max(1, (int) config('ai.knowledge.batch_size', 16));
        $wait = (int) config('ai.knowledge.index_wait_ms', 60000);
        $timeout = (int) config('ai.knowledge.embed_timeout', 60);
        if ($deadline !== null) {
            // Queued slice: slice budget + slot wait + one embedding call must stay under the job timeout (85 s).
            $wait = min($wait, 15000);
            $timeout = min($timeout, 45);
        }

        $batchesThisSlice = 0;
        while (true) {
            // No embedding service (NullEmbedder): chunks are published without vectors; retrieval is keyword-only.
            if ($this->embedder instanceof NullEmbedder) {
                break;
            }

            $batch = KnowledgeChunk::query()
                ->where('document_id', $document->id)->whereNull('embedding')
                ->orderBy('id')->limit($batchSize)->get(['id', 'content']);

            if ($batch->isEmpty()) {
                break;
            }

            // Every slice embeds at least one batch (guaranteed progress, so the slice chain always terminates).
            if ($deadline !== null && $batchesThisSlice > 0 && microtime(true) >= $deadline) {
                return false; // budget used up: the job queues the next slice; nothing is published yet
            }

            $vectors = $this->embedder->embed($batch->pluck('content')->all(), $wait, $timeout);

            DB::transaction(function () use ($batch, $vectors, $document) {
                foreach ($batch->values() as $i => $chunk) {
                    DB::table('knowledge_chunks')->where('id', $chunk->id)->update(['embedding' => EmbeddingCodec::encode($vectors[$i]), 'updated_at' => now()]);
                }

                // Heartbeat: stale-run detection reads the document's updated_at, so every embedded batch refreshes it.
                $alive = DB::table('knowledge_documents')->where('id', $document->id)->where('status', KnowledgeDocumentStatus::INDEXING->value)
                    ->update(['updated_at' => now()]);

                if ($alive === 0) {
                    throw new RuntimeException('not_indexing'); // rejected/failed meanwhile: stop, change nothing
                }
            });
            $batchesThisSlice++;
        }

        if ((! $this->embedder instanceof NullEmbedder && KnowledgeChunk::query()->where('document_id', $document->id)->whereNull('embedding')->exists())
            || ! KnowledgeChunk::query()->where('document_id', $document->id)->exists()) {
            throw new RuntimeException('incomplete_embeddings');
        }

        DB::transaction(function () use ($document, $model, $dims) {
            // Same lock order as every other path (source, then document) so publish can never deadlock with reject/approve.
            KnowledgeSource::query()->whereKey($document->source_id)->lockForUpdate()->first();
            $current = KnowledgeDocument::query()->whereKey($document->id)->lockForUpdate()->firstOrFail();

            if ($current->status !== KnowledgeDocumentStatus::INDEXING) {
                throw new RuntimeException('not_indexing');
            }

            $this->assertSourceApproved($current->source_id);

            // Order matters for the one-indexed-per-source unique index: retire the old version first.
            KnowledgeDocument::query()
                ->where('source_id', $current->source_id)->where('status', KnowledgeDocumentStatus::INDEXED->value)->where('id', '!=', $current->id)
                ->update(['status' => KnowledgeDocumentStatus::SUPERSEDED->value, 'superseded_at' => now(), 'updated_at' => now()]);

            $current->forceFill([
                'status' => KnowledgeDocumentStatus::INDEXED->value,
                'indexed_at' => now(),
                'embedding_model' => $model,
                'embedding_dims' => $dims,
                'error' => null,
            ])->save();
        });

        $chunks = KnowledgeChunk::query()->where('document_id', $document->id)->count();
        $this->audit->log(null, AuditAction::KNOWLEDGE_DOCUMENT_INDEXED->value, $document, [
            'source_id' => $document->source_id, 'version' => $document->version, 'chunks' => $chunks, 'model' => $model, 'dims' => $dims,
        ]);

        return true;
    }

    private function assertSourceApproved(int $sourceId): void
    {
        $source = KnowledgeSource::query()->find($sourceId);

        if ($source === null || $source->status !== KnowledgeSourceStatus::APPROVED) {
            throw new RuntimeException('source_not_approved');
        }
    }

    /** Short machine code stored on the document; never an exception message that could carry content. */
    private function codeFor(Throwable $e): string
    {
        if ($e instanceof AiInvalidOutputException) {
            return 'embedding_invalid';
        }

        if ($e instanceof ApiException) {
            return 'embedding_unavailable';
        }

        return in_array($e->getMessage(), ['source_not_approved', 'incomplete_embeddings', 'not_indexing', 'job_failed', 'embedding_model_changed'], true) ? $e->getMessage() : 'unexpected_error';
    }
}
