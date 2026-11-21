<?php

namespace App\Console\Commands;

use App\Services\Nutrition\Food\UsdaFoodImporter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

class ImportUsdaFoodsCommand extends Command
{
    protected $signature = 'foods:import-usda
        {path : Local FoodData Central export: a CSV export directory, a Foundation Foods JSON file, or a directory holding either}
        {--apply : Actually write the foods (default is a dry run)}
        {--limit= : Import at most this many foods}
        {--release= : Dataset release identifier to record (default: derived from the official file name)}
        {--dataset-type= : fndds|foundation hint for a JSON file whose name is not the official one (e.g. surveyDownload.json; its top key is also sniffed)}
        {--approved-dataset= : Owner approval token required to --apply a gated dataset (fndds)}
        {--negative-carbs-as-zero : Store a slightly negative USDA carbohydrate-by-difference (>= -5 g) as 0, recording the original value}';

    protected $description = 'Import USDA FoodData Central (Foundation JSON/CSV, SR Legacy CSV) exports from a local path. Dry run unless --apply. Nothing is downloaded.';

    public function handle(UsdaFoodImporter $importer): int
    {
        if (! Schema::hasTable('foods')) {
            $this->error('The foods table is missing. Run the pending migrations first.');

            return self::FAILURE;
        }

        $limit = $this->option('limit');
        if ($limit !== null && (! ctype_digit((string) $limit) || (int) $limit < 1)) {
            $this->error('--limit must be a positive integer.');

            return self::FAILURE;
        }

        // JSON exports are decoded in memory (Foundation ~9 MB file, ~100 MB peak; FNDDS ~66 MB file needs far more). PHP CLI
        // defaults to 128M, so raise the limit for this operator command only: max(512M, 20 x file size), capped at 3G.
        // Never lowered, and "unlimited" (-1) is left alone.
        $this->ensureMemoryLimit($this->memoryNeeded((string) $this->argument('path')));

        $apply = (bool) $this->option('apply');

        try {
            $release = $this->option('release');
            $stats = $importer->run((string) $this->argument('path'), $apply, $limit !== null ? (int) $limit : null, is_string($release) ? $release : null, (bool) $this->option('negative-carbs-as-zero'), is_string($this->option('dataset-type')) ? $this->option('dataset-type') : null, is_string($this->option('approved-dataset')) ? $this->option('approved-dataset') : null);
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $rows = [];
        foreach ($stats as $metric => $value) {
            if (! in_array($metric, ['problems', 'adjustments'], true)) {
                $rows[] = [str_replace('_', ' ', $metric), $value];
            }
        }
        $this->table(['metric', 'count'], $rows);

        foreach ($stats['adjustments'] as $adjustment) {
            $this->line("Adjusted FDC {$adjustment['fdc_id']} ({$adjustment['description']}): {$adjustment['field']} {$adjustment['original']} -> {$adjustment['stored']} ({$adjustment['reason']}).");
        }

        foreach (array_slice($stats['problems'], 0, 20) as $problem) {
            $this->warn($problem);
        }
        if (count($stats['problems']) > 20) {
            $this->warn('... and '.(count($stats['problems']) - 20).' more skipped foods.');
        }

        if ($apply) {
            $this->info('Imported. Foods are measured data from USDA (CC0) and unreviewed until an admin reviews them.');
        } else {
            $this->warn('Dry run: no changes were made. Re-run with --apply to import.');
        }

        return self::SUCCESS;
    }

    private function memoryNeeded(string $path): int
    {
        $size = 0;
        $files = is_file($path) ? [$path] : (is_dir($path) ? array_merge(glob(rtrim($path, '/\\').'/*.json') ?: [], glob(rtrim($path, '/\\').'/*/*.json') ?: []) : []);
        foreach ($files as $file) {
            $size = max($size, (int) @filesize($file));
        }

        return (int) min(3 * 1024 ** 3, max(512 * 1024 * 1024, 20 * $size));
    }

    private function ensureMemoryLimit(int $bytes): void
    {
        $current = trim((string) ini_get('memory_limit'));
        if ($current === '-1') {
            return;
        }
        $unit = strtolower(substr($current, -1));
        $value = (int) $current;
        $currentBytes = match ($unit) {
            'g' => $value * 1024 ** 3,
            'm' => $value * 1024 ** 2,
            'k' => $value * 1024,
            default => $value,
        };
        if ($currentBytes < $bytes) {
            ini_set('memory_limit', (string) $bytes);
        }
    }
}
