<?php

namespace App\Services\Nutrition\Food;

use App\Enums\Enums\AuditAction;
use App\Enums\Enums\FoodRecordSource;
use App\Models\Food;
use App\Models\FoodPortion;
use App\Services\Audit\AuditLogger;
use App\Support\Text\FoodTextNormalizer;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

/**
 * Applies curated Arabic display names to the food catalogue (docs/architecture/FOOD_DATABASE.md, "Arabic names").
 *
 * Foods file (UTF-8 CSV `source,source_ref,name_en,name_ar,confidence,note`, `#` lines are comments): a row is applied to
 * the food with that (source, source_ref) only when the stored English name still equals `name_en`, so a renamed food
 * never receives a stale translation. Portions file (`name_en,name_ar,confidence,note`) is a label dictionary applied to
 * every portion whose English name matches exactly, so later imports reuse the same labels.
 *
 * Only `foods.name_ar`, `foods.name_ar_normalized` (FoodTextNormalizer, the same normalizer the search uses) and
 * `food_portions.name_ar` are written. Existing Arabic names (e.g. typed by an admin) are kept unless $overwrite. The whole
 * apply runs in one transaction that compares an integrity snapshot of every non-translation column (nutrition, English
 * names, kinds, categories, provenance, portion grams) before and after, and rolls back if anything else changed.
 * Cells that start with = + - @ TAB or CR are rejected (spreadsheet formula injection).
 */
class FoodArabicNameImporter
{
    private const MAX_FILE_BYTES = 5_000_000;

    private const MAX_NAME = 200;

    private const MAX_PORTION_NAME = 120;

    private const FOOD_HEADER = ['source', 'source_ref', 'name_en', 'name_ar', 'confidence', 'note'];

    private const PORTION_HEADER = ['name_en', 'name_ar', 'confidence', 'note'];

    private const CONFIDENCE = ['high', 'medium'];

    public function __construct(private readonly AuditLogger $audit, private readonly FoodCatalogSnapshot $snapshot) {}

    /**
     * @return array<string, mixed> counters plus `problems` (list of strings), `medium` (list of medium-confidence rows) and,
     *                              after an apply, `integrity` (before/after snapshots)
     */
    public function run(string $foodsPath, ?string $portionsPath, bool $apply, bool $overwrite = false): array
    {
        $stats = [
            'food_rows_read' => 0, 'food_rows_invalid' => 0, 'foods_unknown' => 0, 'foods_english_changed' => 0,
            'foods_to_update' => 0, 'foods_updated' => 0, 'foods_unchanged' => 0, 'foods_kept_existing' => 0,
            'portion_rows_read' => 0, 'portion_rows_invalid' => 0, 'portions_to_update' => 0, 'portions_updated' => 0,
            'portions_unchanged' => 0, 'portions_kept_existing' => 0, 'portion_labels_unused' => 0,
            'catalogue_foods_without_row' => 0, 'catalogue_portions_without_label' => 0,
            'problems' => [], 'medium' => [],
        ];

        $foodRows = $this->parseFoods($this->read($foodsPath), $stats);
        $portionRows = $portionsPath !== null ? $this->parsePortions($this->read($portionsPath), $stats) : [];

        $foodPlan = $this->planFoods($foodRows, $overwrite, $stats);
        $portionPlan = $this->planPortions($portionRows, $overwrite, $stats);

        $stats['foods_to_update'] = count($foodPlan);
        $stats['portions_to_update'] = count($portionPlan);

        if (! $apply) {
            return $stats;
        }

        DB::transaction(function () use ($foodPlan, $portionPlan, &$stats) {
            $before = $this->snapshot->take();

            foreach ($foodPlan as $id => $nameAr) {
                $food = Food::withTrashed()->findOrFail($id);
                $food->forceFill(['name_ar' => $nameAr, 'name_ar_normalized' => FoodTextNormalizer::normalize($nameAr)])->save();
                $stats['foods_updated']++;
            }
            foreach ($portionPlan as $id => $nameAr) {
                $portion = FoodPortion::withTrashed()->findOrFail($id);
                $portion->forceFill(['name_ar' => $nameAr])->save();
                $stats['portions_updated']++;
            }

            $after = $this->snapshot->take();
            $this->assertOnlyNamesChanged($before, $after);
            $stats['integrity'] = ['before' => $before, 'after' => $after];

            $this->audit->log(null, AuditAction::FOOD_ARABIC_NAMES_IMPORTED->value, new Food, [
                'food_rows_read' => $stats['food_rows_read'], 'foods_updated' => $stats['foods_updated'],
                'foods_unchanged' => $stats['foods_unchanged'], 'foods_kept_existing' => $stats['foods_kept_existing'],
                'foods_english_changed' => $stats['foods_english_changed'], 'foods_unknown' => $stats['foods_unknown'],
                'portion_rows_read' => $stats['portion_rows_read'], 'portions_updated' => $stats['portions_updated'],
                'portions_kept_existing' => $stats['portions_kept_existing'],
            ]);
        });

        return $stats;
    }

