<?php

namespace App\Policies;

use App\Models\ExerciseRequest;
use App\Models\User;

class ExerciseRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isCoach() || $user->isSuperAdmin();
    }

    public function view(User $user, ExerciseRequest $request): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        return $user->isCoach() && $request->requested_by === $user->id;
    }

    public function create(User $user): bool
    {
        return $user->isCoach();
    }

    public function approve(User $user, ExerciseRequest $request): bool
    {
        return $user->isSuperAdmin();
    }

    public function reject(User $user, ExerciseRequest $request): bool
    {
        return $user->isSuperAdmin();
    }
}
