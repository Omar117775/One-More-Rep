<?php

namespace App\Services\Nutrition\Food;

use App\Enums\Enums\AuditAction;
use App\Enums\Enums\FoodDataQuality;
use App\Enums\Enums\FoodKind;
use App\Enums\Enums\FoodRecordSource;
use App\Models\Food;
use App\Models\FoodPortion;
use App\Services\Audit\AuditLogger;
use App\Support\Text\FoodTextNormalizer;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Imports USDA FoodData Central exports (Foundation and/or SR Legacy) from a LOCAL path. Nothing is downloaded.
 *
 * Two official package formats are read through one validated pipeline:
 * - CSV export directories (food.csv, food_nutrient.csv, nutrient.csv, optional food_portion.csv / measure_unit.csv /
 *   food_category.csv);
 * - the Foundation Foods JSON export (FoodData_Central_foundation_food_json_<date>.json, top key "FoundationFoods").
 *
 * Values are copied, never estimated: a food that lacks energy or a macro nutrient is skipped and reported, not filled;
 * optional nutrients the source does not report stay NULL (never 0). A nutrient whose unit differs from the mapping
 * aborts the import. Idempotent by (source = usda_fdc, source_ref = fdc_id); reviewed or admin-deleted foods are never
 * touched again. Each food records the dataset release it came from. Dry run unless $apply.
 */
class UsdaFoodImporter
{
    public const LICENSE = 'CC0 1.0 (USDA FoodData Central)';

    public const DATA_TYPES = ['foundation_food', 'sr_legacy_food'];

    private const CHUNK = 200;

    /** nutrient id => [column, expected unit]. Sugars: 2000 "Total Sugars" first, else 1063 "Sugars, Total" (both official). */
    private const NUTRIENTS = [
        1008 => ['kcal', 'KCAL'],
        2047 => ['kcal_atwater_general', 'KCAL'],
        2048 => ['kcal_atwater_specific', 'KCAL'],
        1003 => ['protein_g', 'G'],
        1005 => ['carbs_g', 'G'],
        1004 => ['fat_g', 'G'],
        1079 => ['fiber_g', 'G'],
        1093 => ['sodium_mg', 'MG'],
        2000 => ['sugars_g', 'G'],
        1063 => ['sugars_total_1063', 'G'],
        1258 => ['sat_fat_g', 'G'],
    ];

    private const MAX = ['kcal' => 1000, 'protein_g' => 100, 'carbs_g' => 100, 'fat_g' => 100, 'fiber_g' => 100, 'sugars_g' => 100, 'sat_fat_g' => 100, 'sodium_mg' => 40000];

    private const OPTIONAL = ['fiber_g', 'sugars_g', 'sat_fat_g', 'sodium_mg'];

    /** Owner decision 2026-11-10: a slightly negative carbohydrate-by-difference may be stored as 0 (opt-in, recorded). */
    private const MIN_CLAMPABLE_CARBS = -5.0;

    private const JSON_PATTERN = '/^FoodData_Central_foundation_food_json_(\d{4}-\d{2}-\d{2})\.json$/i';

    /** FNDDS (Survey) export, official name of the download. The zip's inner file is "surveyDownload.json": see jsonTypeOf(). */
    private const FNDDS_PATTERN = '/^FoodData_Central_survey_food_json_(\d{4}-\d{2}-\d{2})\.json$/i';

    public const FNDDS_APPROVAL_MESSAGE = 'FNDDS import requires owner approval; see docs/architecture/FOOD_DATABASE.md';

    /** Portion descriptions that are not user portions (FNDDS bookkeeping rows). */
    private const FNDDS_SKIPPED_PORTIONS = ['/^guideline amount/i', '/^quantity not specified$/i'];

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Datasets under `$path`: a CSV export directory (holds food.csv), Foundation JSON files in the directory, or the
     * sub-directories that hold either.
     *
     * @return list<array{type: string, path: string}>
     */
    public function datasets(string $path, ?string $typeHint = null): array
    {
        if (is_file($path)) {
            $type = $this->jsonTypeOf($path, $typeHint);
            if ($type !== null) {
                return [['type' => $type, 'path' => $path]];
            }
        }
        if (! is_dir($path)) {
            throw new InvalidArgumentException("Not a directory: {$path}");
        }

        $found = $this->datasetsIn($path, $typeHint);
        if ($found === []) {
            foreach (glob(rtrim($path, '/\\').'/*', GLOB_ONLYDIR) ?: [] as $dir) {
                $found = [...$found, ...$this->datasetsIn($dir, $typeHint)];
            }
        }
        usort($found, fn ($a, $b) => strcmp($a['path'], $b['path']));

        if ($found === []) {
            throw new InvalidArgumentException('No food.csv, FoodData_Central_foundation_food_json_<date>.json or FoodData_Central_survey_food_json_<date>.json found. Point the command at a FoodData Central export.');
        }

        return $found;
    }

