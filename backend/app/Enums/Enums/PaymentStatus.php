<?php

namespace App\Enums\Enums;

enum PaymentStatus: string
{
    case SUBMITTED = 'submitted';
    case APPROVED = 'approved';
    case REJECTED = 'rejected';
    // Gateway checkout lifecycle (historical gateway rows). The three above stay for manual-payment history.
    case PENDING = 'pending';
    case PAID = 'paid';
    case FAILED = 'failed';
    case EXPIRED = 'expired';
    case CANCELED = 'canceled';
    case FULLY_DISCOUNTED = 'fully_discounted';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $case) => $case->value, self::cases());
    }
}
