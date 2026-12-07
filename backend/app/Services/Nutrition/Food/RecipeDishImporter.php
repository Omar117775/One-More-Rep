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
use App\Models\RecipeIngredient;
use App\Services\Audit\AuditLogger;
use App\Support\Text\FoodTextNormalizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;

/**
 * Imports recipe-calculated dishes (database/data/recipe_dishes.json).
 *
 * Each dish is stored as a `recipe` food. Its ingredient rows point at USDA FoodData Central foods (source usda_fdc,
 * source_ref = fdc_id), and its per-100 g values are computed by the NutritionEngine, never typed, exactly as an
 * admin-built recipe (data_quality calculated, source recipe). A dish is skipped and reported when an ingredient is
 * not in the live catalogue, when another live food already has its English name, or when the computed profile
 * fails the Atwater energy gate. Foods are created active and unreviewed; aliases are pending; one default portion.
 * Idempotent: an existing recipe food with the same English name (live, deleted or reviewed) is never touched.
 * Dry run unless $apply.
 */
class RecipeDishImporter
{
    public const ALIAS_PROVENANCE_PREFIX = 'Recipe dataset (backend/database/data/recipe_dishes.json): alias of ';

    private const MAX_FILE_BYTES = 2_000_000;

    public function __construct(private readonly AuditLogger $audit, private readonly NutritionEngine $engine) {}

    public static function defaultPath(): string
    {
        return database_path('data/recipe_dishes.json');
    }

    /** @return list<array<string, mixed>> */
    public function load(?string $path = null): array
    {
        $path ??= self::defaultPath();
        if (! is_file($path) || filesize($path) > self::MAX_FILE_BYTES) {
            throw new InvalidArgumentException('Recipe file not found or too large.');
        }
        $data = json_decode((string) file_get_contents($path), true);
        if (! is_array($data) || ! isset($data['dishes']) || ! is_array($data['dishes']) || ! array_is_list($data['dishes']) || $data['dishes'] === []) {
            throw new InvalidArgumentException('Recipe file must be {"dishes": [...]} with at least one dish.');
        }

        return $data['dishes'];
    }

