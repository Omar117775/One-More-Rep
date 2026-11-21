<?php

namespace App\Policies;

use App\Models\Food;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/** Every activated role reads the catalog (inactive foods are admin-only); only the super admin writes it. */
class FoodPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin() || $user->isCoach() || $user->isTrainee();
    }

    /** An inactive food does not exist for non-admins (404, not 403). */
    public function view(User $user, Food $food): bool|Response
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        if (! $user->isCoach() && ! $user->isTrainee()) {
            return false;
        }

        return $food->is_active ? true : Response::denyAsNotFound();
    }

    public function manage(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function update(User $user, Food $food): bool
    {
        return $user->isSuperAdmin();
    }

    public function delete(User $user, Food $food): bool
    {
        return $user->isSuperAdmin();
    }

    public function review(User $user, Food $food): bool
    {
        return $user->isSuperAdmin();
    }
}
