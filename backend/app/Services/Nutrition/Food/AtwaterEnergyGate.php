<?php

namespace App\Services\Nutrition\Food;

/**
 * Energy consistency gate for per-100 g food values (docs/database/FOOD_LIBRARY_SOURCES.md).
 *
 * Expected energy from the general Atwater factors: 4 kcal/g protein, 4 kcal/g carbohydrate, 9 kcal/g fat. Because
 * USDA and most tables report carbohydrate "by difference" (fibre included), a second estimate counts fibre at
 * 2 kcal/g (EU Regulation 1169/2011, Annex XIV). Stated energy passes when it is within the tolerance of EITHER estimate.
 * Tolerance: the larger of 15 kcal or 15 % of the estimate (absolute floor so very low-energy foods are not rejected
 * for rounding). Alcohol (7 kcal/g) and polyols are not reported per food here, so drinks and sugar-free products can
 * fail legitimately: importers of measured data only FLAG, importers of our own estimates REJECT.
 */
final class AtwaterEnergyGate
{
    public const RELATIVE_TOLERANCE = 0.15;

    public const ABSOLUTE_TOLERANCE_KCAL = 15.0;

    /** @return array{ok: bool, expected_kcal: float, deviation_kcal: float, deviation_pct: float|null} */
    public static function check(float $kcal, float $protein, float $carbs, float $fat, ?float $fiber = null): array
    {
        $general = 4 * $protein + 4 * $carbs + 9 * $fat;
        $estimates = [$general];
        if ($fiber !== null && $fiber > 0 && $fiber <= $carbs) {
            $estimates[] = $general - 2 * $fiber;
        }

        $best = null;
        foreach ($estimates as $expected) {
            $deviation = $kcal - $expected;
            if ($best === null || abs($deviation) < abs($best[1])) {
                $best = [$expected, $deviation];
            }
        }
        [$expected, $deviation] = $best;
        $tolerance = max(self::ABSOLUTE_TOLERANCE_KCAL, self::RELATIVE_TOLERANCE * $expected);

        return [
            'ok' => abs($deviation) <= $tolerance,
            'expected_kcal' => round($expected, 1),
            'deviation_kcal' => round($deviation, 1),
            'deviation_pct' => $expected > 0 ? round(100 * $deviation / $expected, 1) : null,
        ];
    }
}
