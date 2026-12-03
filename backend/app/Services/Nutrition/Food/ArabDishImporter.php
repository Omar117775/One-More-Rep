<?php

namespace App\Services\Nutrition\Food;

use App\Enums\Enums\AliasSource;
use App\Enums\Enums\AliasStatus;
use App\Enums\Enums\AuditAction;
use App\Enums\Enums\FoodDataQuality;
use App\Enums\Enums\FoodKind;
use App\Enums\Enums\FoodRecordSource;
use App\Models\Food;
use App\Models\FoodAlias;
use App\Models\FoodPortion;
use App\Services\Audit\AuditLogger;
use App\Support\Text\FoodTextNormalizer;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Imports the owner's Arab dishes dataset (database/data/arab_dishes.csv, docs/architecture/FOOD_DATABASE.md, "Arab dishes").
 *
 * One row = one dish with per-100 g estimates (data_quality estimate, source owner_dataset, source_ref = slug), pipe
 * separated English and Arabic aliases, and an optional typical portion. Idempotent by (source = owner_dataset,
 * source_ref = slug). Foods are created ACTIVE but UNREVIEWED: an admin reviews them afterwards. Aliases are created
 * PENDING (searchable, never used for automatic matching until approved), exactly like the curated alias list.
 * Existing foods are never changed unless $updateUnreviewed is set, and then only unreviewed live rows; reviewed and
 * soft-deleted foods are always skipped. Rejected alias tombstones are never resurrected. Dry run unless $apply.
 * Cells that start with = + - @ TAB or CR are rejected (spreadsheet formula injection).
 */
class ArabDishImporter
{
    public const PROVENANCE_PREFIX = 'Owner dataset (backend/database/data/arab_dishes.csv): alias of ';

    private const MAX_FILE_BYTES = 2_000_000;

    private const HEADER = [
        'slug', 'name_en', 'name_ar', 'aliases_en', 'aliases_ar', 'category', 'kind', 'kcal', 'protein_g', 'carbs_g', 'fat_g', 'fiber_g',
        'portion_name_en', 'portion_name_ar', 'portion_grams', 'data_quality', 'source_note',
    ];

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @return array<string, mixed> counters plus `problems` (list of strings)
     */
    public function run(string $path, bool $apply, bool $updateUnreviewed = false): array
    {
        $rows = [];
        $stats = [
            'rows_read' => 0, 'rows_invalid' => 0,
            'foods_to_create' => 0, 'foods_created' => 0, 'foods_to_update' => 0, 'foods_updated' => 0, 'foods_unchanged' => 0,
            'foods_skipped_existing' => 0, 'foods_skipped_reviewed' => 0, 'foods_skipped_deleted' => 0,
            'aliases_to_create' => 0, 'aliases_created' => 0, 'aliases_skipped_duplicate' => 0,
            'portions_to_create' => 0, 'portions_created' => 0,
            'problems' => [],
        ];
        $rows = $this->parse($this->read($path), $stats);

        $plan = [];
        foreach ($rows as $row) {
            $plan[] = $this->plan($row, $updateUnreviewed, $stats);
        }

        if (! $apply) {
            $stats['foods_to_create'] = $stats['foods_created'];
            $stats['foods_to_update'] = $stats['foods_updated'];
            $stats['aliases_to_create'] = $stats['aliases_created'];
            $stats['portions_to_create'] = $stats['portions_created'];
            $stats['foods_created'] = $stats['foods_updated'] = $stats['aliases_created'] = $stats['portions_created'] = 0;

            return $stats;
        }

        DB::transaction(function () use ($plan, &$stats) {
            foreach ($plan as $item) {
                $this->write($item);
            }
            $this->audit->log(null, AuditAction::FOOD_ARAB_DISHES_IMPORTED->value, new Food, [
                'rows_read' => $stats['rows_read'], 'rows_invalid' => $stats['rows_invalid'],
                'foods_created' => $stats['foods_created'], 'foods_updated' => $stats['foods_updated'],
                'foods_unchanged' => $stats['foods_unchanged'], 'foods_skipped_existing' => $stats['foods_skipped_existing'],
                'foods_skipped_reviewed' => $stats['foods_skipped_reviewed'], 'foods_skipped_deleted' => $stats['foods_skipped_deleted'],
                'aliases_created' => $stats['aliases_created'], 'portions_created' => $stats['portions_created'],
            ]);
        });

        return $stats;
    }