    /**
     * @param  list<mixed>  $dishes
     * @return array<string, mixed> counters plus `problems` (list of strings)
     */
    public function run(array $dishes, bool $apply): array
    {
        $stats = [
            'dishes_read' => count($dishes), 'dishes_invalid' => 0, 'dishes_created' => 0, 'dishes_skipped_existing' => 0,
            'dishes_skipped_name_taken' => 0, 'dishes_backfilled' => 0, 'dishes_missing_ingredients' => 0, 'dishes_energy_inconsistent' => 0,
            'ingredient_rows' => 0, 'aliases_created' => 0, 'portions_created' => 0, 'missing_fdc_ids' => [], 'problems' => [],
        ];

        $valid = [];
        foreach ($dishes as $index => $dish) {
            $error = $this->validate($dish, array_keys($valid));
            if ($error !== null) {
                $stats['dishes_invalid']++;
                $label = is_array($dish) && is_string($dish['slug'] ?? null) ? $dish['slug'] : "#{$index}";
                $stats['problems'][] = "{$label}: {$error}";

                continue;
            }
            $valid[$dish['slug']] = $dish;
        }

        $fdcIds = [];
        foreach ($valid as $dish) {
            foreach ($dish['ingredients'] as $ingredient) {
                $fdcIds[(string) $ingredient['fdc_id']] = true;
            }
        }
        $ingredients = Food::query()
            ->where('source', FoodRecordSource::USDA_FDC->value)
            ->whereIn('source_ref', array_keys($fdcIds))
            ->where('is_active', true)
            ->where('kind', '!=', FoodKind::RECIPE->value)
            ->get()
            ->keyBy('source_ref');

        $plan = [];
        $backfill = [];
        foreach ($valid as $slug => $dish) {
            $normalized = FoodTextNormalizer::normalize($dish['name_en']);
            $existing = Food::withTrashed()->where('kind', FoodKind::RECIPE->value)->where('source', FoodRecordSource::RECIPE->value)
                ->where('name_en_normalized', $normalized)->first();
            if ($existing !== null) {
                $stats['dishes_skipped_existing']++;
                // An untouched importer-created dish that predates sugars / saturated fat gets those two values filled in (nothing else).
                if (! $existing->trashed() && $existing->sugars_g === null && $existing->sat_fat_g === null
                    && $existing->created_by === null && $existing->reviewed_at === null) {
                    $backfill[] = ['food' => $existing, 'dish' => $dish];
                }

                continue;
            }
            if (Food::query()->where('name_en_normalized', $normalized)->exists()) {
                $stats['dishes_skipped_name_taken']++;
                $stats['problems'][] = "{$slug}: another live food is already named \"{$dish['name_en']}\"; skipped.";

                continue;
            }

            $missing = [];
            $rows = [];
            foreach ($dish['ingredients'] as $ingredient) {
                $food = $ingredients->get((string) $ingredient['fdc_id']);
                if ($food === null) {
                    $missing[] = (string) $ingredient['fdc_id'];

                    continue;
                }
                $rows[] = ['food' => $food, 'grams' => (float) $ingredient['grams']];
            }
            if ($missing !== []) {
                $stats['dishes_missing_ingredients']++;
                foreach ($missing as $id) {
                    $stats['missing_fdc_ids'][$id] = true;
                }

                continue;
            }

            $profile = $this->profile($dish, $rows);
            $energy = AtwaterEnergyGate::check((float) $profile['kcal'], (float) $profile['protein_g'], (float) $profile['carbs_g'], (float) $profile['fat_g'], $profile['fiber_g'] !== null ? (float) $profile['fiber_g'] : null);
            if (! $energy['ok']) {
                $stats['dishes_energy_inconsistent']++;
                $stats['problems'][] = "{$slug}: computed {$profile['kcal']} kcal is not consistent with its macros; skipped.";

                continue;
            }

            $stats['dishes_created']++;
            $stats['ingredient_rows'] += count($rows);
            $stats['aliases_created'] += count($this->aliases($dish));
            $stats['portions_created'] += count($this->portionList($dish));
            $plan[] = ['dish' => $dish, 'rows' => $rows, 'profile' => $profile];
        }

        $backfillPlan = [];
        foreach ($backfill as $item) {
            $rows = [];
            foreach ($item['dish']['ingredients'] as $ingredient) {
                $food = $ingredients->get((string) $ingredient['fdc_id']);
                if ($food === null) {
                    continue 2;
                }
                $rows[] = ['food' => $food, 'grams' => (float) $ingredient['grams']];
            }
            $profile = $this->profile($item['dish'], $rows);
            if ($profile['sugars_g'] !== null || $profile['sat_fat_g'] !== null) {
                $stats['dishes_backfilled']++;
                $backfillPlan[] = ['food' => $item['food'], 'sugars_g' => $profile['sugars_g'], 'sat_fat_g' => $profile['sat_fat_g']];
            }
        }

        $stats['missing_fdc_ids'] = array_map('strval', array_keys($stats['missing_fdc_ids']));
        sort($stats['missing_fdc_ids']);

        if ($apply && ($plan !== [] || $backfillPlan !== [])) {
            DB::transaction(function () use ($plan, $backfillPlan, $stats) {
                foreach ($plan as $item) {
                    $this->write($item);
                }
                foreach ($backfillPlan as $item) {
                    $item['food']->forceFill(['sugars_g' => $item['sugars_g'], 'sat_fat_g' => $item['sat_fat_g']])->save();
                }
                $this->audit->log(null, AuditAction::FOOD_RECIPE_DATASET_IMPORTED->value, new Food, array_diff_key($stats, ['problems' => true, 'missing_fdc_ids' => true]) + [
                    'source' => 'recipe_dishes.json',
                ]);
            });
        }

        return $stats;
    }

