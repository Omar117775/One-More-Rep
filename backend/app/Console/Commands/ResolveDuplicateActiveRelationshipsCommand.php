<?php

namespace App\Console\Commands;

use App\Services\Relationships\DuplicateActiveRelationshipResolver;
use Illuminate\Console\Command;

class ResolveDuplicateActiveRelationshipsCommand extends Command
{
    protected $signature = 'relationships:resolve-active-duplicates
        {--apply : Actually end the duplicate relationships (default is a dry run)}
        {--force : Skip the confirmation prompt when applying}';

    protected $description = 'Find trainees with several active coach relationships and end all but one (dry run unless --apply).';

    public function handle(DuplicateActiveRelationshipResolver $resolver): int
    {
        $plan = $resolver->plan();

        if ($plan === []) {
            $this->info('No trainees with multiple active relationships.');

            return self::SUCCESS;
        }

        $this->table(
            ['trainee_id', 'active_relationship_ids', 'coach_ids', 'types', 'retained_id', 'end_ids'],
            array_map(fn (array $entry) => [
                $entry['trainee_id'],
                implode(',', array_column($entry['active'], 'id')),
                implode(',', array_column($entry['active'], 'coach_id')),
                implode(',', array_column($entry['active'], 'type')),
                $entry['retained_id'],
                implode(',', $entry['end_ids']),
            ], $plan)
        );

        $toEnd = array_sum(array_map(fn (array $entry) => count($entry['end_ids']), $plan));
        $this->line(sprintf('%d trainee(s) affected, %d relationship(s) to end.', count($plan), $toEnd));

        if (! $this->option('apply')) {
            $this->warn('Dry run: no changes were made. Re-run with --apply to end the listed relationships.');

            return self::SUCCESS;
        }

        if (! $this->option('force')) {
            if (! $this->input->isInteractive()) {
                $this->error('Refusing to apply without confirmation. Re-run interactively or pass --force.');

                return self::FAILURE;
            }

            if (! $this->confirm("End {$toEnd} relationship(s) now? Nothing will be deleted.")) {
                $this->warn('Aborted. No changes were made.');

                return self::FAILURE;
            }
        }

        $ended = $resolver->apply();
        $this->info("Ended {$ended} duplicate active relationship(s).");

        return self::SUCCESS;
    }
}
