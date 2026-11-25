<?php

namespace App\Console\Commands;

use App\Services\Nutrition\Food\FoodCatalogSnapshot;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Read-only export of the food catalogue's names for translators, plus an integrity snapshot (counts and fingerprints of
 * every non-translation column). Writes foods.csv, portions.csv and integrity.json into a new directory and never
 * changes the database. Translations go back in through foods:import-arabic-names.
 */
class ExportFoodNamesCommand extends Command
{
    protected $signature = 'foods:export-names
        {--dir= : Output directory (must not exist yet; default storage/app/private/food-names-<timestamp>)}
        {--only-missing : Export only foods and portions that have no Arabic name yet}';

    protected $description = 'Export food and portion names (English/Arabic) and an integrity snapshot to CSV/JSON. Read-only.';

    public function handle(FoodCatalogSnapshot $snapshot): int
    {
        if (! Schema::hasTable('foods') || ! Schema::hasTable('food_portions')) {
            $this->error('The foods tables are missing. Run the pending migrations first.');

            return self::FAILURE;
        }

        $dir = (string) ($this->option('dir') ?: storage_path('app/private/food-names-'.now()->format('Ymd-His')));
        if (file_exists($dir)) {
            $this->error('The output directory already exists; choose a new one.');

            return self::FAILURE;
        }
        if (! @mkdir($dir, 0700, true) && ! is_dir($dir)) {
            $this->error('Could not create the output directory.');

            return self::FAILURE;
        }

        $onlyMissing = (bool) $this->option('only-missing');
        $missing = fn ($q) => $q->whereNull('name_ar')->orWhereRaw("TRIM(name_ar) = ''");

        $foods = DB::table('foods')->select('id', 'source', 'source_ref', 'kind', 'category', 'is_active', 'deleted_at', 'name_en', 'name_ar')
            ->when($onlyMissing, fn ($q) => $q->where($missing))->orderBy('id');
        $foodCount = $this->writeCsv($dir.DIRECTORY_SEPARATOR.'foods.csv',
            ['id', 'source', 'source_ref', 'kind', 'category', 'is_active', 'deleted', 'name_en', 'name_ar'],
            $foods, fn ($r) => [$r->id, $r->source, $r->source_ref, $r->kind, $r->category, $r->is_active ? 1 : 0, $r->deleted_at ? 1 : 0, $r->name_en, $r->name_ar]);

        $portions = DB::table('food_portions')->join('foods', 'foods.id', '=', 'food_portions.food_id')
            ->select('food_portions.id', 'food_portions.food_id', 'foods.source_ref as food_source_ref', 'food_portions.source_ref',
                'food_portions.name_en', 'food_portions.name_ar', 'food_portions.grams', 'food_portions.is_default', 'food_portions.deleted_at')
            ->when($onlyMissing, fn ($q) => $q->where(fn ($w) => $w->whereNull('food_portions.name_ar')->orWhereRaw("TRIM(food_portions.name_ar) = ''")))
            ->orderBy('food_portions.id');
        $portionCount = $this->writeCsv($dir.DIRECTORY_SEPARATOR.'portions.csv',
            ['id', 'food_id', 'food_source_ref', 'source_ref', 'name_en', 'name_ar', 'grams', 'is_default', 'deleted'],
            $portions, fn ($r) => [$r->id, $r->food_id, $r->food_source_ref, $r->source_ref, $r->name_en, $r->name_ar, $r->grams, $r->is_default ? 1 : 0, $r->deleted_at ? 1 : 0]);

        $integrity = $snapshot->take() + ['taken_at' => now()->toIso8601String(), 'driver' => DB::getDriverName()];
        file_put_contents($dir.DIRECTORY_SEPARATOR.'integrity.json', json_encode($integrity, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        $rows = [['foods exported', $foodCount], ['portions exported', $portionCount]];
        foreach ($integrity['counts'] as $metric => $value) {
            $rows[] = [str_replace('_', ' ', $metric), $value];
        }
        $this->table(['metric', 'count'], $rows);
        foreach ($integrity['fingerprints'] as $name => $hash) {
            $this->line("fingerprint {$name}: {$hash}");
        }
        $this->info('Written to '.$dir.' (read-only export; the database was not changed).');

        return self::SUCCESS;
    }

    /**
     * @param  list<string>  $header
     * @param  callable(object): list<mixed>  $map
     */
    private function writeCsv(string $path, array $header, Builder $query, callable $map): int
    {
        $handle = fopen($path, 'wb');
        fwrite($handle, "\xEF\xBB\xBF"); // UTF-8 BOM so spreadsheet tools show Arabic correctly
        fputcsv($handle, $header, ',', '"', '');
        $count = 0;
        $query->chunk(500, function ($rows) use ($handle, $map, &$count) {
            foreach ($rows as $row) {
                fputcsv($handle, array_map(fn ($v) => $this->safeCell($v), $map($row)), ',', '"', '');
                $count++;
            }
        });
        fclose($handle);

        return $count;
    }

    /** Neutralises spreadsheet formula injection for cells that start with = + - @ TAB or CR. */
    private function safeCell(mixed $value): string
    {
        $text = $value === null ? '' : (string) $value;

        return $text !== '' && in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true) && ! is_numeric($text) ? "'".$text : $text;
    }
}
