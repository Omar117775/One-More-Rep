<?php

namespace App\Services\Nutrition\Food;

use Illuminate\Support\Facades\DB;

/**
 * Read-only integrity snapshot of the food catalogue: row counts and fingerprints of everything that is NOT a
 * translation (nutrition values, English names, kinds, categories, provenance, portion grams). Used to prove that an
 * Arabic-name import changed names only: the fingerprints must be identical before and after. Raw column values are
 * hashed exactly as the driver returns them, so compare snapshots taken on the same database only.
 */
class FoodCatalogSnapshot
{
    /** Food columns that a translation must never change (everything except name_ar, name_ar_normalized, timestamps). */
    private const FOOD_COLUMNS = ['id', 'name_en', 'name_en_normalized', 'kind', 'category', 'brand', 'barcode', 'kcal', 'protein_g',
        'carbs_g', 'fat_g', 'fiber_g', 'sodium_mg', 'sugars_g', 'sat_fat_g', 'data_quality', 'source', 'source_ref', 'source_license',
        'source_release', 'source_note', 'is_active', 'reviewed_by', 'reviewed_at', 'created_by', 'deleted_at'];

    private const NUTRITION_COLUMNS = ['id', 'kcal', 'protein_g', 'carbs_g', 'fat_g', 'fiber_g', 'sodium_mg', 'sugars_g', 'sat_fat_g'];

    private const PORTION_COLUMNS = ['id', 'food_id', 'name_en', 'grams', 'is_default', 'source', 'source_ref', 'source_note', 'deleted_at'];

    /**
     * @return array{counts: array<string, int>, fingerprints: array<string, string>}
     */
    public function take(): array
    {
        return ['counts' => $this->counts(), 'fingerprints' => $this->fingerprints()];
    }

    /** @return array<string, int> */
    public function counts(): array
    {
        $foods = DB::table('foods');
        $portions = DB::table('food_portions');
        $blank = fn (string $column) => fn ($q) => $q->whereNull($column)->orWhereRaw("TRIM({$column}) = ''");

        return [
            'foods_total' => (clone $foods)->count(),
            'foods_live' => (clone $foods)->whereNull('deleted_at')->count(),
            'foods_live_active' => (clone $foods)->whereNull('deleted_at')->where('is_active', true)->count(),
            'foods_soft_deleted' => (clone $foods)->whereNotNull('deleted_at')->count(),
            'foods_with_name_ar' => (clone $foods)->whereNotNull('name_ar')->whereRaw("TRIM(name_ar) <> ''")->count(),
            'foods_missing_name_ar' => (clone $foods)->where($blank('name_ar'))->count(),
            'foods_missing_name_en' => (clone $foods)->where($blank('name_en'))->count(),
            'foods_name_ar_without_normalized' => (clone $foods)->whereNotNull('name_ar')->whereNull('name_ar_normalized')->count(),
            'foods_duplicate_ids' => (clone $foods)->count() - (int) (clone $foods)->distinct()->count('id'),
            'foods_duplicate_source_refs' => (int) DB::query()->fromSub(
                DB::table('foods')->select('source', 'source_ref')->whereNotNull('source_ref')->groupBy('source', 'source_ref')->havingRaw('COUNT(*) > 1'),
                'dupes'
            )->count(),
            'portions_total' => (clone $portions)->count(),
            'portions_live' => (clone $portions)->whereNull('deleted_at')->count(),
            'portions_soft_deleted' => (clone $portions)->whereNotNull('deleted_at')->count(),
            'portions_with_name_ar' => (clone $portions)->whereNotNull('name_ar')->whereRaw("TRIM(name_ar) <> ''")->count(),
            'portions_missing_name_ar' => (clone $portions)->where($blank('name_ar'))->count(),
            'portions_duplicate_ids' => (clone $portions)->count() - (int) (clone $portions)->distinct()->count('id'),
            'aliases_total' => DB::table('food_aliases')->count(),
            'food_log_entries_total' => DB::table('food_log_entries')->count(),
        ];
    }

    /** @return array<string, string> SHA-256 per protected column set, rows ordered by id */
    public function fingerprints(): array
    {
        return [
            'foods_protected_columns' => $this->hash('foods', self::FOOD_COLUMNS),
            'foods_nutrition' => $this->hash('foods', self::NUTRITION_COLUMNS),
            'foods_name_en' => $this->hash('foods', ['id', 'name_en']),
            'portions_protected_columns' => $this->hash('food_portions', self::PORTION_COLUMNS),
        ];
    }

    /** @param  list<string>  $columns */
    private function hash(string $table, array $columns): string
    {
        $context = hash_init('sha256');
        DB::table($table)->select($columns)->orderBy('id')->chunk(500, function ($rows) use ($context, $columns) {
            foreach ($rows as $row) {
                $values = [];
                foreach ($columns as $column) {
                    $value = $row->{$column};
                    $values[] = $value === null ? "\0" : (string) $value;
                }
                hash_update($context, implode("\x1F", $values)."\x1E");
            }
        });

        return hash_final($context);
    }
}
