<?php

namespace App\Console\Commands;

use App\Services\Nutrition\Food\RecipeDishImporter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

class ImportRecipeDishesCommand extends Command
{
    protected $signature = 'foods:import-recipes
        {--file= : Recipe dataset JSON (default database/data/recipe_dishes.json)}
        {--apply : Actually write the dishes (default is a dry run)}';

    protected $description = 'Import recipe-calculated dishes (values computed from USDA ingredients) as unreviewed recipe foods with pending aliases. Dry run unless --apply.';

    public function handle(RecipeDishImporter $importer): int
    {
        if (! Schema::hasTable('foods') || ! Schema::hasTable('recipe_ingredients')) {
            $this->error('The food tables are missing. Run the pending migrations first.');

            return self::FAILURE;
        }

        try {
            $dishes = $importer->load($this->option('file') ?: null);
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $apply = (bool) $this->option('apply');
        $stats = $importer->run($dishes, $apply);

        $this->table(['metric', 'count'], [
            ['dishes read', $stats['dishes_read']],
            ['invalid', $stats['dishes_invalid']],
            [$apply ? 'dishes created' : 'dishes to create', $stats['dishes_created']],
            ['skipped (already imported)', $stats['dishes_skipped_existing']],
            ['skipped (name used by another food)', $stats['dishes_skipped_name_taken']],
            ['skipped (missing USDA ingredients)', $stats['dishes_missing_ingredients']],
            ['skipped (energy inconsistent)', $stats['dishes_energy_inconsistent']],
            ['ingredient rows', $stats['ingredient_rows']],
            ['pending aliases', $stats['aliases_created']],
            ['portions', $stats['portions_created']],
            ['backfilled (sugars, saturated fat)', $stats['dishes_backfilled']],
        ]);

        foreach ($stats['problems'] as $problem) {
            $this->warn($problem);
        }
        if ($stats['missing_fdc_ids'] !== []) {
            $this->warn(count($stats['missing_fdc_ids']).' USDA ingredient(s) are not in the catalogue (import SR Legacy first): '.implode(', ', array_slice($stats['missing_fdc_ids'], 0, 30)));
        }

        $this->{$apply ? 'info' : 'warn'}($apply
            ? 'Dishes are saved unreviewed with pending aliases; review them in the food dashboard.'
            : 'Dry run: no changes were made. Re-run with --apply to import.');

        return $stats['dishes_invalid'] === 0 ? self::SUCCESS : self::FAILURE;
    }
}
