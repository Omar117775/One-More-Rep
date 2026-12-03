<?php

namespace App\Console\Commands;

use App\Services\Training\ExerciseArabicImporter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

class ImportExerciseArabicCommand extends Command
{
    protected $signature = 'exercises:import-arabic
        {--apply : Actually write the content (default is a dry run)}
        {--operator= : Who is running the import (required with --apply; recorded in the audit log)}
        {--file= : Path to the Arabic content JSON (default database/data/exercise_content_ar.json)}';

    protected $description = 'Fill empty Arabic exercise and category fields as Arabic draft content. Dry run unless --apply.';

    public function handle(ExerciseArabicImporter $importer): int
    {
        if (! Schema::hasColumn('exercises', 'content_ar_status')) {
            $this->error('Arabic exercise columns are missing. Run the pending migrations first.');

            return self::FAILURE;
        }

        try {
            $data = $importer->load($this->option('file') ?: null);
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

        $stats = $importer->run($data, $apply, $operator !== '' ? $operator : null);

        $this->table(['metric', 'count'], [
            ['entries', $stats['entries']],
            ['invalid', count($stats['invalid'])],
            ['unknown names', count($stats['unknown_names'])],
            ['matched exercises', $stats['matched']],
            ['skipped (Arabic reviewed)', $stats['skipped_reviewed']],
            ['unchanged', $stats['unchanged']],
            [$apply ? 'exercises updated' : 'exercises to update', $stats['exercises_to_update']],
            [$apply ? 'fields filled' : 'fields to fill', $stats['fields_to_fill']],
            [$apply ? 'categories updated' : 'categories to update', $stats['categories_to_update']],
            ['unknown categories', count($stats['unknown_categories'])],
        ]);

        foreach ($stats['invalid'] as $invalid) {
            $this->warn("Invalid entry {$invalid['name']}: ".implode(' ', $invalid['errors']));
        }
        foreach ($stats['unknown_names'] as $name) {
            $this->warn("Unknown exercise name: {$name}");
        }
        foreach ($stats['unknown_categories'] as $slug) {
            $this->warn("Unknown category slug: {$slug}");
        }

        $this->{$apply ? 'info' : 'warn'}($apply
            ? 'Arabic content is saved as Arabic draft; it is never marked reviewed automatically.'
            : 'Dry run: no changes were made. Re-run with --apply to import.');

        return $stats['invalid'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
