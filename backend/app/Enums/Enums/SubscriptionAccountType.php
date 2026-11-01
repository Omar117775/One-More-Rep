<?php

namespace App\Enums\Enums;

enum SubscriptionAccountType: string
{
    case COACH = 'coach';
    case TRAINEE = 'trainee';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $case) => $case->value, self::cases());
    }
}
