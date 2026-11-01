<?php

namespace App\Enums\Enums;

enum SubscriptionSource: string
{
    case PAYMENT_APPROVAL = 'payment_approval';
    case ACTIVATION_CODE = 'activation_code';
    case ADMIN_GRANT = 'admin_grant';
}
