<?php

namespace App\Policies;

use App\Enums\Enums\RelationshipStatus;
use App\Enums\Enums\WorkoutAssignmentStatus;
use App\Models\User;
use App\Models\WorkoutProgram;
use App\Services\Subscriptions\SubscriptionService;

class WorkoutProgramPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isCoach();
    }

    public function view(User $user, WorkoutProgram $program): bool
    {
        if ($program->owner_type === WorkoutProgram::OWNER_TRAINEE) {
            // Private: only the owning trainee. Coaches and admins never see it.
            return $user->isTrainee() && $program->trainee_owner_id === $user->id;
        }

        if ($user->isCoach() && $program->coach_id === $user->id) {
            return true;
        }

        if ($user->isTrainee()) {
            $relationshipActive = $user->traineeRelationships()
                ->where('coach_id', $program->coach_id)
                ->where('status', RelationshipStatus::ACTIVE)
                ->whereNull('ended_at')
                ->exists();

            if (! $relationshipActive) {
                return false;
            }

            // Post-lapse coach programs stay hidden until renewal (SubscriptionService visibility rule).
            return app(SubscriptionService::class)->applyTraineeVisibility(
                $program->assignments()
                    ->where('trainee_id', $user->id)
                    ->where('status', WorkoutAssignmentStatus::ACTIVE),
                $user,
            )->exists();
        }

        return false;
    }

    public function create(User $user): bool
    {
        return $user->isCoach();
    }

    /** A trainee may author own programs only while they have no active coach. */
    public function createOwn(User $user): bool
    {
        return $user->isTrainee() && ! $user->hasActivePrimaryCoach();
    }

    public function update(User $user, WorkoutProgram $program): bool
    {
        if ($program->owner_type === WorkoutProgram::OWNER_TRAINEE) {
            return $user->isTrainee() && $program->trainee_owner_id === $user->id;
        }

        return $user->isCoach() && $program->coach_id === $user->id;
    }

    public function delete(User $user, WorkoutProgram $program): bool
    {
        return $this->update($user, $program);
    }

    public function assign(User $user, WorkoutProgram $program): bool
    {
        return $program->owner_type === WorkoutProgram::OWNER_COACH && $this->update($user, $program);
    }
}
