<?php

namespace App\Enums\Enums;

/** Locale of a food alias. */
enum AliasLocale: string
{
    case EN = 'en';
    case AR = 'ar';
    case AR_EG = 'ar-EG';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $case) => $case->value, self::cases());
    }
}
