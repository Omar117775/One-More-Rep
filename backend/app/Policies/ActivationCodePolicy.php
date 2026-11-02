<?php

namespace App\Policies;

use App\Models\ActivationCode;
use App\Models\User;

class ActivationCodePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function revoke(User $user, ActivationCode $code): bool
    {
        return $user->isSuperAdmin();
    }

    public function reissue(User $user, ActivationCode $code): bool
    {
        return $user->isSuperAdmin();
    }
}
