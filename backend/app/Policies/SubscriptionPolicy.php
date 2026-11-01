<?php

namespace App\Policies;

use App\Models\Subscription;
use App\Models\User;

/**
 * Subscriptions are granted and canceled by super admins only. A user may view their own.
 */
class SubscriptionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function view(User $user, Subscription $subscription): bool
    {
        return $user->isSuperAdmin() || $subscription->user_id === $user->id;
    }

    public function grant(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function cancel(User $user, Subscription $subscription): bool
    {
        return $user->isSuperAdmin();
    }
}
