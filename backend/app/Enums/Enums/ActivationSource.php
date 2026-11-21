<?php

namespace App\Enums\Enums;

/** How a user was activated (users.activation_source). Permanent "first unlock" marker. */
enum ActivationSource: string
{
    case GRANDFATHERED = 'grandfathered';
    case CODE = 'code';
    case ADMIN_GRANT = 'admin_grant';
    case PAYMENT = 'payment';
}
