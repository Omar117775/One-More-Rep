<?php

namespace App\Enums\Enums;

/** How trustworthy the nutrient values are: measured (lab or label), calculated (engine from ingredients), estimate (reviewed approximation). */
enum FoodDataQuality: string
{
    case MEASURED = 'measured';
    case CALCULATED = 'calculated';
    case ESTIMATE = 'estimate';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $case) => $case->value, self::cases());
    }
}
