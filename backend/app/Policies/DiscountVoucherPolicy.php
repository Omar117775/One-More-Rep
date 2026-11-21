<?php

namespace App\Policies;

use App\Models\DiscountVoucher;
use App\Models\User;

/** Only super admins manage vouchers. Trainees redeem through checkout; coaches cannot use them at all. */
class DiscountVoucherPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function view(User $user, DiscountVoucher $voucher): bool
    {
        return $user->isSuperAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function update(User $user, DiscountVoucher $voucher): bool
    {
        return $user->isSuperAdmin();
    }

    public function toggle(User $user, DiscountVoucher $voucher): bool
    {
        return $user->isSuperAdmin();
    }
}