    /**
     * Decides what to do with one row and updates the counters (counted as "created/updated" in both modes; the
     * dry run reports them as "to create / to update").
     *
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>  $stats
     * @return array{row: array<string, mixed>, food: Food|null, action: string, aliases: list<array{alias: string, normalized: string, locale: string}>, portion: bool}
     */
    private function plan(array $row, bool $updateUnreviewed, array &$stats): array
    {
        $food = Food::withTrashed()->where('source', FoodRecordSource::OWNER_DATASET->value)->where('source_ref', $row['slug'])->first();
        $action = 'create';

        if ($food === null) {
            $stats['foods_created']++;
        } elseif ($food->trashed()) {
            $stats['foods_skipped_deleted']++;
            $action = 'none';
        } elseif ($food->reviewed_at !== null) {
            $stats['foods_skipped_reviewed']++;
            $action = 'none';
        } elseif (! $updateUnreviewed) {
            $stats['foods_skipped_existing']++;
            $action = 'none';
        } elseif ($this->differs($food, $row)) {
            $stats['foods_updated']++;
            $action = 'update';
        } else {
            $stats['foods_unchanged']++;
            $action = 'none';
        }

        $aliases = [];
        if ($action !== 'none' || ($food !== null && ! $food->trashed())) {
            $aliases = $this->newAliases($food, $row, $stats);
        }

        $portion = false;
        if ($row['portion_grams'] !== null && ($food === null || (! $food->trashed() && ! $food->portions()->withTrashed()->exists()))) {
            $portion = true;
            $stats['portions_created']++;
        }

        return ['row' => $row, 'food' => $food, 'action' => $action, 'aliases' => $aliases, 'portion' => $portion];
    }

    /**
     * Aliases of the row that do not exist yet (any status, so a rejected tombstone stays rejected) and differ from
     * the food's own names.
     *
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>  $stats
     * @return list<array{alias: string, normalized: string, locale: string}>
     */
    private function newAliases(?Food $food, array $row, array &$stats): array
    {
        $taken = [
            FoodTextNormalizer::normalize($row['name_en']).'|en' => true,
            FoodTextNormalizer::normalize($row['name_ar']).'|ar' => true,
        ];
        if ($food !== null) {
            foreach (DB::table('food_aliases')->where('food_id', $food->id)->get(['alias_normalized', 'locale']) as $existing) {
                $taken[$existing->alias_normalized.'|'.($existing->locale === 'en' ? 'en' : 'ar')] = true;
            }
        }

        $out = [];
        foreach ([['en', $row['aliases_en']], ['ar', $row['aliases_ar']]] as [$locale, $list]) {
            foreach ($list as $alias) {
                $normalized = FoodTextNormalizer::normalize($alias);
                $key = $normalized.'|'.$locale;
                if ($normalized === '' || isset($taken[$key])) {
                    $stats['aliases_skipped_duplicate']++;

                    continue;
                }
                $taken[$key] = true;
                $out[] = ['alias' => $alias, 'normalized' => $normalized, 'locale' => $locale];
                $stats['aliases_created']++;
            }
        }

        return $out;
    }