    /** @return list<array{type: string, path: string}> */
    private function datasetsIn(string $dir, ?string $typeHint = null): array
    {
        $found = [];
        if (is_file($dir.'/food.csv')) {
            $found[] = ['type' => 'csv', 'path' => $dir];
        }
        foreach (glob(rtrim($dir, '/\\').'/*.json') ?: [] as $file) {
            $type = $this->jsonTypeOf($file, $typeHint);
            if ($type !== null) {
                $found[] = ['type' => $type, 'path' => $file];
            }
        }

        return $found;
    }

    /**
     * 'json' (Foundation) or 'fndds_json' for a JSON file: by the official file name, else by the top-level key at the
     * very start of the file ("FoundationFoods" / "SurveyFoods"; the official FNDDS zip holds "surveyDownload.json"),
     * else by the explicit hint ('fndds' | 'foundation'). Null when the file is not a recognised export.
     */
    private function jsonTypeOf(string $file, ?string $typeHint): ?string
    {
        $name = basename($file);
        if (preg_match(self::JSON_PATTERN, $name)) {
            return 'json';
        }
        if (preg_match(self::FNDDS_PATTERN, $name)) {
            return 'fndds_json';
        }
        if (! str_ends_with(strtolower($name), '.json')) {
            return null;
        }
        $hint = $typeHint !== null ? strtolower(trim($typeHint)) : null;
        if ($hint !== null && ! in_array($hint, ['fndds', 'foundation'], true)) {
            throw new InvalidArgumentException('--dataset-type must be fndds or foundation.');
        }
        $head = (string) @file_get_contents($file, false, null, 0, 256);
        if (preg_match('/^(?:\xEF\xBB\xBF)?\s*\{\s*"SurveyFoods"\s*:/', $head)) {
            return 'fndds_json';
        }
        if (preg_match('/^(?:\xEF\xBB\xBF)?\s*\{\s*"FoundationFoods"\s*:/', $head)) {
            return 'json';
        }

        return match ($hint) {
            'fndds' => 'fndds_json',
            'foundation' => 'json',
            default => null,
        };
    }

    /**
     * Release identifier from the official file/directory name, e.g. "FDC Foundation Foods 2026-10-29".
     */
    public function releaseOf(array $dataset): ?string
    {
        $name = basename($dataset['path']);
        if (preg_match(self::JSON_PATTERN, $name, $m)) {
            return 'FDC Foundation Foods '.$m[1];
        }
        if (preg_match(self::FNDDS_PATTERN, $name, $m)) {
            return 'FDC FNDDS 2021-2023 ('.$m[1].')';
        }
        if (preg_match('/FoodData_Central_(foundation_food|sr_legacy_food)_csv_(\d{4}-\d{2}(?:-\d{2})?)/i', $name, $m)) {
            return 'FDC '.(strtolower($m[1]) === 'foundation_food' ? 'Foundation Foods' : 'SR Legacy').' '.$m[2];
        }

        return null;
    }

