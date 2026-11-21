<?php

namespace App\Policies;

use App\Models\CoachPlanPrice;
use App\Models\User;

class CoachPlanPricePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function deactivate(User $user, CoachPlanPrice $price): bool
    {
        return $user->isSuperAdmin();
    }
}
