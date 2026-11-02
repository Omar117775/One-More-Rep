<?php

namespace App\Console\Commands;

use App\Models\WorkoutSession;
use App\Services\Achievements\AchievementService;
use Illuminate\Console\Command;

class BackfillAchievementsCommand extends Command
{
    protected $signature = 'achievements:backfill {--apply : Write the awards (default is a dry run)}';

    protected $description = 'Award achievements supported by existing data. Dry run unless --apply; idempotent.';

    public function handle(AchievementService $achievements): int
    {
        $apply = (bool) $this->option('apply');
        $users = 0;
        $counts = [];

        WorkoutSession::query()
            ->whereNotNull('completed_at')
            ->select('trainee_id')->distinct()->orderBy('trainee_id')
            ->pluck('trainee_id')
            ->each(function ($traineeId) use ($achievements, $apply, &$users, &$counts) {
                $keys = $apply
                    ? $achievements->evaluate((int) $traineeId)
                    : array_keys($achievements->pending((int) $traineeId));

                if ($keys !== []) {
                    $users++;
                }
                foreach ($keys as $key) {
                    $counts[$key] = ($counts[$key] ?? 0) + 1;
                }
            });

        ksort($counts);
        $verb = $apply ? 'Awarded' : 'Would award (dry run)';
        $this->info("{$verb}: ".array_sum($counts)." achievements to {$users} users.");
        foreach ($counts as $key => $total) {
            $this->line("  {$key}: {$total}");
        }

        if (! $apply) {
            $this->comment('Nothing was written. Re-run with --apply to award.');
        }

        return self::SUCCESS;
    }
}