    /**
     * Per-100 g profile of the finished dish. Ingredient grams are summed as listed; when the dish states `yield_g` (cooked
     * weight of the whole batch, e.g. raw rice listed but cooked rice served) every value is scaled by listed grams / yield.
     * Sugars and saturated fat are carried the same way and stay null when any ingredient lacks them.
     *
     * @param  array<string, mixed>  $dish
     * @param  list<array{food: Food, grams: float}>  $rows
     * @return array<string, float|null>
     */
    private function profile(array $dish, array $rows): array
    {
        $profile = $this->engine->recipePer100g(array_map(fn ($r) => ['per100g' => $r['food']->per100g(), 'grams' => $r['grams']], $rows));
        $total = array_sum(array_column($rows, 'grams'));
        foreach (['sugars_g', 'sat_fat_g'] as $extra) {
            $sum = 0.0;
            $known = true;
            foreach ($rows as $row) {
                $value = $row['food']->{$extra};
                if ($value === null) {
                    $known = false;

                    break;
                }
                $sum += (float) $value * $row['grams'] / 100;
            }
            $profile[$extra] = $known ? round($sum / $total * 100, 2) : null;
        }
        if (isset($dish['yield_g']) && (float) $dish['yield_g'] > 0) {
            $factor = $total / (float) $dish['yield_g'];
            foreach ($profile as $nutrient => $value) {
                if ($value !== null) {
                    $profile[$nutrient] = round($value * $factor, 2);
                }
            }
        }

        return $profile;
    }

    /**
     * @param  array<string, mixed>  $dish
     * @return list<array{name_en: string, name_ar: string, grams: float|int|string}>
     */
    private function portionList(array $dish): array
    {
        return array_values($dish['portions'] ?? [$dish['portion']]);
    }

