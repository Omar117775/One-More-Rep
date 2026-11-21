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

    public function create(User $user): bool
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

    /** View/copy the decrypted plaintext of an unused plan code. */
    public function reveal(User $user, ActivationCode $code): bool
    {
        return $user->isSuperAdmin();
    }

    /** CSV export of unused plan codes. */
    public function export(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function bulkRevoke(User $user): bool
    {
        return $user->isSuperAdmin();
    }
}
