<?php

namespace App\Jobs;

use App\Models\KnowledgeDocument;
use App\Services\Knowledge\KnowledgeIndexer;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Throwable;

/**
 * Embeds one knowledge document in time-boxed slices (docs/architecture/NUTRITION_KNOWLEDGE_BASE.md, "Indexing queue").
 *
 * - Each queued run stops starting new batches after `ai.knowledge.slice_seconds` (default 20 s), so it always finishes
 *   inside the database queue's `retry_after` (90 s) and is never handed to a second worker while still running. When
 *   embeddings remain, it queues the next slice; the indexer resumes from the first chunk without a vector.
 * - At most one pending job per document (ShouldBeUniqueUntilProcessing) and never two running at once
 *   (WithoutOverlapping), so a double click, a resume command and a follow-up slice cannot index the same document twice.
 * - On the `sync` queue (no worker) the whole document is indexed in the request.
 * - Nothing becomes retrievable until every chunk has a vector and one transaction publishes the new version. If the
 *   queue gives up on the job, failed() marks only this version `failed`; the active version stays untouched.
 */
class IndexKnowledgeDocument implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    /** Overlap releases count as attempts; a real failure inside the indexer is recorded and never rethrown. */
    public int $tries = 5;

    /** Below the database queue's retry_after (90 s); a slice uses at most `slice_seconds` plus one embedding batch. */
    public int $timeout = 85;

    public int $uniqueFor = 3600;

    /** Longest slice allowed whatever the environment says: 20 s + 15 s slot wait + 45 s embedding < 85 s timeout. */
    public const MAX_SLICE_SECONDS = 20;

    /** @param  int  $slice  1 for the job an admin action dispatches; follow-up slices count up */
    public function __construct(public readonly int $documentId, public readonly int $slice = 1) {}

    /** Configured slice length, clamped to 1..MAX_SLICE_SECONDS so no environment value can outlive the queue window. */
    public static function sliceBudget(): int
    {
        return min(max(1, (int) config('ai.knowledge.slice_seconds', self::MAX_SLICE_SECONDS)), self::MAX_SLICE_SECONDS);
    }

    /** Every slice embeds at least one batch, so more slices than batches means the run is stuck. */
    public static function maxSlices(): int
    {
        return (int) ceil(max(1, (int) config('ai.knowledge.max_chunks', 4000)) / max(1, (int) config('ai.knowledge.batch_size', 16))) + 10;
    }

    public function uniqueId(): string
    {
        return 'knowledge-document:'.$this->documentId;
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping('knowledge-document:'.$this->documentId))->releaseAfter(30)->expireAfter($this->timeout + 15)];
    }

    public function handle(KnowledgeIndexer $indexer): void
    {
        if ($this->slice > self::maxSlices()) {
            $document = KnowledgeDocument::query()->find($this->documentId);
            if ($document !== null) {
                $indexer->fail($document, 'index_stalled');
            }

            return;
        }

        $sync = $this->job === null || $this->job->getConnectionName() === 'sync';
        $done = $indexer->index($this->documentId, $sync ? null : self::sliceBudget(), $this->slice === 1);

        if (! $done) {
            self::dispatch($this->documentId, $this->slice + 1);
        }
    }

    public function failed(?Throwable $exception): void
    {
        $document = KnowledgeDocument::query()->find($this->documentId);

        if ($document !== null) {
            app(KnowledgeIndexer::class)->fail($document, 'job_failed');
        }
    }
}
