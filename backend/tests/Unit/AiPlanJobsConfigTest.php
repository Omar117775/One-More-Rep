<?php

namespace Tests\Unit;

use App\Jobs\GenerateAiPlan;
use Tests\TestCase;

/** A queue job must never be handed to a second worker while it is still running: retry_after > job timeout. */
class AiPlanJobsConfigTest extends TestCase
{
    public function test_ai_queue_retry_after_exceeds_the_job_timeout(): void
    {
        $connection = (string) config('ai.plan_jobs.connection');

        $this->assertSame('database-ai', $connection);
        $this->assertSame('database', config("queue.connections.{$connection}.driver"));
        $this->assertSame('ai', config("queue.connections.{$connection}.queue"));
        $this->assertGreaterThan((int) config('ai.plan_jobs.timeout'), (int) config("queue.connections.{$connection}.retry_after"));
        $this->assertGreaterThan((int) config('ai.plan_jobs.call_timeout'), (int) config('ai.plan_jobs.timeout'));
    }

    public function test_job_uses_the_dedicated_connection_queue_and_timeout(): void
    {
        $job = new GenerateAiPlan('00000000-0000-4000-8000-000000000000');

        $this->assertSame('database-ai', $job->connection);
        $this->assertSame('ai', $job->queue);
        $this->assertSame((int) config('ai.plan_jobs.timeout'), $job->timeout);
        $this->assertSame(2, $job->tries);
        $this->assertSame(30, $job->backoff());
        $this->assertGreaterThan($job->timeout, (int) config('queue.connections.database-ai.retry_after'));
    }
}
