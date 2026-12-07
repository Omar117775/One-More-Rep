<?php

namespace App\Services\Nutrition;

use App\Enums\Enums\FoodUnit;
use App\Models\Food;
use App\Models\FoodPortion;
use App\Services\Nutrition\Food\NutritionEngine;
use Illuminate\Validation\ValidationException;

/**
 * Turns the items of a nutrition plan tree into the rows to store. A free-text item (no food_id) keeps the values the
 * author typed. An item with a food_id is a food of the food database: grams come from the portion (portion grams x
 * count) or from the given grams, every macro comes from the food's per-100 g values through the NutritionEngine, and
 * the name is a snapshot of the food in the current locale. Client-sent kcal / protein / carbs / fat / unit are ignored.
 *
 * The food must be active and not deleted (the catalog visibility every non-admin sees) and the portion must belong
 * to that food. `lenient` (Spartan AI adoption only) never fails: an item whose food is no longer usable falls back
 * to the free-text values the plan was stored with.
 */
class NutritionItemFoodResolver
{
    public const MAX_GRAMS = 20000;

    public function __construct(private readonly NutritionEngine $engine) {}

    /**
     * @param  list<array<string, mixed>>  $days  validated plan days (keys are kept: they form the error paths)
     * @return list<array<string, mixed>> the same tree where every item is a complete row payload:
     *                                    food_name, quantity, unit, grams, kcal, protein_g, carbs_g, fat_g, food_id, food_portion_id
     *
     * @throws ValidationException
     */
    public function resolveTree(array $days, bool $lenient = false): array
    {
        $foods = $this->loadFoods($days);

        foreach ($days as $d => $day) {
            foreach ($day['meals'] as $m => $meal) {
                foreach ($meal['items'] as $i => $item) {
                    $days[$d]['meals'][$m]['items'][$i] = $this->resolveItem($item, $foods, "days.{$d}.meals.{$m}.items.{$i}", $lenient);
                }
            }
        }

        return $days;
    }

    /** @return array<int, Food> active, non-deleted foods with their portions, by id */
    private function loadFoods(array $days): array
    {
        $ids = [];
        foreach ($days as $day) {
            foreach ($day['meals'] as $meal) {
                foreach ($meal['items'] as $item) {
                    if (! empty($item['food_id'])) {
                        $ids[(int) $item['food_id']] = true;
                    }
                }
            }
        }

        if ($ids === []) {
            return [];
        }

        return Food::query()->where('is_active', true)->whereIn('id', array_keys($ids))->with('portions')->get()->keyBy('id')->all();
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  array<int, Food>  $foods
     * @return array<string, mixed>
     */
    private function resolveItem(array $item, array $foods, string $path, bool $lenient): array
    {
        if (empty($item['food_id'])) {
            return $this->freeText($item);
        }

        try {
            return $this->fromFood($item, $foods[(int) $item['food_id']] ?? null, $path, $lenient);
        } catch (ValidationException $e) {
            if ($lenient) {
                return $this->freeText($item);
            }

            throw $e;
        }
    }

    /** @param  array<string, mixed>  $item */
    private function freeText(array $item): array
    {
        return [
            'food_name' => $item['food_name'],
            'quantity' => $item['quantity'],
            'unit' => $item['unit'],
            'grams' => null,
            'kcal' => $item['kcal'],
            'protein_g' => $item['protein_g'] ?? 0,
            'carbs_g' => $item['carbs_g'] ?? 0,
            'fat_g' => $item['fat_g'] ?? 0,
            'food_id' => null,
            'food_portion_id' => null,
            'sort_order' => $item['sort_order'] ?? 0,
        ];
    }

    /** @param  array<string, mixed>  $item */
    private function fromFood(array $item, ?Food $food, string $path, bool $lenient): array
    {
        if ($food === null) {
            throw ValidationException::withMessages(["{$path}.food_id" => __('The selected food is not available.')]);
        }

        $portion = null;
        if (! empty($item['food_portion_id'])) {
            /** @var FoodPortion|null $portion */
            $portion = $food->portions->firstWhere('id', (int) $item['food_portion_id']);
            if ($portion === null) {
                throw ValidationException::withMessages(["{$path}.food_portion_id" => __('The selected portion does not belong to this food.')]);
            }
        }

        if ($portion !== null) {
            $quantity = (float) ($item['quantity'] ?? 0);
            if ($quantity <= 0) {
                throw ValidationException::withMessages(["{$path}.quantity" => __('Enter how many portions.')]);
            }
            $grams = $this->engine->gramsForPortion($portion->grams, $quantity);
            $field = 'quantity';
            $unit = FoodUnit::SERVING->value;
        } else {
            $grams = round((float) ($item['grams'] ?? 0), 2);
            $field = 'grams';
            $quantity = $grams;
            $unit = FoodUnit::G->value;

            // The AI plan keeps the amount the model asked for ("2 piece", "1 cup"); the grams it resolved to are what count.
            if ($lenient && isset($item['quantity'], $item['unit'])) {
                $quantity = (float) $item['quantity'];
                $unit = (string) $item['unit'];
            }
        }

        if ($grams <= 0 || $grams > self::MAX_GRAMS) {
            throw ValidationException::withMessages(["{$path}.{$field}" => __('The amount must be between 0 and :max g.', ['max' => self::MAX_GRAMS])]);
        }

        $nutrients = $this->engine->forGrams($food->per100g(), $grams);
        foreach (NutritionEngine::TARGETED as $nutrient) {
            if ($nutrients[$nutrient] === null) {
                throw ValidationException::withMessages(["{$path}.food_id" => __('This food has incomplete nutrition data and cannot be added.')]);
            }
        }

        return [
            'food_name' => mb_substr($food->localizedName(), 0, 150),
            'quantity' => $quantity,
            'unit' => $unit,
            'grams' => $grams,
            'kcal' => $nutrients['kcal'],
            'protein_g' => $nutrients['protein_g'],
            'carbs_g' => $nutrients['carbs_g'],
            'fat_g' => $nutrients['fat_g'],
            'food_id' => $food->id,
            'food_portion_id' => $portion?->id,
            'sort_order' => $item['sort_order'] ?? 0,
        ];
    }
}
