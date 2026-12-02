<?php

namespace App\Console\Commands;

use App\Services\Nutrition\Food\ArabDishImporter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

class ImportArabDishesCommand extends Command
{
    protected $signature = 'foods:import-arab-dishes
        {file? : Dataset CSV (default database/data/arab_dishes.csv)}
        {--apply : Actually write the dishes (default is a dry run)}
        {--update-unreviewed : Also refresh existing, unreviewed, live dishes from the file (reviewed and deleted dishes are never touched)}';

    protected $description = 'Import the owner Arab dishes dataset as unreviewed estimate foods with pending aliases. Dry run unless --apply.';

    public function handle(ArabDishImporter $importer): int
    {
        if (! Schema::hasTable('foods') || ! Schema::hasTable('food_aliases') || ! Schema::hasTable('food_portions')) {
            $this->error('The food tables are missing. Run the pending migrations first.');

            return self::FAILURE;
        }

        $apply = (bool) $this->option('apply');
        $file = (string) ($this->argument('file') ?? database_path('data/arab_dishes.csv'));

        try {
            $stats = $importer->run($file, $apply, (bool) $this->option('update-unreviewed'));
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $rows = [];
        foreach ($stats as $metric => $value) {
            if ($metric !== 'problems') {
                $rows[] = [str_replace('_', ' ', $metric), $value];
            }
        }
        $this->table(['metric', 'count'], $rows);

        foreach (array_slice($stats['problems'], 0, 50) as $problem) {
            $this->warn($problem);
        }
        if (count($stats['problems']) > 50) {
            $this->warn('... and '.(count($stats['problems']) - 50).' more problems.');
        }

        if ($apply) {
            $this->info('Imported as unreviewed estimates; aliases are pending. Review the foods and aliases in /admin/foods and /admin/food-aliases.');
        } else {
            $this->warn('Dry run: no changes were made. Re-run with --apply (owner approval required) to import.');
        }

        return self::SUCCESS;
    }
}