    /**
     * @param  string|null  $release  overrides the release identifier derived from the file name
     * @return array<string, int|string|list<string>> counters (see the keys below) plus `problems`
     */
    public function run(string $path, bool $apply, ?int $limit = null, ?string $release = null, bool $negativeCarbsAsZero = false, ?string $datasetType = null, ?string $approvedDataset = null): array
    {
        $datasets = $this->datasets($path, $datasetType);
        // Safety gate: FNDDS is prepared but not approved by the owner. A dry run is always allowed (review); --apply needs
        // the explicit approval option and a release identifier (a renamed file has none to derive).
        foreach ($datasets as $dataset) {
            if ($dataset['type'] !== 'fndds_json' || ! $apply) {
                continue;
            }
            if ($approvedDataset === null || strtolower(trim($approvedDataset)) !== 'fndds') {
                throw new InvalidArgumentException(self::FNDDS_APPROVAL_MESSAGE);
            }
            if (($release === null || trim($release) === '') && $this->releaseOf($dataset) === null) {
                throw new InvalidArgumentException('The FNDDS file name has no release date; pass --release="FDC FNDDS 2021-2023 (2024-10-31)".');
            }
        }

        $stats = [
            'datasets' => 0, 'foods_read' => 0, 'duplicate_source_ids' => 0, 'foods_created' => 0, 'foods_updated' => 0, 'foods_unchanged' => 0,
            'skipped_reviewed' => 0, 'skipped_deleted' => 0, 'skipped_incomplete' => 0, 'skipped_out_of_range' => 0,
            'portions_created' => 0, 'portions_updated' => 0, 'foods_without_portions' => 0, 'atwater_energy' => 0, 'energy_inconsistent' => 0,
            'with_fiber' => 0, 'with_sugars' => 0, 'with_sat_fat' => 0, 'with_sodium' => 0, 'sugars_from_1063' => 0,
            'carbs_negative_set_to_zero' => 0, 'release' => '', 'problems' => [], 'adjustments' => [],
        ];

        $remaining = $limit;
        $releases = [];
        foreach ($datasets as $dataset) {
            if ($remaining !== null && $remaining <= 0) {
                break;
            }
            $stats['datasets']++;
            $datasetRelease = $release !== null && trim($release) !== '' ? mb_substr(trim($release), 0, 64) : $this->releaseOf($dataset);
            $releases[] = $datasetRelease ?? 'unknown';

            [$foods, $nutrients, $portions] = in_array($dataset['type'], ['json', 'fndds_json'], true)
                ? $this->loadJson($dataset['path'], $remaining, $stats, $dataset['type'] === 'fndds_json')
                : $this->loadCsv($dataset['path'], $remaining, $stats);

            $this->upsert($foods, $nutrients, $portions, $datasetRelease, $apply, $negativeCarbsAsZero, $stats);
        }
        $stats['release'] = implode(', ', array_unique($releases));

        if ($apply) {
            $this->audit->log(null, AuditAction::FOOD_CATALOG_IMPORTED->value, new Food, array_diff_key($stats, ['problems' => true, 'adjustments' => true]) + [
                'source' => 'usda_fdc',
                // Original value and reason of every adjusted record (ids and numbers only).
                'adjustments' => array_slice($stats['adjustments'], 0, 100),
            ]);
        }

        return $stats;
    }

    // ------------------------------------------------------------------ loading

    /**
     * @param  array<string, mixed>  $stats
     * @return array{0: array<string, array{description: string, data_type: string, category: string}>, 1: array<string, array<string, float>>, 2: array<string, list<array{ref: string, name: string, grams: float}>>}
     */
    private function loadCsv(string $dir, ?int &$remaining, array &$stats): array
    {
        foreach (['food.csv', 'food_nutrient.csv', 'nutrient.csv'] as $required) {
            if (! is_file($dir.'/'.$required)) {
                throw new InvalidArgumentException("Missing {$required} in {$dir}.");
            }
        }
        $this->assertCsvUnits($dir.'/nutrient.csv');

        $categories = $this->categories($dir.'/food_category.csv');

        $foods = [];
        foreach ($this->rows($dir.'/food.csv') as $row) {
            if (! in_array($row['data_type'] ?? '', self::DATA_TYPES, true)) {
                continue;
            }
            $fdc = (string) $row['fdc_id'];
            if (isset($foods[$fdc])) {
                $stats['duplicate_source_ids']++;
                $stats['problems'][] = "FDC {$fdc}: listed more than once in food.csv; the first entry is used.";

                continue;
            }
            if ($remaining !== null && count($foods) >= $remaining) {
                break;
            }
            $foods[$fdc] = [
                'description' => (string) ($row['description'] ?? ''),
                'data_type' => (string) $row['data_type'],
                'category' => $categories[(string) ($row['food_category_id'] ?? '')] ?? 'uncategorized',
            ];
        }
        $this->consume($remaining, $foods, $stats);
        if ($foods === []) {
            return [[], [], []];
        }

        $nutrients = [];
        foreach ($this->rows($dir.'/food_nutrient.csv') as $row) {
            $id = (int) ($row['nutrient_id'] ?? 0);
            $fdc = (string) ($row['fdc_id'] ?? '');
            if (! isset(self::NUTRIENTS[$id]) || ! isset($foods[$fdc]) || ! is_numeric($row['amount'] ?? null)) {
                continue;
            }
            $nutrients[$fdc][self::NUTRIENTS[$id][0]] = (float) $row['amount'];
        }

        return [$foods, $nutrients, $this->csvPortions($dir, $foods)];
    }

