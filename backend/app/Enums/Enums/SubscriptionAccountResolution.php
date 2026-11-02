<?php

namespace App\Enums\Enums;

/** Outcome of resolving which subscription account type (if any) a user's roles imply. */
enum SubscriptionAccountResolution: string
{
    case SUPER_ADMIN = 'super_admin';
    case COACH = 'coach';
    case TRAINEE = 'trainee';
    case AMBIGUOUS = 'ambiguous';
    case NONE = 'none';
}
