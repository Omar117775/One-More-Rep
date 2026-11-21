<?php

namespace Tests\Feature;

use App\Jobs\IndexKnowledgeDocument;
use App\Models\KnowledgeChunk;
use App\Models\KnowledgeDocument;
use App\Services\Knowledge\KnowledgeIndexer;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\CreatesKnowledge;
use Tests\Concerns\CreatesUsers;

/** Indexing on a real (database) queue: time-boxed slices, no duplicate jobs, safe failure, publish only when complete. */
class KnowledgeIndexingQueueTest extends FeatureTestCase
{
    use CreatesKnowledge;
    use CreatesUsers;

    private function indexingDocument(int $chunks): KnowledgeDocument
    {
        $this->useFakeEmbedder();
        $source = $this->makeSource();
        $texts = array_map(fn ($i) => "Synthetic fixture paragraph {$i} about protein.", range(1, $chunks));

        return $this->makeDocument($source, $texts, 'indexing', [], false);
    }

    public function test_a_time_boxed_slice_stops_early_publishes_nothing_and_the_next_slice_resumes(): void
    {
        $document = $this->indexingDocument(3);
        config(['ai.knowledge.batch_size' => 1]);
        $this->embedder->sleepMs = 1100;

        $done = app(KnowledgeIndexer::class)->index($document->id, 1);

        $this->assertFalse($done);
        $this->assertSame('indexing', $document->fresh()->status->value);
        $this->assertSame(1, KnowledgeChunk::query()->where('document_id', $document->id)->whereNotNull('embedding')->count());
        $this->assertFalse(KnowledgeChunk::query()->active()->exists(), 'a partly embedded version must never be retrievable');

        $this->embedder->sleepMs = 0;
        $this->assertTrue(app(KnowledgeIndexer::class)->index($document->id, 60));
        $this->assertSame('indexed', $document->fresh()->status->value);
        $this->assertSame(3, KnowledgeChunk::query()->active()->count());
        $this->assertSame(3, $this->embedder->calls, 'already embedded chunks are not embedded again');
    }

    public function test_an_unfinished_queued_slice_queues_exactly_one_follow_up_job(): void
    {
        $document = $this->indexingDocument(3);
        config(['ai.knowledge.batch_size' => 1, 'ai.knowledge.slice_seconds' => 1]);
        $this->embedder->sleepMs = 1100;
        Queue::fake();

        $job = new IndexKnowledgeDocument($document->id);
        $queueJob = \Mockery::mock(Job::class);
        $queueJob->shouldReceive('getConnectionName')->andReturn('database');
        $job->setJob($queueJob);
        $job->handle(app(KnowledgeIndexer::class));

        Queue::assertPushed(IndexKnowledgeDocument::class, 1);
        Queue::assertPushed(IndexKnowledgeDocument::class, fn ($pushed) => $pushed->documentId === $document->id);
        $this->assertSame('indexing', $document->fresh()->status->value);
    }

    public function test_on_the_sync_queue_the_whole_document_is_indexed_in_one_run(): void
    {
        $document = $this->indexingDocument(3);
        config(['ai.knowledge.batch_size' => 1, 'ai.knowledge.slice_seconds' => 1]);
        Queue::fake();

        (new IndexKnowledgeDocument($document->id))->handle(app(KnowledgeIndexer::class));

        Queue::assertNothingPushed();
        $this->assertSame('indexed', $document->fresh()->status->value);
    }

    public function test_jobs_are_unique_per_document_and_never_overlap_and_fit_the_queue_retry_window(): void
    {
        $job = new IndexKnowledgeDocument(42);

        $this->assertSame('knowledge-document:42', $job->uniqueId());
        $this->assertInstanceOf(ShouldBeUniqueUntilProcessing::class, $job);
        $this->assertInstanceOf(WithoutOverlapping::class, $job->middleware()[0]);
        $this->assertLessThan((int) config('queue.connections.database.retry_after'), $job->timeout);
        // slice + capped slot wait (15 s) + capped embedding timeout (45 s) stays under the job timeout
        $this->assertLessThan($job->timeout, (int) config('ai.knowledge.slice_seconds') + 15 + 45);

        // Dispatching twice while one is pending queues only one job (unique lock).
        $this->useFakeEmbedder();
        config(['queue.default' => 'database']);
        IndexKnowledgeDocument::dispatch(42);
        IndexKnowledgeDocument::dispatch(42);
        $this->assertSame(1, \DB::table('jobs')->count());
    }