    /**
     * Every non-translation column must be byte-identical and no row may appear or disappear.
     *
     * @param  array{counts: array<string, int>, fingerprints: array<string, string>}  $before
     * @param  array{counts: array<string, int>, fingerprints: array<string, string>}  $after
     */
    private function assertOnlyNamesChanged(array $before, array $after): void
    {
        if ($before['fingerprints'] !== $after['fingerprints']) {
            throw new RuntimeException('Integrity check failed: a non-translation column changed. Nothing was written.');
        }
        foreach (['foods_total', 'foods_live', 'foods_soft_deleted', 'portions_total', 'portions_live', 'portions_soft_deleted', 'aliases_total', 'food_log_entries_total'] as $count) {
            if ($before['counts'][$count] !== $after['counts'][$count]) {
                throw new RuntimeException("Integrity check failed: {$count} changed. Nothing was written.");
            }
        }
    }

    private function read(string $path): string
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new InvalidArgumentException("The file {$path} does not exist or is not readable.");
        }
        if (filesize($path) > self::MAX_FILE_BYTES) {
            throw new InvalidArgumentException("The file {$path} is larger than 5 MB.");
        }
        $contents = (string) file_get_contents($path);
        $contents = preg_replace('/^\xEF\xBB\xBF/', '', $contents) ?? $contents;
        if (! mb_check_encoding($contents, 'UTF-8')) {
            throw new InvalidArgumentException("The file {$path} must be UTF-8.");
        }

        return $contents;
    }

    /**
     * @param  list<string>  $header
     * @return list<array{line: int, cells: list<string>}>
     */
    private function rows(string $contents, array $header): array
    {
        $out = [];
        $headerSeen = false;
        foreach (preg_split('/\r\n|\n|\r/', $contents) ?: [] as $index => $line) {
            if (trim($line) === '' || str_starts_with(ltrim($line), '#')) {
                continue;
            }
            $raw = array_map(fn ($c) => (string) $c, str_getcsv($line, ',', '"', ''));
            if (! $headerSeen) {
                if (array_map(fn ($c) => strtolower(trim($c)), $raw) !== $header) {
                    throw new InvalidArgumentException('The first line must be the header: '.implode(',', $header));
                }
                $headerSeen = true;

                continue;
            }
            $out[] = ['line' => $index + 1, 'cells' => $raw];
        }
        if (! $headerSeen) {
            throw new InvalidArgumentException('The file has no header line: '.implode(',', $header));
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $stats
     * @return list<array{line: int, source: string, source_ref: string, name_en: string, name_ar: string}>
     */
    private function parseFoods(string $contents, array &$stats): array
    {
        $out = [];
        $seen = [];
        foreach ($this->rows($contents, self::FOOD_HEADER) as $row) {
            $stats['food_rows_read']++;
            $line = $row['line'];
            if (count($row['cells']) !== count(self::FOOD_HEADER)) {
                $this->invalid($stats, 'food', $line, 'expected '.count(self::FOOD_HEADER).' columns');

                continue;
            }
            [$source, $ref, $nameEn, $nameAr, $confidence, $note] = array_map('trim', $row['cells']);
            $error = match (true) {
                ! in_array($source, FoodRecordSource::values(), true) => 'unknown source',
                $ref === '' => 'source_ref is empty',
                $nameEn === '' => 'name_en is empty',
                ! in_array($confidence, self::CONFIDENCE, true) => 'confidence must be high or medium',
                $confidence === 'medium' && $note === '' => 'a medium-confidence row needs a note',
                default => $this->arabicNameError($nameAr, self::MAX_NAME) ?? $this->injectionError([$ref, $nameEn, $note]),
            };
            if ($error !== null) {
                $this->invalid($stats, 'food', $line, $error);

                continue;
            }
            $key = $source.'|'.$ref;
            if (isset($seen[$key])) {
                $this->invalid($stats, 'food', $line, "duplicate food {$source} {$ref} (first on line {$seen[$key]})");

                continue;
            }
            $seen[$key] = $line;
            if ($confidence === 'medium') {
                $stats['medium'][] = "{$ref}: {$nameEn} => {$nameAr} ({$note})";
            }
            $out[] = ['line' => $line, 'source' => $source, 'source_ref' => $ref, 'name_en' => $nameEn, 'name_ar' => $nameAr];
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $stats
     * @return array<string, string> English label => Arabic label
     */
    private function parsePortions(string $contents, array &$stats): array
    {
        $out = [];
        foreach ($this->rows($contents, self::PORTION_HEADER) as $row) {
            $stats['portion_rows_read']++;
            $line = $row['line'];
            if (count($row['cells']) !== count(self::PORTION_HEADER)) {
                $this->invalid($stats, 'portion', $line, 'expected '.count(self::PORTION_HEADER).' columns');

                continue;
            }
            [$nameEn, $nameAr, $confidence, $note] = array_map('trim', $row['cells']);
            $error = match (true) {
                $nameEn === '' => 'name_en is empty',
                ! in_array($confidence, self::CONFIDENCE, true) => 'confidence must be high or medium',
                $confidence === 'medium' && $note === '' => 'a medium-confidence row needs a note',
                isset($out[$nameEn]) => 'duplicate English label',
                default => $this->arabicNameError($nameAr, self::MAX_PORTION_NAME) ?? $this->injectionError([$nameEn, $note]),
            };
            if ($error !== null) {
                $this->invalid($stats, 'portion', $line, $error);

                continue;
            }
            if ($confidence === 'medium') {
                $stats['medium'][] = "portion \"{$nameEn}\" => {$nameAr} ({$note})";
            }
            $out[$nameEn] = $nameAr;
        }

        return $out;
    }

    /**
     * @param  list<array{line: int, source: string, source_ref: string, name_en: string, name_ar: string}>  $rows
     * @param  array<string, mixed>  $stats
     * @return array<int, string> food id => Arabic name to write
     */
    private function planFoods(array $rows, bool $overwrite, array &$stats): array
    {
        $foods = Food::withTrashed()->whereNotNull('source_ref')->get(['id', 'source', 'source_ref', 'name_en', 'name_ar'])
            ->keyBy(fn (Food $f) => $f->source->value.'|'.$f->source_ref);

        $plan = [];
        $covered = [];
        foreach ($rows as $row) {
            $food = $foods->get($row['source'].'|'.$row['source_ref']);
            if ($food === null) {
                $stats['foods_unknown']++;
                $stats['problems'][] = "Food line {$row['line']}: {$row['source']} {$row['source_ref']} is not in the catalogue (ignored).";

                continue;
            }
            $covered[$food->id] = true;
            if (trim((string) $food->name_en) !== $row['name_en']) {
                $stats['foods_english_changed']++;
                $stats['problems'][] = "Food line {$row['line']}: the stored English name of {$row['source_ref']} is now \"{$food->name_en}\"; translate it again (skipped).";

                continue;
            }
            $current = trim((string) $food->name_ar);
            if ($current === $row['name_ar']) {
                $stats['foods_unchanged']++;
            } elseif ($current !== '' && ! $overwrite) {
                $stats['foods_kept_existing']++;
            } else {
                $plan[$food->id] = $row['name_ar'];
            }
        }
        $stats['catalogue_foods_without_row'] = $foods->reject(fn (Food $f) => isset($covered[$f->id]))->count()
            + Food::withTrashed()->whereNull('source_ref')->count();

        return $plan;
    }

    /**
     * @param  array<string, string>  $labels
     * @param  array<string, mixed>  $stats
     * @return array<int, string> portion id => Arabic name to write
     */
    private function planPortions(array $labels, bool $overwrite, array &$stats): array
    {
        $plan = [];
        $used = [];
        $withoutLabel = 0;
        foreach (FoodPortion::withTrashed()->get(['id', 'name_en', 'name_ar']) as $portion) {
            $english = trim((string) $portion->name_en);
            $arabic = $labels[$english] ?? null;
            if ($arabic === null) {
                $withoutLabel++;

                continue;
            }
            $used[$english] = true;
            $current = trim((string) $portion->name_ar);
            if ($current === $arabic) {
                $stats['portions_unchanged']++;
            } elseif ($current !== '' && ! $overwrite) {
                $stats['portions_kept_existing']++;
            } else {
                $plan[$portion->id] = $arabic;
            }
        }
        $stats['catalogue_portions_without_label'] = $withoutLabel;
        $stats['portion_labels_unused'] = count(array_diff_key($labels, $used));

        return $plan;
    }

    private function arabicNameError(string $name, int $max): ?string
    {
        return match (true) {
            $name === '' => 'name_ar is empty',
            mb_strlen($name) > $max => "name_ar is longer than {$max} characters",
            preg_match('/\p{Arabic}/u', $name) !== 1 => 'name_ar contains no Arabic letters',
            FoodTextNormalizer::normalize($name) === '' => 'name_ar normalizes to nothing',
            default => $this->injectionError([$name]),
        };
    }

    /** @param  list<string>  $cells */
    private function injectionError(array $cells): ?string
    {
        foreach ($cells as $cell) {
            if ($cell !== '' && in_array($cell[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
                return 'a cell starts with a spreadsheet formula character';
            }
        }

        return null;
    }

    /** @param  array<string, mixed>  $stats */
    private function invalid(array &$stats, string $kind, int $line, string $reason): void
    {
        $stats[$kind.'_rows_invalid']++;
        $stats['problems'][] = ucfirst($kind)." line {$line}: {$reason}.";
    }
}
