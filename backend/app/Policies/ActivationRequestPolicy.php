<?php

namespace App\Policies;

use App\Models\ActivationRequest;
use App\Models\User;

class ActivationRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function cancel(User $user, ActivationRequest $request): bool
    {
        return $user->isSuperAdmin();
    }

    /** Activating an account without a code, and reading a user's activation history. */
    public function activate(User $user): bool
    {
        return $user->isSuperAdmin();
    }
}