    /**
     * The official Foundation Foods JSON export. Every nutrient's unit is checked against the mapping (abort on mismatch).
     *
     * @param  array<string, mixed>  $stats
     * @return array{0: array<string, array{description: string, data_type: string, category: string}>, 1: array<string, array<string, float>>, 2: array<string, list<array{ref: string, name: string, grams: float}>>}
     */
    private function loadJson(string $file, ?int &$remaining, array &$stats, bool $fndds = false): array
    {
        $raw = file_get_contents($file);
        if ($raw === false) {
            throw new InvalidArgumentException("Cannot read {$file}.");
        }
        $decoded = json_decode($raw, true, 64, JSON_BIGINT_AS_STRING);
        unset($raw);
        $listKey = $fndds ? 'SurveyFoods' : 'FoundationFoods';
        if (! is_array($decoded) || ! isset($decoded[$listKey]) || ! is_array($decoded[$listKey])) {
            throw new InvalidArgumentException("{$file} is not a FoodData Central ".($fndds ? 'FNDDS (Survey)' : 'Foundation Foods')." JSON export (no {$listKey} list).");
        }

        $foods = [];
        $nutrients = [];
        $portions = [];
        foreach ($decoded[$listKey] as $item) {
            if (! is_array($item) || ! isset($item['fdcId']) || ($item['dataType'] ?? null) !== ($fndds ? 'Survey (FNDDS)' : 'Foundation')) {
                continue;
            }
            $fdc = (string) $item['fdcId'];
            if (isset($foods[$fdc])) {
                $stats['duplicate_source_ids']++;
                $stats['problems'][] = "FDC {$fdc}: listed more than once in the JSON export; the first entry is used.";

                continue;
            }
            if ($remaining !== null && count($foods) >= $remaining) {
                break;
            }

            $foods[$fdc] = $fndds
                ? [
                    'description' => (string) ($item['description'] ?? ''),
                    'data_type' => 'survey_fndds_food',
                    'category' => trim((string) ($item['wweiaFoodCategory']['wweiaFoodCategoryDescription'] ?? '')) ?: 'uncategorized',
                    // Values are calculated by USDA from ingredient profiles; a survey item is a prepared food.
                    'kind' => FoodKind::DISH,
                    'quality' => FoodDataQuality::CALCULATED,
                ]
                : [
                    'description' => (string) ($item['description'] ?? ''),
                    'data_type' => 'foundation_food',
                    'category' => trim((string) ($item['foodCategory']['description'] ?? '')) ?: 'uncategorized',
                ];

            foreach ((array) ($item['foodNutrients'] ?? []) as $entry) {
                $id = (int) ($entry['nutrient']['id'] ?? 0);
                if (! isset(self::NUTRIENTS[$id]) || ! isset($entry['amount']) || ! is_numeric($entry['amount'])) {
                    continue;
                }
                $unit = strtoupper(trim((string) ($entry['nutrient']['unitName'] ?? '')));
                if ($unit !== self::NUTRIENTS[$id][1]) {
                    throw new InvalidArgumentException("Nutrient {$id} has unit {$unit} for FDC {$fdc}, expected ".self::NUTRIENTS[$id][1].'. Import aborted.');
                }
                $nutrients[$fdc][self::NUTRIENTS[$id][0]] = (float) $entry['amount'];
            }

            $list = [];
            foreach ((array) ($item['foodPortions'] ?? []) as $portion) {
                $grams = $portion['gramWeight'] ?? null;
                if (! isset($portion['id']) || ! is_numeric($grams) || (float) $grams <= 0 || (float) $grams > 20000) {
                    continue;
                }
                $name = $fndds ? $this->fnddsPortionName($portion) : $this->jsonPortionName($portion);
                if ($name === null) {
                    continue;
                }
                $list[] = ['seq' => (int) ($portion['sequenceNumber'] ?? 0), 'ref' => (string) $portion['id'], 'name' => mb_substr($name, 0, 120), 'grams' => round((float) $grams, 2)];
            }
            if ($list !== []) {
                $portions[$fdc] = $this->sortPortions($list);
            }
        }
        $this->consume($remaining, $foods, $stats);

        return [$foods, $nutrients, $portions];
    }

