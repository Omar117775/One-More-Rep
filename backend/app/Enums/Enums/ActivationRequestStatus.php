<?php

namespace App\Enums\Enums;

enum ActivationRequestStatus: string
{
    case PENDING = 'pending';
    case FULFILLED = 'fulfilled';
    case CANCELED = 'canceled';
}
