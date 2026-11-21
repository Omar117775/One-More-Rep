<?php

namespace App\Enums\Enums;

/** Unit of a free-form nutrition item quantity. */
enum FoodUnit: string
{
    case G = 'g';
    case KG = 'kg';
    case ML = 'ml';
    case L = 'l';
    case PIECE = 'piece';
    case CUP = 'cup';
    case TBSP = 'tbsp';
    case TSP = 'tsp';
    case SERVING = 'serving';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $case) => $case->value, self::cases());
    }
}
