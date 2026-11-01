<?php

namespace App\Enums\Enums;

enum SubscriptionDurationUnit: string
{
    case DAYS = 'days';
    case MONTHS = 'months';
    case YEARS = 'years';

    /** Maximum duration_value per unit (matches the database CHECK). */
    public function maxValue(): int
    {
        return match ($this) {
            self::DAYS => 3650,
            self::MONTHS => 120,
            self::YEARS => 10,
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $case) => $case->value, self::cases());
    }
}
