<?php

namespace App\Enums\Enums;

enum ReceiptLineKind: string
{
    case PRICE = 'price';
    case DISCOUNT = 'discount';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $case) => $case->value, self::cases());
    }
}
