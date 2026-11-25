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
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\Text\FoodTextNormalizer;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Admin writes of the food database. Every write is audited (ids, field names and counts only, never values).
 * Recipes are special: their per-100 g values are never typed, they are computed by the NutritionEngine from the
 * ingredient rows and stored as a snapshot (data_quality = calculated, source = recipe).
 */
class FoodService
{
    /** Columns whose change (or a change of provenance) invalidates a previous review. */
    private const REVIEW_RESET_FIELDS = ['name_en', 'name_ar', 'kcal', 'protein_g', 'carbs_g', 'fat_g', 'fiber_g', 'sugars_g', 'sat_fat_g', 'sodium_mg', 'data_quality', 'source', 'source_ref', 'source_license', 'source_note'];

    private const FILLABLE = ['name_en', 'name_ar', 'category', 'brand', 'barcode', 'kcal', 'protein_g', 'carbs_g', 'fat_g', 'fiber_g', 'sugars_g', 'sat_fat_g', 'sodium_mg', 'data_quality', 'source', 'source_ref', 'source_license', 'source_note', 'is_active'];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly NutritionEngine $engine,
    ) {}

    /** @param  array<string, mixed>  $data validated StoreFoodRequest payload */
    public function create(User $actor, array $data): Food
    {
        return DB::transaction(function () use ($actor, $data) {
            $kind = FoodKind::from($data['kind']);
            $food = new Food;
            $food->forceFill(Arr::only($data, self::FILLABLE));
            $food->kind = $kind;
            $food->is_active = (bool) ($data['is_active'] ?? true);
            $food->created_by = $actor->id;
            $this->applyNames($food);

            if ($kind === FoodKind::RECIPE) {
                $ingredients = $this->resolveIngredients($data['ingredients'] ?? []);
                $this->applyRecipeProfile($food, $ingredients);
                $food->source_note = $food->source_note ?: 'Computed by the Nutrition Engine from its ingredients.';
            }

            $food->save();

            if ($kind === FoodKind::RECIPE) {
                $this->writeIngredientRows($food, $data['ingredients']);
            }

            $this->audit->log($actor, AuditAction::FOOD_CREATED->value, $food, ['kind' => $kind->value, 'source' => $food->source->value]);

            return $food->fresh(['portions', 'aliases', 'ingredients.ingredient']);
        });
    }

    /** @param  array<string, mixed>  $data validated UpdateFoodRequest payload (kind is immutable) */
    public function update(User $actor, Food $food, array $data): Food
    {
        return DB::transaction(function () use ($actor, $food, $data) {
            $food = Food::query()->lockForUpdate()->findOrFail($food->id);
            $fields = Arr::only($data, self::FILLABLE);
            if ($food->kind === FoodKind::RECIPE) {
                // Recipe numbers and provenance belong to the engine.
                $fields = Arr::only($fields, ['name_en', 'name_ar', 'category', 'brand', 'barcode', 'source_note', 'source_license', 'is_active']);
            }

            $food->fill([]);
            foreach ($fields as $key => $value) {
                $food->setAttribute($key, $value);
            }
            $this->applyNames($food);

            $changed = array_keys($food->getDirty());
            if (array_intersect($changed, self::REVIEW_RESET_FIELDS) !== []) {
                $food->reviewed_by = null;
                $food->reviewed_at = null;
            }

            if ($changed === []) {
                return $food->load(['portions', 'aliases', 'ingredients.ingredient']);
            }

            $food->save();
            $this->audit->log($actor, AuditAction::FOOD_UPDATED->value, $food, ['fields' => array_values(array_diff($changed, ['updated_at']))]);

            if (array_intersect($changed, ['kcal', 'protein_g', 'carbs_g', 'fat_g', 'fiber_g', 'sodium_mg']) !== []) {
                $this->recomputeRecipesUsing($actor, $food);
            }

            return $food->fresh(['portions', 'aliases', 'ingredients.ingredient']);
        });
    }

    public function delete(User $actor, Food $food): void
    {
        DB::transaction(function () use ($actor, $food) {
            $food = Food::query()->lockForUpdate()->findOrFail($food->id);

            $usedBy = RecipeIngredient::query()->where('ingredient_id', $food->id)
                ->whereIn('recipe_id', Food::query()->select('id'))->count();
            if ($usedBy > 0) {
                throw ValidationException::withMessages(['food' => __('This food is an ingredient of a recipe. Remove it from the recipe first.')]);
            }

            $food->delete();
            $this->audit->log($actor, AuditAction::FOOD_DELETED->value, $food, []);
        });
    }

    public function review(User $actor, Food $food): Food
    {
        $food->forceFill(['reviewed_by' => $actor->id, 'reviewed_at' => now()])->save();
        $this->audit->log($actor, AuditAction::FOOD_REVIEWED->value, $food, []);

        return $food->fresh(['portions', 'aliases', 'ingredients.ingredient']);
    }

    // ------------------------------------------------------------------ aliases

    /** @param  array{alias: string, locale: string}  $data */
    public function addAlias(User $actor, Food $food, array $data): FoodAlias
    {
        $normalized = FoodTextNormalizer::normalize($data['alias']);
        if ($normalized === '') {
            throw ValidationException::withMessages(['alias' => __('The alias must contain letters or digits.')]);
        }
        if (FoodAlias::query()->where('food_id', $food->id)->where('alias_normalized', $normalized)->where('locale', $data['locale'])->exists()) {
            throw ValidationException::withMessages(['alias' => __('This alias already exists for the food.')]);
        }

        $alias = new FoodAlias;
        $alias->forceFill([
            'food_id' => $food->id,
            'alias' => trim($data['alias']),
            'alias_normalized' => $normalized,
            'locale' => $data['locale'],
            'created_by' => $actor->id,
            // The admin who types an alias is its reviewer.
            'status' => AliasStatus::APPROVED->value,
            'source' => AliasSource::ADMIN->value,
            'reviewed_by' => $actor->id,
            'reviewed_at' => now(),
        ])->save();
        $this->audit->log($actor, AuditAction::FOOD_ALIAS_ADDED->value, $food, ['alias_id' => $alias->id, 'locale' => $data['locale']]);

        return $alias;
    }

    /** Approve one pending (or rejected: a mistaken rejection is reversible) alias; idempotent for an already approved one. */
    public function approveAlias(User $actor, Food $food, FoodAlias $alias): FoodAlias
    {
        return DB::transaction(function () use ($actor, $food, $alias) {
            $locked = FoodAlias::query()->where('food_id', $food->id)->lockForUpdate()->findOrFail($alias->id);
            if ($locked->status === AliasStatus::APPROVED) {
                return $locked;
            }

            // Recorded so the audit trail shows when a rejection was reversed.
            $from = $locked->status->value;
            $locked->forceFill(['status' => AliasStatus::APPROVED->value, 'reviewed_by' => $actor->id, 'reviewed_at' => now()])->save();
            $this->audit->log($actor, AuditAction::FOOD_ALIAS_APPROVED->value, $food, ['alias_id' => $locked->id, 'locale' => $locked->locale->value, 'from_status' => $from]);

            return $locked;
        });
    }

    /**
     * Approve many pending aliases at once. Ids that are unknown, already approved or belong to a deleted food are
     * ignored. One audit entry with the approved ids.
     *
     * @param  list<int>  $ids
     * @return int number of aliases approved
     */
    public function approveAliases(User $actor, array $ids): int
    {
        return DB::transaction(function () use ($actor, $ids) {
            $pending = FoodAlias::query()->whereIn('id', array_unique($ids))
                ->where('status', AliasStatus::PENDING->value)
                ->whereIn('food_id', Food::query()->select('id'))
                ->lockForUpdate()->pluck('id')->all();

            if ($pending === []) {
                return 0;
            }

            FoodAlias::query()->whereIn('id', $pending)->where('status', AliasStatus::PENDING->value)
                ->update(['status' => AliasStatus::APPROVED->value, 'reviewed_by' => $actor->id, 'reviewed_at' => now()]);
            $this->audit->log($actor, AuditAction::FOOD_ALIASES_BULK_APPROVED->value, new FoodAlias, ['count' => count($pending), 'alias_ids' => $pending]);

            return count($pending);
        });
    }

    /**
     * Remove an alias. A curated-list alias is only marked rejected (a tombstone with the reviewer), so the next import
     * cannot bring it back; an admin-created alias is deleted.
     */
    public function removeAlias(User $actor, Food $food, FoodAlias $alias): void
    {
        DB::transaction(function () use ($actor, $food, $alias) {
            $locked = FoodAlias::query()->where('food_id', $food->id)->lockForUpdate()->findOrFail($alias->id);

            if ($locked->source === AliasSource::CURATED_LIST) {
                if ($locked->status === AliasStatus::REJECTED) {
                    return;
                }
                $locked->forceFill(['status' => AliasStatus::REJECTED->value, 'reviewed_by' => $actor->id, 'reviewed_at' => now()])->save();
                $this->audit->log($actor, AuditAction::FOOD_ALIAS_REJECTED->value, $food, ['alias_id' => $locked->id]);

                return;
            }

            $locked->delete();
            $this->audit->log($actor, AuditAction::FOOD_ALIAS_REMOVED->value, $food, ['alias_id' => $locked->id]);
        });
    }

    // ------------------------------------------------------------------ portions

    /**
     * @param  array<string, mixed>  $data  name_en, name_ar, grams, is_default, source, source_ref, source_note
     */
    public function savePortion(User $actor, Food $food, array $data, ?FoodPortion $portion = null): FoodPortion
    {
        return DB::transaction(function () use ($actor, $food, $data, $portion) {
            Food::query()->lockForUpdate()->findOrFail($food->id);

            $portion ??= new FoodPortion;
            foreach (Arr::only($data, ['name_en', 'name_ar', 'grams', 'is_default', 'source', 'source_ref', 'source_note']) as $key => $value) {
                $portion->setAttribute($key, $value);
            }
            $portion->food_id = $food->id;
            $portion->is_default = (bool) ($portion->is_default ?? false);

            if ($portion->is_default) {
                FoodPortion::query()->where('food_id', $food->id)->where('is_default', true)->whereKeyNot($portion->id ?? 0)->update(['is_default' => false]);
            }

            $portion->save();
            $this->audit->log($actor, AuditAction::FOOD_PORTION_SAVED->value, $food, ['portion_id' => $portion->id, 'is_default' => $portion->is_default]);

            return $portion;
        });
    }

    public function removePortion(User $actor, Food $food, FoodPortion $portion): void
    {
        $portion->delete();
        $this->audit->log($actor, AuditAction::FOOD_PORTION_REMOVED->value, $food, ['portion_id' => $portion->id]);
    }

    // ------------------------------------------------------------------ recipes

    /**
     * Replace a recipe's ingredients and recompute its stored per-100 g snapshot.
     *
     * @param  list<array{food_id: int, grams: float|int|string}>  $rows
     */
    public function setIngredients(User $actor, Food $recipe, array $rows): Food
    {
        return DB::transaction(function () use ($actor, $recipe, $rows) {
            $recipe = Food::query()->lockForUpdate()->findOrFail($recipe->id);
            if ($recipe->kind !== FoodKind::RECIPE) {
                throw ValidationException::withMessages(['ingredients' => __('Only a recipe has ingredients.')]);
            }

            $resolved = $this->resolveIngredients($rows);
            RecipeIngredient::query()->where('recipe_id', $recipe->id)->delete();
            $this->writeIngredientRows($recipe, $rows);
            $this->applyRecipeProfile($recipe, $resolved);
            $recipe->reviewed_by = null;
            $recipe->reviewed_at = null;
            $recipe->save();

            $this->audit->log($actor, AuditAction::FOOD_RECIPE_RECOMPUTED->value, $recipe, ['ingredient_count' => count($rows), 'reason' => 'ingredients_replaced']);

            return $recipe->fresh(['portions', 'aliases', 'ingredients.ingredient']);
        });
    }

    /** Recompute every recipe that uses `$ingredient` (one level; recipes cannot contain recipes). */
    private function recomputeRecipesUsing(User $actor, Food $ingredient): void
    {
        $recipeIds = RecipeIngredient::query()->where('ingredient_id', $ingredient->id)->pluck('recipe_id')->unique();

        foreach (Food::query()->whereIn('id', $recipeIds)->lockForUpdate()->get() as $recipe) {
            $rows = RecipeIngredient::query()->where('recipe_id', $recipe->id)->get(['ingredient_id as food_id', 'grams'])->map(fn ($r) => ['food_id' => $r->food_id, 'grams' => $r->grams])->all();
            $this->applyRecipeProfile($recipe, $this->resolveIngredients($rows, allowInactive: true));
            $recipe->reviewed_by = null;
            $recipe->reviewed_at = null;
            $recipe->save();
            $this->audit->log($actor, AuditAction::FOOD_RECIPE_RECOMPUTED->value, $recipe, ['ingredient_id' => $ingredient->id, 'reason' => 'ingredient_changed']);
        }
    }

    /**
     * @param  list<array{food_id: int, grams: float|int|string}>  $rows
     * @return list<array{per100g: array<string, float|null>, grams: float}>
     */
    private function resolveIngredients(array $rows, bool $allowInactive = false): array
    {
        if ($rows === [] || count($rows) > 50) {
            throw ValidationException::withMessages(['ingredients' => __('A recipe needs between 1 and 50 ingredients.')]);
        }

        $ids = array_map(fn ($r) => (int) $r['food_id'], $rows);
        if (count(array_unique($ids)) !== count($ids)) {
            throw ValidationException::withMessages(['ingredients' => __('An ingredient can only appear once.')]);
        }

        $foods = Food::query()->whereIn('id', $ids)->get()->keyBy('id');
        $out = [];
        foreach ($rows as $row) {
            $food = $foods->get((int) $row['food_id']);
            if ($food === null || $food->kind === FoodKind::RECIPE || (! $allowInactive && ! $food->is_active)) {
                throw ValidationException::withMessages(['ingredients' => __('Each ingredient must be an existing, active, non-recipe food.')]);
            }
            $out[] = ['per100g' => $food->per100g(), 'grams' => (float) $row['grams']];
        }

        return $out;
    }

    /** @param  list<array{food_id: int, grams: float|int|string}>  $rows */
    private function writeIngredientRows(Food $recipe, array $rows): void
    {
        foreach (array_values($rows) as $i => $row) {
            $ingredient = new RecipeIngredient;
            $ingredient->forceFill(['recipe_id' => $recipe->id, 'ingredient_id' => (int) $row['food_id'], 'grams' => $row['grams'], 'sort_order' => $i])->save();
        }
    }

    /** @param  list<array{per100g: array<string, float|null>, grams: float}>  $ingredients */
    private function applyRecipeProfile(Food $recipe, array $ingredients): void
    {
        $profile = $this->engine->recipePer100g($ingredients);
        $recipe->forceFill([
            'kcal' => $profile['kcal'], 'protein_g' => $profile['protein_g'], 'carbs_g' => $profile['carbs_g'], 'fat_g' => $profile['fat_g'],
            'fiber_g' => $profile['fiber_g'], 'sodium_mg' => $profile['sodium_mg'],
            'data_quality' => FoodDataQuality::CALCULATED, 'source' => FoodRecordSource::RECIPE,
            'source_ref' => null,
        ]);
    }

    private function applyNames(Food $food): void
    {
        $food->name_en_normalized = FoodTextNormalizer::normalize($food->name_en);
        $food->name_ar_normalized = $food->name_ar === null || $food->name_ar === '' ? null : FoodTextNormalizer::normalize($food->name_ar);
        if ($food->name_ar === '') {
            $food->name_ar = null;
        }
    }
}
