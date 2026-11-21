<?php

namespace App\Policies;

use App\Models\CoachTraineeRelationship;
use App\Models\User;

class CoachTraineeRelationshipPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function view(User $user, CoachTraineeRelationship $relationship): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        return $user->id === $relationship->coach_id || $user->id === $relationship->trainee_id;
    }

    public function create(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function reject(User $user, CoachTraineeRelationship $relationship): bool
    {
        return $user->isSuperAdmin();
    }

    public function end(User $user, CoachTraineeRelationship $relationship): bool
    {
        // Self-dealing guard: an admin who is also the coach cannot manage their own relationships.
        return $user->isSuperAdmin() && $user->id !== $relationship->coach_id;
    }

    /** Grant, revoke or extend service entitlements: super admin only (audited by the service). */
    public function manageServices(User $user, CoachTraineeRelationship $relationship): bool
    {
        // Self-dealing guard: no granting, revoking or extending services on one's own relationship, as coach or trainee.
        return $user->isSuperAdmin() && $user->id !== $relationship->coach_id && $user->id !== $relationship->trainee_id;
    }

    public function delete(User $user, CoachTraineeRelationship $relationship): bool
    {
        return false;
    }
}
