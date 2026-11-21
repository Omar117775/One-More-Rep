<?php

namespace App\Enums\Enums;

/** What a food database row represents. */
enum FoodKind: string
{
    case INGREDIENT = 'ingredient';
    case DISH = 'dish';
    case PACKAGED = 'packaged';
    case RESTAURANT = 'restaurant';
    case RECIPE = 'recipe';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $case) => $case->value, self::cases());
    }
}