    /** @param  array<string, mixed>  $row */
    private function differs(Food $food, array $row): bool
    {
        $attributes = $this->attributes($row);
        foreach ($attributes as $key => $value) {
            $current = $food->getAttribute($key);
            if ($current instanceof \BackedEnum) {
                $current = $current->value;
            }
            if (is_numeric($value) && is_numeric($current) ? abs((float) $value - (float) $current) > 0.0001 : ($value !== $current)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function attributes(array $row): array
    {
        return [
            'name_en' => $row['name_en'], 'name_ar' => $row['name_ar'],
            'name_en_normalized' => FoodTextNormalizer::normalize($row['name_en']),
            'name_ar_normalized' => FoodTextNormalizer::normalize($row['name_ar']),
            'kind' => FoodKind::DISH->value, 'category' => $row['category'],
            'kcal' => $row['kcal'], 'protein_g' => $row['protein_g'], 'carbs_g' => $row['carbs_g'], 'fat_g' => $row['fat_g'], 'fiber_g' => $row['fiber_g'],
            'data_quality' => FoodDataQuality::ESTIMATE->value, 'source_note' => $row['source_note'],
        ];
    }

    /** @param  array{row: array<string, mixed>, food: Food|null, action: string, aliases: list<array{alias: string, normalized: string, locale: string}>, portion: bool}  $item */
    private function write(array $item): void
    {
        $row = $item['row'];
        $food = $item['food'];

        if ($item['action'] === 'create') {
            $food = new Food;
            $food->forceFill($this->attributes($row) + [
                'source' => FoodRecordSource::OWNER_DATASET->value, 'source_ref' => $row['slug'], 'is_active' => true,
            ])->save();
        } elseif ($item['action'] === 'update' && $food !== null) {
            $food->forceFill($this->attributes($row))->save();
        }
        if ($food === null) {
            return;
        }

        foreach ($item['aliases'] as $alias) {
            (new FoodAlias)->forceFill([
                'food_id' => $food->id, 'alias' => $alias['alias'], 'alias_normalized' => $alias['normalized'], 'locale' => $alias['locale'],
                'status' => AliasStatus::PENDING->value, 'source' => AliasSource::CURATED_LIST->value,
                'source_note' => self::PROVENANCE_PREFIX.$row['slug'], 'created_by' => null,
            ])->save();
        }

        if ($item['portion']) {
            (new FoodPortion)->forceFill([
                'food_id' => $food->id, 'name_en' => $row['portion_name_en'], 'name_ar' => $row['portion_name_ar'], 'grams' => $row['portion_grams'],
                'is_default' => true, 'source' => FoodRecordSource::OWNER_DATASET->value,
                'source_note' => 'Typical serving estimate (owner dataset arab_dishes.csv): '.$row['slug'],
            ])->save();
        }
    }

    private function read(string $path): string
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new InvalidArgumentException('The dataset file does not exist or is not readable.');
        }
        if (filesize($path) > self::MAX_FILE_BYTES) {
            throw new InvalidArgumentException('The dataset file is larger than 2 MB.');
        }
        $contents = (string) file_get_contents($path);
        $contents = preg_replace('/^\xEF\xBB\xBF/', '', $contents) ?? $contents;
        if (! mb_check_encoding($contents, 'UTF-8')) {
            throw new InvalidArgumentException('The dataset file must be UTF-8.');
        }

        return $contents;
    }

    /**
     * @param  array<string, mixed>  $stats
     * @return list<array<string, mixed>>
     */
    private function parse(string $contents, array &$stats): array
    {
        $out = [];
        $seen = [];
        $headerSeen = false;

        foreach (preg_split('/\r\n|\n|\r/', $contents) ?: [] as $index => $line) {
            $number = $index + 1;
            if (trim($line) === '' || str_starts_with(ltrim($line), '#')) {
                continue;
            }
            $raw = array_map(fn ($c) => (string) $c, str_getcsv($line, ',', '"', ''));
            $cells = array_map('trim', $raw);

            if (! $headerSeen) {
                if (array_map('strtolower', $cells) !== self::HEADER) {
                    throw new InvalidArgumentException('The first line must be the header: '.implode(',', self::HEADER));
                }
                $headerSeen = true;

                continue;
            }

            $stats['rows_read']++;
            if (count($cells) !== count(self::HEADER)) {
                $this->invalid($stats, $number, 'expected '.count(self::HEADER).' columns');

                continue;
            }
            $row = array_combine(self::HEADER, $cells);
            $problem = $this->validate($row, $raw, $seen);
            if ($problem !== null) {
                $this->invalid($stats, $number, $problem);

                continue;
            }
            $seen[$row['slug']] = true;

            $out[] = [
                'slug' => $row['slug'], 'name_en' => $row['name_en'], 'name_ar' => $row['name_ar'],
                'aliases_en' => $this->aliasList($row['aliases_en']), 'aliases_ar' => $this->aliasList($row['aliases_ar']),
                'category' => $row['category'], 'kcal' => (float) $row['kcal'], 'protein_g' => (float) $row['protein_g'],
                'carbs_g' => (float) $row['carbs_g'], 'fat_g' => (float) $row['fat_g'],
                'fiber_g' => $row['fiber_g'] === '' ? null : (float) $row['fiber_g'],
                'portion_name_en' => $row['portion_name_en'], 'portion_name_ar' => $row['portion_name_ar'],
                'portion_grams' => $row['portion_grams'] === '' ? null : (float) $row['portion_grams'],
                'source_note' => $row['source_note'],
            ];
        }

        if (! $headerSeen) {
            throw new InvalidArgumentException('The dataset file has no header line.');
        }

        return $out;
    }

    /**
     * @param  array<string, string>  $row
     * @param  list<string>  $raw
     * @param  array<string, true>  $seen
     */
    private function validate(array $row, array $raw, array $seen): ?string
    {
        foreach ($raw as $cell) {
            foreach ([$cell, ltrim($cell)] as $candidate) {
                if ($candidate !== '' && in_array($candidate[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
                    return 'cells must not start with = + - @ or a tab/carriage return (spreadsheet formula)';
                }
            }
        }
        if (preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $row['slug']) !== 1 || strlen($row['slug']) > 64) {
            return 'slug must be lowercase letters, digits and hyphens (at most 64 characters)';
        }
        if (isset($seen[$row['slug']])) {
            return 'duplicate slug '.$row['slug'];
        }
        foreach (['name_en', 'name_ar'] as $name) {
            if ($row[$name] === '' || mb_strlen($row[$name]) > 200 || FoodTextNormalizer::normalize($row[$name]) === '') {
                return "{$name} is required (1 to 200 characters)";
            }
        }
        if (preg_match('/\p{Arabic}/u', $row['name_ar']) !== 1) {
            return 'name_ar must contain Arabic letters';
        }
        if ($row['category'] === '' || mb_strlen($row['category']) > 80) {
            return 'category is required (at most 80 characters)';
        }
        if ($row['kind'] !== FoodKind::DISH->value) {
            return 'kind must be dish';
        }
        if ($row['data_quality'] !== FoodDataQuality::ESTIMATE->value) {
            return 'data_quality must be estimate';
        }
        if ($row['source_note'] === '' || mb_strlen($row['source_note']) > 500) {
            return 'source_note is required (at most 500 characters)';
        }
        foreach (['kcal' => 1000, 'protein_g' => 100, 'carbs_g' => 100, 'fat_g' => 100] as $column => $max) {
            if (! is_numeric($row[$column]) || (float) $row[$column] < 0 || (float) $row[$column] > $max) {
                return "{$column} must be a number from 0 to {$max}";
            }
        }
        if ($row['fiber_g'] !== '' && (! is_numeric($row['fiber_g']) || (float) $row['fiber_g'] < 0 || (float) $row['fiber_g'] > 100)) {
            return 'fiber_g must be empty or a number from 0 to 100';
        }
        // Our own estimates must add up: stated kcal within the Atwater tolerance of protein/carbs/fat (AtwaterEnergyGate).
        $energy = AtwaterEnergyGate::check((float) $row['kcal'], (float) $row['protein_g'], (float) $row['carbs_g'], (float) $row['fat_g'], $row['fiber_g'] !== '' ? (float) $row['fiber_g'] : null);
        if (! $energy['ok']) {
            return sprintf('kcal %s is inconsistent with protein, carbs and fat (Atwater estimate %s kcal, off by %s kcal)', $row['kcal'], $energy['expected_kcal'], $energy['deviation_kcal']);
        }
        $portion = [$row['portion_name_en'], $row['portion_name_ar'], $row['portion_grams']];
        if (count(array_filter($portion, fn ($v) => $v !== '')) !== 0) {
            if (in_array('', $portion, true) || mb_strlen($row['portion_name_en']) > 120 || mb_strlen($row['portion_name_ar']) > 120
                || ! is_numeric($row['portion_grams']) || (float) $row['portion_grams'] <= 0 || (float) $row['portion_grams'] > 5000) {
                return 'the portion needs name_en, name_ar (at most 120 characters) and grams (above 0, at most 5000), or all three empty';
            }
        }
        foreach ([...$this->aliasList($row['aliases_en']), ...$this->aliasList($row['aliases_ar'])] as $alias) {
            if (mb_strlen($alias) > 200) {
                return 'an alias is longer than 200 characters';
            }
        }

        return null;
    }

    /** @return list<string> */
    private function aliasList(string $cell): array
    {
        return array_values(array_filter(array_map('trim', explode('|', $cell)), fn ($a) => $a !== ''));
    }

    /** @param  array<string, mixed>  $stats */
    private function invalid(array &$stats, int $line, string $reason): void
    {
        $stats['rows_invalid']++;
        $stats['problems'][] = "Line {$line}: {$reason}.";
    }
}