    /**
     * FNDDS portion: the portionDescription ("1 cup", "1 fl oz", "1 medium"). Numeric-only modifier codes ("63480") are
     * ignored; "Guideline amount ..." and "Quantity not specified" rows are bookkeeping, not user portions.
     */
    private function fnddsPortionName(array $portion): ?string
    {
        $description = trim((string) ($portion['portionDescription'] ?? ''));
        if ($description === '') {
            return null;
        }
        foreach (self::FNDDS_SKIPPED_PORTIONS as $pattern) {
            if (preg_match($pattern, $description)) {
                return null;
            }
        }
        $modifier = trim((string) ($portion['modifier'] ?? ''));
        if ($modifier !== '' && ! ctype_digit($modifier) && ! str_contains(strtolower($description), strtolower($modifier))) {
            $description .= ' ('.$modifier.')';
        }

        return $description;
    }

    /** "2 tablespoon", "1 cup (drained)", "1 serving (RACC)"; null when nothing meaningful remains. */
    private function jsonPortionName(array $portion): ?string
    {
        $unit = trim((string) ($portion['measureUnit']['name'] ?? ''));
        $amountValue = $portion['value'] ?? $portion['amount'] ?? 1;
        $amount = is_numeric($amountValue) ? rtrim(rtrim(number_format((float) $amountValue, 3, '.', ''), '0'), '.') : '1';
        $description = trim((string) ($portion['portionDescription'] ?? ''));
        $modifier = trim((string) ($portion['modifier'] ?? ''));

        if ($description !== '') {
            $name = $description;
        } elseif (strcasecmp($unit, 'RACC') === 0) {
            // Reference Amount Customarily Consumed: the regulatory serving size.
            $name = $amount.' serving (RACC)';
        } elseif ($unit !== '' && strcasecmp($unit, 'undetermined') !== 0) {
            $name = $amount.' '.$unit;
        } else {
            $name = $modifier;
            $modifier = '';
        }
        if ($modifier !== '' && ! str_contains(strtolower($name), strtolower($modifier))) {
            $name .= ' ('.$modifier.')';
        }
        $name = trim($name);

        return $name === '' || $name === $amount ? null : $name;
    }

    /** @param  array<string, mixed>  $foods */
    private function consume(?int &$remaining, array $foods, array &$stats): void
    {
        if ($remaining !== null) {
            $remaining -= count($foods);
        }
        $stats['foods_read'] += count($foods);
    }

    // ------------------------------------------------------------------ upsert

    /**
     * @param  array<string, array{description: string, data_type: string, category: string}>  $foods
     * @param  array<string, array<string, float>>  $nutrients
     * @param  array<string, list<array{ref: string, name: string, grams: float}>>  $portions
     * @param  array<string, mixed>  $stats
     */
    private function upsert(array $foods, array $nutrients, array $portions, ?string $release, bool $apply, bool $negativeCarbsAsZero, array &$stats): void
    {
        foreach (array_chunk(array_keys($foods), self::CHUNK) as $chunk) {
            $chunk = array_map('strval', $chunk);
            $work = function () use ($chunk, $foods, $nutrients, $portions, $release, $apply, $negativeCarbsAsZero, &$stats) {
                $existing = Food::withTrashed()->where('source', FoodRecordSource::USDA_FDC->value)->whereIn('source_ref', $chunk)->get()->keyBy('source_ref');

                foreach ($chunk as $fdcId) {
                    $this->importFood($fdcId, $foods[$fdcId], $nutrients[$fdcId] ?? [], $portions[$fdcId] ?? [], $release, $existing->get($fdcId), $apply, $negativeCarbsAsZero, $stats);
                }
            };
            $apply ? DB::transaction($work) : $work();
        }
    }

