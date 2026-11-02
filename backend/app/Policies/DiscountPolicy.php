<?php

namespace App\Policies;

use App\Models\Discount;
use App\Models\User;

/** Discounts are managed by super admins; trainees read their own through a scoped endpoint. */
class DiscountPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function revoke(User $user, Discount $discount): bool
    {
        return $user->isSuperAdmin();
    }
}
