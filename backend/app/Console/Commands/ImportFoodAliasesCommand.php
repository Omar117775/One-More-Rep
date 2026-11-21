<?php

namespace App\Console\Commands;

use App\Services\Nutrition\Food\FoodAliasImporter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

class ImportFoodAliasesCommand extends Command
{
    protected $signature = 'foods:import-aliases
        {file : Curated alias CSV (UTF-8, header fdc_id,alias,locale,note)}
        {--apply : Actually write the aliases (default is a dry run)}';

    protected $description = 'Import a curated food-alias list as PENDING aliases (an admin approves them). Dry run unless --apply.';

    public function handle(FoodAliasImporter $importer): int
    {
        if (! Schema::hasTable('food_aliases') || ! Schema::hasColumn('food_aliases', 'status')) {
            $this->error('The food_aliases review columns are missing. Run the pending migrations first.');

            return self::FAILURE;
        }

        $apply = (bool) $this->option('apply');

        try {
            $stats = $importer->run((string) $this->argument('file'), $apply);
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
            $this->info('Imported as pending aliases: searchable, but never auto-selected until an admin approves them (/admin/food-aliases).');
        } else {
            $this->warn('Dry run: no changes were made. Re-run with --apply to import.');
        }

        return self::SUCCESS;
    }
}