    /**
     * @param  array{description: string, data_type: string, category: string}  $food
     * @param  array<string, float>  $values
     * @param  list<array{ref: string, name: string, grams: float}>  $portions
     * @param  array<string, mixed>  $stats
     */
    private function importFood(string $fdcId, array $food, array $values, array $portions, ?string $release, ?Food $existing, bool $apply, bool $negativeCarbsAsZero, array &$stats): void
    {
        $name = trim(mb_substr(trim($food['description']), 0, 200));
        $normalized = FoodTextNormalizer::normalize($name);

        $energy = $values['kcal'] ?? $values['kcal_atwater_general'] ?? $values['kcal_atwater_specific'] ?? null;
        foreach (['protein_g', 'carbs_g', 'fat_g'] as $macro) {
            if ($normalized === '' || $energy === null || ! isset($values[$macro])) {
                $missing = $normalized === '' ? 'name' : ($energy === null ? 'energy' : $macro);
                $stats['skipped_incomplete']++;
                $stats['problems'][] = "FDC {$fdcId}: missing {$missing} in the source; not imported.";

                return;
            }
        }

        $sugars = $values['sugars_g'] ?? $values['sugars_total_1063'] ?? null;
        $profile = [
            'kcal' => round($energy, 2),
            'protein_g' => round($values['protein_g'], 2),
            'carbs_g' => round($values['carbs_g'], 2),
            'fat_g' => round($values['fat_g'], 2),
            'fiber_g' => isset($values['fiber_g']) ? round($values['fiber_g'], 2) : null,
            'sugars_g' => $sugars !== null ? round($sugars, 2) : null,
            'sat_fat_g' => isset($values['sat_fat_g']) ? round($values['sat_fat_g'], 2) : null,
            'sodium_mg' => isset($values['sodium_mg']) ? round($values['sodium_mg'], 2) : null,
        ];
        // Carbohydrate by difference (100 - water - protein - fat - ash) can come out slightly negative for meat and fish.
        // Only with the explicit owner option, and only for small negatives, it is stored as 0; the original value and
        // the reason are recorded on the food and in the import report. No other nutrient is ever adjusted.
        $adjustmentNote = null;
        if ($negativeCarbsAsZero && $profile['carbs_g'] < 0 && $profile['carbs_g'] >= self::MIN_CLAMPABLE_CARBS) {
            $original = $values['carbs_g'];
            $adjustmentNote = 'Carbohydrate by difference reported by USDA as '.$this->number($original).' g/100 g (analytical artefact); stored as 0 by owner decision 2026-11-10.';
            $profile['carbs_g'] = 0.0;
        }

        foreach ($profile as $key => $value) {
            if ($value !== null && ($value < 0 || $value > self::MAX[$key])) {
                $stats['skipped_out_of_range']++;
                $stats['problems'][] = "FDC {$fdcId}: {$key} out of range; not imported.";

                return;
            }
        }

        // Recorded only for foods that pass every other check (a food rejected for another field is not "adjusted").
        if ($adjustmentNote !== null) {
            $stats['carbs_negative_set_to_zero']++;
            $stats['adjustments'][] = ['fdc_id' => $fdcId, 'description' => mb_substr($name, 0, 120), 'field' => 'carbs_g', 'original' => $values['carbs_g'], 'stored' => 0.0, 'reason' => 'negative carbohydrate by difference'];
        }
        if (! isset($values['kcal'])) {
            $stats['atwater_energy']++;
        }
        // Measured data is flagged, never rejected or changed: alcohol and polyols legitimately break the 4/4/9 estimate.
        $gate = AtwaterEnergyGate::check($profile['kcal'], $profile['protein_g'], $profile['carbs_g'], $profile['fat_g'], $profile['fiber_g']);
        if (! $gate['ok']) {
            $stats['energy_inconsistent']++;
            $stats['problems'][] = "FDC {$fdcId}: stated {$profile['kcal']} kcal vs Atwater estimate {$gate['expected_kcal']} kcal (flagged for review; imported unchanged).";
        }
        if (! isset($values['sugars_g']) && isset($values['sugars_total_1063'])) {
            $stats['sugars_from_1063']++;
        }
        foreach (['fiber_g' => 'with_fiber', 'sugars_g' => 'with_sugars', 'sat_fat_g' => 'with_sat_fat', 'sodium_mg' => 'with_sodium'] as $key => $counter) {
            $stats[$counter] += $profile[$key] !== null ? 1 : 0;
        }
        if ($portions === []) {
            $stats['foods_without_portions']++;
        }

        $category = mb_substr($food['category'], 0, 80);

        if ($existing === null) {
            $stats['foods_created']++;
            if ($apply) {
                $existing = new Food;
                $existing->forceFill($profile + [
                    'name_en' => $name, 'name_en_normalized' => $normalized, 'kind' => $food['kind'] ?? FoodKind::INGREDIENT, 'category' => $category,
                    'data_quality' => $food['quality'] ?? FoodDataQuality::MEASURED, 'source' => FoodRecordSource::USDA_FDC, 'source_ref' => $fdcId,
                    'source_license' => self::LICENSE, 'source_release' => $release,
                    'source_note' => $this->sourceNote($food['data_type'], $fdcId, $adjustmentNote),
                    'is_active' => true,
                ])->save();
            }
        } elseif ($existing->trashed()) {
            $stats['skipped_deleted']++;

            return;
        } elseif ($existing->reviewed_at !== null) {
            $stats['skipped_reviewed']++;

            return;
        } else {
            $existing->forceFill($profile + ['name_en' => $name, 'category' => $category, 'source_license' => self::LICENSE, 'source_release' => $release,
                'source_note' => $this->sourceNote($food['data_type'], $fdcId, $adjustmentNote)]);
            $existing->name_en_normalized = $normalized;
            if ($existing->isDirty()) {
                $stats['foods_updated']++;
                if ($apply) {
                    $existing->save();
                }
            } else {
                $stats['foods_unchanged']++;
            }
        }

        $this->importPortions($existing, $portions, $apply, $stats);
    }

