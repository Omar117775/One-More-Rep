<?php

namespace App\Policies;

use App\Models\Payment;
use App\Models\User;
use App\Services\Subscriptions\SubscriptionAccountTypeResolver;

/**
 * Payments belong to their submitter; only super admins review them. Evidence follows the same rule:
 * the owner and super admins only.
 */
class PaymentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function view(User $user, Payment $payment): bool
    {
        return $user->isSuperAdmin() || $payment->user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return app(SubscriptionAccountTypeResolver::class)->accountTypeFor($user) !== null;
    }

    public function viewEvidence(User $user, Payment $payment): bool
    {
        return $this->view($user, $payment);
    }

    /** Refunds and voids move money back: super admin only. */
    public function refund(User $user, Payment $payment): bool
    {
        return $user->isSuperAdmin();
    }

    public function review(User $user, Payment $payment): bool
    {
        return $user->isSuperAdmin();
    }
}
