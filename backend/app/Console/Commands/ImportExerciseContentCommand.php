<?php

namespace App\Console\Commands;

use App\Services\Training\ExerciseContentImporter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

class ImportExerciseContentCommand extends Command
{
    protected $signature = 'exercises:import-content
        {--apply : Actually write the content (default is a dry run)}
        {--operator= : Who is running the import (required with --apply; recorded in the audit log)}
        {--file= : Path to the content JSON (default database/data/exercise_content.json)}';

    protected $description = 'Fill empty exercise detail fields from the drafted content file as draft content. Dry run unless --apply.';

    public function handle(ExerciseContentImporter $importer): int
    {
        if (! Schema::hasColumn('exercises', 'content_status')) {
            $this->error('Exercise detail columns are missing. Run the pending migrations first.');

            return self::FAILURE;
        }

        try {
            $entries = $importer->load($this->option('file') ?: null);
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $apply = (bool) $this->option('apply');
        $operator = trim((string) $this->option('operator'));
        if ($apply && ($operator === '' || mb_strlen($operator) > 80 || ! preg_match('/^[\p{L}\p{N} ._@-]+$/u', $operator))) {
            $this->error('--apply requires --operator="<name or email>" (max 80 characters: letters, digits, space . _ @ -).');

            return self::FAILURE;
        }

        $stats = $importer->run($entries, $apply, $operator !== '' ? $operator : null);

        $this->table(['metric', 'count'], [
            ['entries', $stats['entries']],
            ['invalid', count($stats['invalid'])],
            ['unknown names', count($stats['unknown_names'])],
            ['matched exercises', $stats['matched']],
            ['skipped (reviewed)', $stats['skipped_reviewed']],
            ['unchanged', $stats['unchanged']],
            [$apply ? 'exercises updated' : 'exercises to update', $stats['exercises_to_update']],
            [$apply ? 'fields filled' : 'fields to fill', $stats['fields_to_fill']],
        ]);

        foreach ($stats['invalid'] as $invalid) {
            $this->warn("Invalid entry {$invalid['name']}: ".implode(' ', $invalid['errors']));
        }
        foreach ($stats['unknown_names'] as $name) {
            $this->warn("Unknown exercise name: {$name}");
        }

        if (! $apply) {
            $this->warn('Dry run: no changes were made. Re-run with --apply to import.');
        } else {
            $this->info('Imported content is saved as draft; it is never marked reviewed automatically.');
        }

        return $stats['invalid'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
