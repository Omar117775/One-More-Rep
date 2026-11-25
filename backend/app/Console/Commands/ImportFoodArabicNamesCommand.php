<?php

namespace App\Console\Commands;

use App\Services\Nutrition\Food\FoodArabicNameImporter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use RuntimeException;

class ImportFoodArabicNamesCommand extends Command
{
    protected $signature = 'foods:import-arabic-names
        {foods? : Food names CSV (default database/data/food_names_ar.csv)}
        {--portions= : Portion label CSV (default database/data/food_portion_names_ar.csv; "none" to skip)}
        {--apply : Actually write the names (default is a dry run)}
        {--overwrite : Replace Arabic names that differ from the file (default keeps existing ones, e.g. typed by an admin)}';

    protected $description = 'Apply curated Arabic display names to foods and portions (names only; nutrition is never touched). Dry run unless --apply.';

    public function handle(FoodArabicNameImporter $importer): int
    {
        if (! Schema::hasTable('foods') || ! Schema::hasColumn('foods', 'name_ar') || ! Schema::hasColumn('food_portions', 'name_ar')) {
            $this->error('The foods tables or their name_ar columns are missing. Run the pending migrations first.');

            return self::FAILURE;
        }

        $foods = (string) ($this->argument('foods') ?: database_path('data/food_names_ar.csv'));
        $portionsOption = $this->option('portions');
        $portions = $portionsOption === 'none' ? null : (string) ($portionsOption ?: database_path('data/food_portion_names_ar.csv'));
        $apply = (bool) $this->option('apply');

        try {
            $stats = $importer->run($foods, $portions, $apply, (bool) $this->option('overwrite'));
        } catch (InvalidArgumentException|RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $rows = [];
        foreach ($stats as $metric => $value) {
            if (! in_array($metric, ['problems', 'medium', 'integrity'], true)) {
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
        $this->line(count($stats['medium']).' medium-confidence translations (see the note column of the file).');

        if (isset($stats['integrity'])) {
            $before = $stats['integrity']['before'];
            $after = $stats['integrity']['after'];
            $this->table(['integrity', 'before', 'after'], array_map(
                fn (string $key) => [$key, $before['counts'][$key], $after['counts'][$key]],
                array_keys($before['counts'])
            ));
            foreach ($before['fingerprints'] as $name => $hash) {
                $this->line("fingerprint {$name}: ".($hash === $after['fingerprints'][$name] ? 'IDENTICAL' : 'CHANGED')." ({$hash})");
            }
        }

        if ($apply) {
            $this->info('Applied. Only Arabic names were written; nutrition values, English names and portion weights are unchanged (verified in the same transaction).');
        } else {
            $this->warn('Dry run: no changes were made. Re-run with --apply to write the names.');
        }

        return self::SUCCESS;
    }
}
