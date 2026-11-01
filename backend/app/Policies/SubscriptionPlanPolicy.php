<?php

namespace App\Policies;

use App\Models\SubscriptionPlan;
use App\Models\User;

/**
 * Only super admins manage plans. Coaches and trainees read the active plans of their own account
 * type through the self endpoints, which do not use this policy.
 */
class SubscriptionPlanPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function view(User $user, SubscriptionPlan $plan): bool
    {
        return $user->isSuperAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function update(User $user, SubscriptionPlan $plan): bool
    {
        return $user->isSuperAdmin();
    }
}