    /** @param  list<string>  $seenSlugs */
    private function validate(mixed $dish, array $seenSlugs): ?string
    {
        if (! is_array($dish)) {
            return 'entry is not an object';
        }
        $validator = Validator::make($dish, [
            'slug' => ['required', 'string', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', 'max:80'],
            'name_en' => ['required', 'string', 'min:2', 'max:200'],
            'name_ar' => ['required', 'string', 'min:2', 'max:200', 'regex:/\p{Arabic}/u'],
            'category' => ['required', 'string', 'max:120'],
            'aliases_en' => ['present', 'array', 'max:10'],
            'aliases_en.*' => ['string', 'min:2', 'max:120'],
            'aliases_ar' => ['present', 'array', 'max:10'],
            'aliases_ar.*' => ['string', 'min:2', 'max:120'],
            'portion' => ['required_without:portions', 'array'],
            'portion.name_en' => ['required_with:portion', 'string', 'max:120'],
            'portion.name_ar' => ['required_with:portion', 'string', 'max:120'],
            'portion.grams' => ['required_with:portion', 'numeric', 'min:1', 'max:2000'],
            'portions' => ['required_without:portion', 'array', 'min:1', 'max:8'],
            'portions.*.name_en' => ['required', 'string', 'max:120'],
            'portions.*.name_ar' => ['required', 'string', 'max:120'],
            'portions.*.grams' => ['required', 'numeric', 'min:1', 'max:2000'],
            'yield_g' => ['nullable', 'numeric', 'min:1', 'max:20000'],
            'recipe_note' => ['required', 'string', 'max:300'],
            'ingredients' => ['required', 'array', 'min:1', 'max:50'],
            'ingredients.*.fdc_id' => ['required', 'integer', 'min:1'],
            'ingredients.*.grams' => ['required', 'numeric', 'gt:0', 'max:5000'],
        ]);
        if ($validator->fails()) {
            return implode(' ', $validator->errors()->all());
        }
        if (in_array($dish['slug'], $seenSlugs, true)) {
            return 'duplicate slug';
        }
        $ids = array_map(fn ($i) => (int) $i['fdc_id'], $dish['ingredients']);
        if (count(array_unique($ids)) !== count($ids)) {
            return 'an ingredient appears more than once';
        }
        // Every stored string, checked as it will be stored (trimmed) and as given.
        $texts = [$dish['name_en'], $dish['name_ar'], $dish['category'], $dish['recipe_note'], ...$dish['aliases_en'], ...$dish['aliases_ar']];
        $portionNames = [];
        foreach ($this->portionList($dish) as $portion) {
            $texts[] = $portion['name_en'];
            $texts[] = $portion['name_ar'];
            $portionNames[] = FoodTextNormalizer::normalize($portion['name_en']);
        }
        if (count(array_unique($portionNames)) !== count($portionNames)) {
            return 'a portion name appears more than once';
        }
        foreach ($texts as $text) {
            if (preg_match('/^\s*[=+\-@\t\r]/u', (string) $text)) {
                return 'text starts with a formula character';
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $dish
     * @return list<array{alias: string, normalized: string, locale: string}>
     */
    private function aliases(array $dish): array
    {
        $taken = [FoodTextNormalizer::normalize($dish['name_en']).'|en' => true, FoodTextNormalizer::normalize($dish['name_ar']).'|ar' => true];
        $out = [];
        foreach ([['en', $dish['aliases_en']], ['ar', $dish['aliases_ar']]] as [$locale, $list]) {
            foreach ($list as $alias) {
                $normalized = FoodTextNormalizer::normalize($alias);
                if ($normalized === '' || isset($taken[$normalized.'|'.$locale])) {
                    continue;
                }
                $taken[$normalized.'|'.$locale] = true;
                $out[] = ['alias' => trim($alias), 'normalized' => $normalized, 'locale' => $locale];
            }
        }

        return $out;
    }

    /** @param  array{dish: array<string, mixed>, rows: list<array{food: Food, grams: float}>, profile: array<string, float|null>}  $item */
    private function write(array $item): void
    {
        $dish = $item['dish'];
        $profile = $item['profile'];

        $food = new Food;
        $food->forceFill([
            'name_en' => $dish['name_en'], 'name_ar' => $dish['name_ar'],
            'name_en_normalized' => FoodTextNormalizer::normalize($dish['name_en']),
            'name_ar_normalized' => FoodTextNormalizer::normalize($dish['name_ar']),
            'kind' => FoodKind::RECIPE->value, 'category' => $dish['category'], 'is_active' => true,
            'kcal' => $profile['kcal'], 'protein_g' => $profile['protein_g'], 'carbs_g' => $profile['carbs_g'], 'fat_g' => $profile['fat_g'],
            'fiber_g' => $profile['fiber_g'], 'sodium_mg' => $profile['sodium_mg'], 'sugars_g' => $profile['sugars_g'], 'sat_fat_g' => $profile['sat_fat_g'],
            'data_quality' => FoodDataQuality::CALCULATED->value, 'source' => FoodRecordSource::RECIPE->value, 'source_ref' => null,
            'source_note' => mb_substr('Recipe dataset '.$dish['slug'].': computed from USDA SR Legacy ingredients. '.$dish['recipe_note'], 0, 500),
            'created_by' => null,
        ])->save();

        foreach ($item['rows'] as $i => $row) {
            (new RecipeIngredient)->forceFill(['recipe_id' => $food->id, 'ingredient_id' => $row['food']->id, 'grams' => $row['grams'], 'sort_order' => $i])->save();
        }

        foreach ($this->aliases($dish) as $alias) {
            (new FoodAlias)->forceFill([
                'food_id' => $food->id, 'alias' => $alias['alias'], 'alias_normalized' => $alias['normalized'], 'locale' => $alias['locale'],
                'status' => AliasStatus::PENDING->value, 'source' => AliasSource::CURATED_LIST->value,
                'source_note' => self::ALIAS_PROVENANCE_PREFIX.$dish['slug'], 'created_by' => null,
            ])->save();
        }

        foreach ($this->portionList($dish) as $index => $portion) {
            (new FoodPortion)->forceFill([
                'food_id' => $food->id, 'name_en' => $portion['name_en'], 'name_ar' => $portion['name_ar'],
                // Portions have no 'recipe' source (food_portions_source_check): it is an operator-curated serving, like an admin one.
                'grams' => $portion['grams'], 'is_default' => $index === 0, 'source' => FoodRecordSource::ADMIN->value,
                'source_note' => 'Typical serving (recipe dataset): '.$dish['slug'],
            ])->save();
        }
    }
}
