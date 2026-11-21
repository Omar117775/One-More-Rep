<?php

namespace App\Enums\Enums;

/** Provenance of a food row. */
enum FoodRecordSource: string
{
    case USDA_FDC = 'usda_fdc';
    case ADMIN = 'admin';
    case RECIPE = 'recipe';
    case OWNER_DATASET = 'owner_dataset';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $case) => $case->value, self::cases());
    }
}