    public function test_a_job_the_queue_gives_up_on_marks_only_that_version_failed(): void
    {
        $this->useFakeEmbedder();
        $source = $this->makeSource();
        $active = $this->makeDocument($source, ['Old version about protein.']);
        $pending = $this->makeDocument($source, ['New version about protein.'], 'indexing', [], false);

        (new IndexKnowledgeDocument($pending->id))->failed(new \RuntimeException('worker died'));

        $this->assertSame('failed', $pending->fresh()->status->value);
        $this->assertSame('job_failed', $pending->fresh()->error);
        $this->assertSame('indexed', $active->fresh()->status->value);
        $this->assertSame([$active->id], KnowledgeChunk::query()->active()->pluck('document_id')->unique()->values()->all());

        // An already indexed document is never downgraded by a late failure callback.
        (new IndexKnowledgeDocument($active->id))->failed(null);
        $this->assertSame('indexed', $active->fresh()->status->value);
    }

    public function test_every_slice_makes_progress_even_with_an_exhausted_budget(): void
    {
        $document = $this->indexingDocument(2);
        config(['ai.knowledge.batch_size' => 1]);
        $this->embedder->sleepMs = 1100;

        // The first check of a slice never stops it: one batch is always embedded.
        $this->assertFalse(app(KnowledgeIndexer::class)->index($document->id, 1));
        $this->assertSame(1, KnowledgeChunk::query()->where('document_id', $document->id)->whereNotNull('embedding')->count());
    }

    public function test_a_slice_chain_that_never_finishes_fails_as_stalled(): void
    {
        $document = $this->indexingDocument(1);
        Queue::fake();

        (new IndexKnowledgeDocument($document->id, IndexKnowledgeDocument::maxSlices() + 1))->handle(app(KnowledgeIndexer::class));

        Queue::assertNothingPushed();
        $this->assertSame('failed', $document->fresh()->status->value);
        $this->assertSame('index_stalled', $document->fresh()->error);
    }

    public function test_follow_up_slices_carry_an_increasing_slice_number(): void
    {
        $document = $this->indexingDocument(3);
        config(['ai.knowledge.batch_size' => 1, 'ai.knowledge.slice_seconds' => 1]);
        $this->embedder->sleepMs = 1100;
        Queue::fake();

        $job = new IndexKnowledgeDocument($document->id, 4);
        $queueJob = \Mockery::mock(Job::class);
        $queueJob->shouldReceive('getConnectionName')->andReturn('database');
        $job->setJob($queueJob);
        $job->handle(app(KnowledgeIndexer::class));

        Queue::assertPushed(IndexKnowledgeDocument::class, fn ($pushed) => $pushed->slice === 5);
    }

    public function test_an_embedding_model_change_mid_run_fails_instead_of_wiping_vectors(): void
    {
        $document = $this->indexingDocument(2);
        config(['ai.knowledge.batch_size' => 1]);
        $this->embedder->sleepMs = 1100;
        $this->assertFalse(app(KnowledgeIndexer::class)->index($document->id, 1)); // first slice with fake-embed

        config(['ai.knowledge.embed_model' => 'another-model']);
        $this->embedder->sleepMs = 0;
        $this->assertTrue(app(KnowledgeIndexer::class)->index($document->id, 60, false));

        $this->assertSame('failed', $document->fresh()->status->value);
        $this->assertSame('embedding_model_changed', $document->fresh()->error);
        $this->assertSame(1, KnowledgeChunk::query()->where('document_id', $document->id)->whereNotNull('embedding')->count());
    }

    public function test_an_environment_slice_length_is_clamped_to_the_safe_maximum(): void
    {
        $this->assertLessThan(85, IndexKnowledgeDocument::MAX_SLICE_SECONDS + 15 + 45);
        foreach ([600 => 20, 20 => 20, 5 => 5, 0 => 1, -3 => 1] as $configured => $expected) {
            config(['ai.knowledge.slice_seconds' => $configured]);
            $this->assertSame($expected, IndexKnowledgeDocument::sliceBudget(), "slice_seconds={$configured}");
        }
    }

    public function test_resume_command_requeues_only_documents_still_indexing(): void
    {
        $this->useFakeEmbedder();
        $source = $this->makeSource();
        $this->makeDocument($source, ['Indexed about protein.']);
        $stuck = $this->makeDocument($this->makeSource(), ['Stuck about protein.'], 'indexing', [], false);
        Queue::fake();

        $this->artisan('knowledge:resume-indexing')->assertSuccessful();

        Queue::assertPushed(IndexKnowledgeDocument::class, 1);
        Queue::assertPushed(IndexKnowledgeDocument::class, fn ($job) => $job->documentId === $stuck->id);
    }
}
