<?php

namespace App\Policies;

use App\Enums\Enums\WorkoutAssignmentStatus;
use App\Models\Exercise;
use App\Models\User;
use App\Services\Subscriptions\SubscriptionService;

class ExercisePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isCoach() || $user->isTrainee();
    }

    public function view(User $user, Exercise $exercise): bool
    {
        if ($exercise->is_public) {
            return $user->isCoach() || $user->isTrainee();
        }

        if ($user->isCoach() && $exercise->created_by === $user->id) {
            return true;
        }

        if ($user->isTrainee()) {
            return $exercise->dayExercises()
                ->whereHas('day.program', function ($query) use ($user) {
                    $query->where('owner_type', 'coach')->whereHas('assignments', function ($assignmentQuery) use ($user) {
                        $assignmentQuery->where('trainee_id', $user->id)
                            ->where('status', WorkoutAssignmentStatus::ACTIVE);
                        app(SubscriptionService::class)->applyTraineeVisibility($assignmentQuery, $user);
                    })->whereHas('coach.activeCoachingRelationships', function ($relationshipQuery) use ($user) {
                        $relationshipQuery->where('trainee_id', $user->id);
                    });
                })
                ->exists();
        }

        return false;
    }

    public function manage(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function update(User $user, Exercise $exercise): bool
    {
        return $user->isSuperAdmin();
    }

    public function delete(User $user, Exercise $exercise): bool
    {
        return $user->isSuperAdmin();
    }
}
