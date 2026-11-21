<?php

namespace App\Policies;

use App\Enums\Enums\WorkoutAssignmentStatus;
use App\Models\Exercise;
use App\Models\User;
use App\Services\Subscriptions\SubscriptionService;
use Illuminate\Auth\Access\Response;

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
            // A trainee's own custom exercise (retired ones stay readable so history keeps its names).
            if ($exercise->created_by === $user->id) {
                return true;
            }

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

    /** Super admins manage the library, never a trainee's private custom exercises (answered as 404). */
    public function update(User $user, Exercise $exercise): bool|Response
    {
        return $this->adminManage($user, $exercise);
    }

    public function delete(User $user, Exercise $exercise): bool|Response
    {
        return $this->adminManage($user, $exercise);
    }

    private function adminManage(User $user, Exercise $exercise): bool|Response
    {
        if (! $user->isSuperAdmin()) {
            return false;
        }

        return Exercise::query()->whereKey($exercise->id)->traineePrivate()->exists()
            ? Response::denyAsNotFound()
            : true;
    }
}
