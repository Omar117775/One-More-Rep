<?php

namespace App\Enums\Enums;

/** Computed state of a plan-based code (never stored): docs/architecture/PLAN_CODES.md decision 5. */
enum ActivationCodeState: string
{
    case UNUSED = 'unused';
    case REDEEMED = 'redeemed';
    case EXPIRED = 'expired';
    case REVOKED = 'revoked';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $case) => $case->value, self::cases());
    }
}
