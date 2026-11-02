<?php

namespace App\Policies;

use App\Models\Receipt;
use App\Models\User;

class ReceiptPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function view(User $user, Receipt $receipt): bool
    {
        return $user->isSuperAdmin() || $receipt->user_id === $user->id;
    }

    public function void(User $user, Receipt $receipt): bool
    {
        return $user->isSuperAdmin();
    }
}
