<?php

namespace App\Services\Nutrition\Food;

/**
 * Documented healthy / less-healthy tag (docs/database/FOOD_LIBRARY_SOURCES.md), computed at read time from stored
 * per-100 g values; nothing is stored and nothing is estimated.
 *
 * Rule: UK Department of Health / Food Standards Agency front-of-pack "traffic light" thresholds (2016 guidance, Open
 * Government Licence). Each of fat, saturates, sugars and salt is LOW, MEDIUM or HIGH per 100 g (per 100 ml for
 * drinks). Salt = sodium x 2.5. The rating is:
 *   - less_healthy: at least one known nutrient is HIGH;
 *   - healthy: all four are known and LOW, or at most one is MEDIUM and the rest LOW;
 *   - moderate: otherwise, when all four are known;
 *   - unknown: a nutrient is missing and none of the known ones is HIGH (missing is never treated as zero).
 * It is guidance about the nutrient profile only, never medical advice; the apps label it as such.
 */
final class FoodHealthRating
{
    public const RULE = 'uk_fop_traffic_light_2016';

    /** [low upper bound (inclusive), high lower bound (exclusive)] per 100 g. */
    private const FOOD = ['fat_g' => [3.0, 17.5], 'sat_fat_g' => [1.5, 5.0], 'sugars_g' => [5.0, 22.5], 'salt_g' => [0.3, 1.5]];

    /** Per 100 ml for drinks. */
    private const DRINK = ['fat_g' => [1.5, 8.75], 'sat_fat_g' => [0.75, 2.5], 'sugars_g' => [2.5, 11.25], 'salt_g' => [0.3, 0.75]];

    /**
     * @param  array{fat_g: float|int|string|null, sat_fat_g: float|int|string|null, sugars_g: float|int|string|null, sodium_mg: float|int|string|null}  $per100
     * @return array{rating: string, rule: string, levels: array<string, string|null>}
     */
    public static function rate(array $per100, bool $isDrink = false): array
    {
        $values = [
            'fat_g' => $per100['fat_g'] ?? null,
            'sat_fat_g' => $per100['sat_fat_g'] ?? null,
            'sugars_g' => $per100['sugars_g'] ?? null,
            'salt_g' => isset($per100['sodium_mg']) ? (float) $per100['sodium_mg'] * 2.5 / 1000 : null,
        ];
        $levels = [];
        foreach ($isDrink ? self::DRINK : self::FOOD as $key => [$low, $high]) {
            $value = $values[$key];
            $levels[$key] = $value === null ? null : ((float) $value <= $low ? 'low' : ((float) $value > $high ? 'high' : 'medium'));
        }

        $known = array_filter($levels, fn ($level) => $level !== null);
        $counts = array_count_values($known);
        $rating = match (true) {
            ($counts['high'] ?? 0) > 0 => 'less_healthy',
            count($known) < 4 => 'unknown',
            ($counts['medium'] ?? 0) <= 1 => 'healthy',
            default => 'moderate',
        };

        return ['rating' => $rating, 'rule' => self::RULE, 'levels' => $levels];
    }

    /** Drinks are judged per 100 ml: the USDA "Beverages" categories and dataset rows whose category names drinks. */
    public static function isDrinkCategory(?string $category): bool
    {
        $category = mb_strtolower(trim((string) $category));

        return $category !== '' && (str_contains($category, 'beverage') || str_contains($category, 'drink') || str_contains($category, 'juice'));
    }
}