    /**
     * @param  list<array{ref: string, name: string, grams: float}>  $portions
     * @param  array<string, mixed>  $stats
     */
    private function importPortions(?Food $food, array $portions, bool $apply, array &$stats): void
    {
        $known = ($food?->exists ?? false)
            ? FoodPortion::withTrashed()->where('food_id', $food->id)->get()->keyBy('source_ref')
            : collect();
        $hasDefault = $known->contains(fn (FoodPortion $p) => $p->is_default && ! $p->trashed());

        foreach ($portions as $portion) {
            $current = $known->get($portion['ref']);
            if ($current?->trashed()) {
                continue;
            }
            if ($current === null) {
                $stats['portions_created']++;
                if ($apply) {
                    $row = new FoodPortion;
                    $row->forceFill([
                        'food_id' => $food->id, 'name_en' => $portion['name'], 'grams' => $portion['grams'], 'is_default' => ! $hasDefault,
                        'source' => FoodRecordSource::USDA_FDC->value, 'source_ref' => $portion['ref'], 'source_note' => 'USDA FoodData Central portion '.$portion['ref'],
                    ])->save();
                }
                $hasDefault = true;

                continue;
            }

            $current->forceFill(['name_en' => $portion['name'], 'grams' => $portion['grams']]);
            if ($current->isDirty()) {
                $stats['portions_updated']++;
                if ($apply) {
                    $current->save();
                }
            }
        }
    }

    private function sourceNote(string $dataType, string $fdcId, ?string $adjustment): string
    {
        return mb_substr(trim('USDA FoodData Central '.$dataType.' '.$fdcId.($adjustment !== null ? '. '.$adjustment : '')), 0, 500);
    }

