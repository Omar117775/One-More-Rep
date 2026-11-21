<?php

namespace App\Services\Nutrition\Food;

use InvalidArgumentException;

/**
 * The deterministic Nutrition Engine. Pure: no database, no clock, no AI. It is the ONLY place that turns
 * per-100 g food data into amounts, and it never fills a missing value: a null nutrient stays null.
 *
 * A "profile" is an array keyed by NUTRIENTS; kcal, protein_g, carbs_g and fat_g are numbers for real foods,
 * fiber_g and sodium_mg may be null (unknown). Rounding: kcal and sodium_mg to integers, every gram nutrient to
 * 1 decimal (half away from zero).
 */
final class NutritionEngine
{
    public const NUTRIENTS = ['kcal', 'protein_g', 'carbs_g', 'fat_g', 'fiber_g', 'sodium_mg'];

    /** Targets the daily summary can compare against (the plans feature carries exactly these four). */
    public const TARGETED = ['kcal', 'protein_g', 'carbs_g', 'fat_g'];

    private const INTEGER_NUTRIENTS = ['kcal', 'sodium_mg'];

    /**
     * Nutrients of `$grams` of a food.
     *
     * @param  array<string, float|int|string|null>  $per100g
     * @return array<string, int|float|null>
     */
    public function forGrams(array $per100g, float|int|string $grams): array
    {
        $grams = $this->positive($grams, 'grams');
        $out = [];
        foreach (self::NUTRIENTS as $nutrient) {
            $value = $per100g[$nutrient] ?? null;
            $out[$nutrient] = $value === null ? null : $this->round($nutrient, (float) $value * $grams / 100);
        }

        return $out;
    }

    /**
     * Nutrients of `$count` portions of `$portionGrams` grams each.
     *
     * @param  array<string, float|int|string|null>  $per100g
     * @return array<string, int|float|null>
     */
    public function forPortion(array $per100g, float|int|string $portionGrams, float|int|string $count): array
    {
        return $this->forGrams($per100g, $this->gramsForPortion($portionGrams, $count));
    }

    public function gramsForPortion(float|int|string $portionGrams, float|int|string $count): float
    {
        return round($this->positive($portionGrams, 'portion grams') * $this->positive($count, 'count'), 2);
    }

    /**
     * Per-100 g profile of a recipe from its ingredients (raw weights; no cooking yield is assumed). A nutrient
     * that is unknown for ANY ingredient is unknown (null) for the recipe, never a partial sum.
     *
     * @param  list<array{per100g: array<string, float|int|string|null>, grams: float|int|string}>  $ingredients
     * @return array<string, float|null> per 100 g, 2 decimals (a stored snapshot; display rounding is applied by forGrams)
     */
    public function recipePer100g(array $ingredients): array
    {
        if ($ingredients === []) {
            throw new InvalidArgumentException('A recipe needs at least one ingredient.');
        }

        $totalGrams = 0.0;
        $sums = array_fill_keys(self::NUTRIENTS, 0.0);
        $unknown = [];
        foreach ($ingredients as $ingredient) {
            $grams = $this->positive($ingredient['grams'], 'ingredient grams');
            $totalGrams += $grams;
            foreach (self::NUTRIENTS as $nutrient) {
                $value = $ingredient['per100g'][$nutrient] ?? null;
                if ($value === null) {
                    $unknown[$nutrient] = true;

                    continue;
                }
                $sums[$nutrient] += (float) $value * $grams / 100;
            }
        }

        $out = [];
        foreach (self::NUTRIENTS as $nutrient) {
            $out[$nutrient] = isset($unknown[$nutrient]) ? null : round($sums[$nutrient] / $totalGrams * 100, 2);
        }

        return $out;
    }

    /**
     * Sum of already-computed nutrient sets (e.g. a day's log entries). `unknown` lists nutrients for which at
     * least one entry had no value: that total is then a lower bound, and it is null when no entry knows it.
     * With no entries every total is 0 and nothing is unknown.
     *
     * @param  iterable<array<string, int|float|string|null>>  $nutrientSets
     * @return array<string, mixed> the six nutrient totals plus `unknown` (list of nutrient names)
     */
    public function sum(iterable $nutrientSets): array
    {
        $sums = array_fill_keys(self::NUTRIENTS, 0.0);
        $known = array_fill_keys(self::NUTRIENTS, 0);
        $missing = array_fill_keys(self::NUTRIENTS, 0);
        $entries = 0;

        foreach ($nutrientSets as $set) {
            $entries++;
            foreach (self::NUTRIENTS as $nutrient) {
                $value = $set[$nutrient] ?? null;
                if ($value === null) {
                    $missing[$nutrient]++;

                    continue;
                }
                $known[$nutrient]++;
                $sums[$nutrient] += (float) $value;
            }
        }

        $out = [];
        $unknown = [];
        foreach (self::NUTRIENTS as $nutrient) {
            $out[$nutrient] = ($entries > 0 && $known[$nutrient] === 0) ? null : $this->round($nutrient, $sums[$nutrient]);
            if ($missing[$nutrient] > 0) {
                $unknown[] = $nutrient;
            }
        }
        $out['unknown'] = $unknown;

        return $out;
    }

    /**
     * Target minus consumed for each target that is set. Negative means over target. A null target gives null
     * (never a default); a null consumed total (nothing known) gives null as well.
     *
     * @param  array<string, int|float|null>  $totals
     * @param  array<string, int|float|string|null>  $targets
     * @return array<string, int|float|null>
     */
    public function remaining(array $totals, array $targets): array
    {
        $out = [];
        foreach (self::TARGETED as $nutrient) {
            $target = $targets[$nutrient] ?? null;
            $consumed = $totals[$nutrient] ?? null;
            $out[$nutrient] = ($target === null || $consumed === null)
                ? null
                : $this->round($nutrient, (float) $target - (float) $consumed);
        }

        return $out;
    }

    public function round(string $nutrient, float|int $value): int|float
    {
        // Round to 6 places first so binary noise (e.g. 2.675000000001) cannot flip a rounding decision.
        $value = round((float) $value, 6);

        return in_array($nutrient, self::INTEGER_NUTRIENTS, true)
            ? (int) round($value, 0)
            : round($value, 1);
    }

    private function positive(float|int|string $value, string $what): float
    {
        if (! is_numeric($value) || (float) $value <= 0) {
            throw new InvalidArgumentException("{$what} must be greater than zero.");
        }

        return (float) $value;
    }
}
