<?php

namespace App\Console\Commands;

use App\Models\AiPlanRequest;
use Illuminate\Console\Command;

/**
 * Marks AI plan requests that stayed queued/running for more than retry_after x 2 seconds as failed/ai_timeout
 * (a crashed or stopped worker). Rows are only ever moved to `failed`, never deleted.
 */
class SweepAiPlanRequestsCommand extends Command
{
    protected $signature = 'ai:sweep-plan-requests';

    protected $description = 'Fail AI plan requests stuck in queued/running for longer than twice the AI queue retry_after.';

    public function handle(): int
    {
        $retryAfter = (int) config('queue.connections.'.config('ai.plan_jobs.connection', 'database-ai').'.retry_after', 660);
        // running: a worker that has not finished within retry_after x 2 of starting is gone. queued: allow a longer backlog (x 3).
        $runningCutoff = now()->subSeconds(max(60, $retryAfter * 2));
        $queuedCutoff = now()->subSeconds(max(90, $retryAfter * 3));

        $count = AiPlanRequest::query()
            ->where(function ($q) use ($runningCutoff, $queuedCutoff) {
                $q->where(fn ($r) => $r->where('status', AiPlanRequest::STATUS_RUNNING)->whereRaw('COALESCE(started_at, created_at) < ?', [$runningCutoff]))
                    ->orWhere(fn ($r) => $r->where('status', AiPlanRequest::STATUS_QUEUED)->whereRaw('COALESCE(started_at, created_at) < ?', [$queuedCutoff]));
            })
            ->update([
                'status' => AiPlanRequest::STATUS_FAILED,
                'error_code' => 'ai_timeout',
                'finished_at' => now(),
                'updated_at' => now(),
            ]);

        $this->info("Failed {$count} stale AI plan request(s).");

        return self::SUCCESS;
    }
}
