<?php

namespace App\Console\Commands;

use App\Services\Training\ExerciseCatalogImporter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

class ImportExerciseCatalogCommand extends Command
{
    protected $signature = 'exercises:import-catalog
        {--apply : Actually write the catalog (default is a dry run)}';

    protected $description = 'Import the workbook exercise catalog (categories, public exercises, links). Dry run unless --apply.';

    public function handle(ExerciseCatalogImporter $importer): int
    {
        if (! Schema::hasTable('exercise_categories') || ! Schema::hasTable('exercise_category_exercise')) {
            $this->error('Catalog tables are missing. Run the pending migrations first.');

            return self::FAILURE;
        }

        try {
            $rows = $importer->load();
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $plan = $importer->plan($rows);
        $this->table(['metric', 'count'], collect($plan)->map(fn ($v, $k) => [$k, $v])->values()->all());

        if (! $this->option('apply')) {
            $this->warn('Dry run: no changes were made. Re-run with --apply to import.');

            return self::SUCCESS;
        }

        $stats = $importer->apply($rows);
        $this->info(sprintf(
            'Imported: %d categories, %d exercises, %d links created; aliases filled on %d exercises.',
            $stats['categories_created'], $stats['exercises_created'], $stats['links_added'], $stats['aliases_filled']
        ));

        return self::SUCCESS;
    }
}
