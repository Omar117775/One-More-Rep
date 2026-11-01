<?php

namespace App\Enums\Enums;

enum SubscriptionStatus: string
{
    case SCHEDULED = 'scheduled';
    case ACTIVE = 'active';
    case EXPIRED = 'expired';
    case CANCELED = 'canceled';
}
