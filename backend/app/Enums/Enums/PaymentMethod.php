<?php

namespace App\Enums\Enums;

enum PaymentMethod: string
{
    case VODAFONE_CASH = 'vodafone_cash';
    case BANK_TRANSFER = 'bank_transfer';
    case CARD = 'card';
    case WALLET = 'wallet';
    case FULLY_DISCOUNTED = 'fully_discounted';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $case) => $case->value, self::cases());
    }
}
