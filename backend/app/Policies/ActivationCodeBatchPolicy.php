<?php

namespace App\Policies;

use App\Models\ActivationCodeBatch;
use App\Models\User;

/** Batches of plan codes are managed by super admins only. */
class ActivationCodeBatchPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function view(User $user, ActivationCodeBatch $batch): bool
    {
        return $user->isSuperAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isSuperAdmin();
    }
}
