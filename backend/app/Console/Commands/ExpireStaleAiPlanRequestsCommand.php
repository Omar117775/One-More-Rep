<?php

namespace App\Console\Commands;

use App\Enums\Enums\AuditAction;
use App\Models\AiPlanRequest;
use App\Models\AuditLog;
use Illuminate\Console\Command;

/**
 * Fails AI plan requests stuck in queued/running past `ai.plan_jobs.stale_after` as `ai_timeout`. Dry run unless --apply.
 * Rows are only ever moved to `failed`, never deleted; the update is one conditional statement (safe to re-run and to run
 * while the API is live). Prints counts only, never user text.
 */
class ExpireStaleAiPlanRequestsCommand extends Command
{
    protected $signature = 'ai:plan-requests:expire-stale
        {--apply : Actually mark the stale requests failed (default is a dry run)}
        {--operator= : Who is running the cleanup (required with --apply; recorded in the audit log)}';

    protected $description = 'Fail stale queued/running AI plan requests as ai_timeout. Dry run unless --apply.';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $operator = trim((string) $this->option('operator'));

        if ($apply && ($operator === '' || mb_strlen($operator) > 80 || ! preg_match('/^[\p{L}\p{N} ._@-]+$/u', $operator))) {
            $this->error('--apply requires --operator="<name or email>" (max 80 characters: letters, digits, space . _ @ -).');

            return self::FAILURE;
        }

        $byStatus = AiPlanRequest::query()->stale()
            ->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status')
            ->map(fn ($n) => (int) $n)->all();

        $this->info('Stale open AI plan requests (older than '.AiPlanRequest::staleAfterSeconds().' s): '.array_sum($byStatus));
        foreach ([AiPlanRequest::STATUS_QUEUED, AiPlanRequest::STATUS_RUNNING] as $status) {
            $this->line("  {$status}: ".($byStatus[$status] ?? 0));
        }

        if (! $apply) {
            $this->warn('Dry run: no changes were made. Re-run with --apply --operator="<name>" to fail them.');

            return self::SUCCESS;
        }

        $failed = AiPlanRequest::expireStale();

        AuditLog::create([
            'actor_user_id' => null,
            'action' => AuditAction::AI_PLAN_REQUESTS_EXPIRED->value,
            'entity_type' => 'ai_plan_request',
            'entity_id' => null,
            'metadata' => ['count' => $failed, 'by_status_before' => $byStatus, 'error_code' => 'ai_timeout', 'operator' => $operator, 'host' => gethostname() ?: null, 'source' => 'console'],
            'created_at' => now(),
        ]);

        $this->info("Failed {$failed} stale AI plan request(s) as ai_timeout.");

        return self::SUCCESS;
    }
}