    private function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.');
    }

    // ------------------------------------------------------------------ CSV helpers

    /**
     * @param  array<string, mixed>  $foods
     * @return array<string, list<array{ref: string, name: string, grams: float}>>
     */
    private function csvPortions(string $dir, array $foods): array
    {
        if (! is_file($dir.'/food_portion.csv')) {
            return [];
        }

        $units = [];
        if (is_file($dir.'/measure_unit.csv')) {
            foreach ($this->rows($dir.'/measure_unit.csv') as $row) {
                $units[(string) $row['id']] = trim((string) ($row['name'] ?? ''));
            }
        }

        $rows = [];
        foreach ($this->rows($dir.'/food_portion.csv') as $row) {
            $fdc = (string) ($row['fdc_id'] ?? '');
            $grams = $row['gram_weight'] ?? null;
            if (! isset($foods[$fdc]) || ! is_numeric($grams) || (float) $grams <= 0 || (float) $grams > 20000) {
                continue;
            }

            $description = trim((string) ($row['portion_description'] ?? ''));
            $modifier = trim((string) ($row['modifier'] ?? ''));
            $unit = $units[(string) ($row['measure_unit_id'] ?? '')] ?? '';
            $amount = is_numeric($row['amount'] ?? null) ? rtrim(rtrim(number_format((float) $row['amount'], 3, '.', ''), '0'), '.') : '1';

            if ($description !== '') {
                $name = $description;
            } elseif (strcasecmp($unit, 'RACC') === 0) {
                $name = $amount.' serving (RACC)';
            } else {
                $name = trim($amount.' '.($unit !== '' && strtolower($unit) !== 'undetermined' ? $unit : ''));
            }
            if ($modifier !== '' && ! str_contains(strtolower($name), strtolower($modifier))) {
                $name .= ' ('.$modifier.')';
            }
            if (trim($name) === '' || trim($name) === $amount) {
                continue;
            }

            $rows[$fdc][] = ['seq' => (int) ($row['seq_num'] ?? 0), 'ref' => (string) $row['id'], 'name' => mb_substr($name, 0, 120), 'grams' => round((float) $grams, 2)];
        }

        return array_map(fn ($list) => $this->sortPortions($list), $rows);
    }

    /**
     * @param  list<array{seq: int, ref: string, name: string, grams: float}>  $list
     * @return list<array{ref: string, name: string, grams: float}>
     */
    private function sortPortions(array $list): array
    {
        usort($list, fn ($a, $b) => [$a['seq'] ?: PHP_INT_MAX, (int) $a['ref']] <=> [$b['seq'] ?: PHP_INT_MAX, (int) $b['ref']]);

        return array_map(fn ($p) => ['ref' => $p['ref'], 'name' => $p['name'], 'grams' => $p['grams']], $list);
    }

    /** @return array<string, string> */
    private function categories(string $file): array
    {
        if (! is_file($file)) {
            return [];
        }
        $out = [];
        foreach ($this->rows($file) as $row) {
            $out[(string) $row['id']] = trim((string) ($row['description'] ?? ''));
        }

        return $out;
    }

    /** Refuses to import when nutrient.csv reports a unit different from the one this mapping assumes. */
    private function assertCsvUnits(string $file): void
    {
        $seen = [];
        foreach ($this->rows($file) as $row) {
            $id = (int) ($row['id'] ?? 0);
            if (isset(self::NUTRIENTS[$id])) {
                $seen[$id] = strtoupper(trim((string) ($row['unit_name'] ?? '')));
            }
        }
        foreach ($seen as $id => $unit) {
            if ($unit !== self::NUTRIENTS[$id][1]) {
                throw new InvalidArgumentException("Nutrient {$id} has unit {$unit} in nutrient.csv, expected ".self::NUTRIENTS[$id][1].'. Import aborted.');
            }
        }
    }

    /**
     * Streams a CSV file as header-keyed rows (UTF-8 BOM tolerated).
     *
     * @return \Generator<int, array<string, string>>
     */
    private function rows(string $file): \Generator
    {
        $handle = fopen($file, 'rb');
        if ($handle === false) {
            throw new InvalidArgumentException("Cannot read {$file}.");
        }

        try {
            $header = fgetcsv($handle, 0, ',', '"', '');
            if ($header === false || $header === [null]) {
                return;
            }
            $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);
            $header = array_map(fn ($h) => trim((string) $h), $header);

            while (($data = fgetcsv($handle, 0, ',', '"', '')) !== false) {
                if ($data === [null]) {
                    continue;
                }
                if (count($data) < count($header)) {
                    $data = array_pad($data, count($header), '');
                }
                yield array_combine($header, array_slice($data, 0, count($header)));
            }
        } finally {
            fclose($handle);
        }
    }
}
