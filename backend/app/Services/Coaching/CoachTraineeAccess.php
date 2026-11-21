<?php

namespace App\Services\Coaching;

use App\Enums\Enums\CoachService;
use App\Models\CoachTraineeRelationship;
use App\Models\ScheduleEntry;
use App\Models\User;
use App\Models\WorkoutAssignment;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Gate;

/**
 * Tenant-isolation lookups for the coach web dashboard. Anything the coach may not manage is a
 * not-found (404), never a 403, so ids of other tenants are not distinguishable from missing ones.
 * Mirrors the API rules: per-service `coach-*-access` gates plus coach-owned (ownedByCoach) assignments/entries.
 */
class CoachTraineeAccess
{
    /**
     * An active trainee with an active relationship to this coach AND a live entitlement: the given
     * service, or either service when `$service` is null (D-3, profile and measurements). A related
     * trainee without the entitlement is indistinguishable from an unrelated one (404).
     */
    public function resolveTrainee(User $coach, int $traineeId, ?CoachService $service = null): User
    {
        $ability = $service === null ? 'coach-any-service-access' : 'coach-'.$service->value.'-access';

        $relationship = CoachTraineeRelationship::forCoach($coach)
            ->active()
            ->where('trainee_id', $traineeId)
            ->whereHas('trainee', fn ($q) => $q->where('is_active', true))
            ->with('trainee')
            ->first();

        if (! $relationship || ! Gate::forUser($coach)->allows($ability, $relationship->trainee)) {
            throw (new ModelNotFoundException)->setModel(User::class, [$traineeId]);
        }

        return $relationship->trainee;
    }

    /** A coach-owned assignment of this trainee. */
    public function ownedAssignment(User $coach, User $trainee, int $assignmentId): WorkoutAssignment
    {
        return WorkoutAssignment::query()
            ->where('trainee_id', $trainee->id)
            ->whereHas('program', fn ($program) => $program->ownedByCoach($coach->id))
            ->findOrFail($assignmentId);
    }

    /** A schedule entry of this trainee on one of this coach's own programs. */
    public function ownedEntry(User $coach, User $trainee, int $entryId): ScheduleEntry
    {
        return ScheduleEntry::query()
            ->where('trainee_id', $trainee->id)
            ->whereHas('assignment.program', fn ($program) => $program->ownedByCoach($coach->id))
            ->findOrFail($entryId);
    }
}
