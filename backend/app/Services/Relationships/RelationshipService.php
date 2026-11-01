<?php

namespace App\Services\Relationships;

use App\Enums\Enums\AuditAction;
use App\Enums\Enums\RelationshipStatus;
use App\Enums\Enums\RelationshipType;
use App\Models\CoachTraineeRelationship;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Training\WorkoutProgramService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Coach-trainee links are managed exclusively by super admins.
 * A trainee has at most one active coach; new links are always primary.
 */
class RelationshipService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly WorkoutProgramService $programs,
    ) {}

    public function assign(User $admin, int $coachId, int $traineeId): CoachTraineeRelationship
    {
        Gate::forUser($admin)->authorize('create', CoachTraineeRelationship::class);

        if ($coachId === $traineeId) {
            throw ValidationException::withMessages([
                'coach_id' => 'A user cannot be assigned as their own coach.',
            ]);
        }

        try {
            return DB::transaction(function () use ($admin, $coachId, $traineeId) {
                $trainee = $this->lockTrainee($traineeId);

                if (! $trainee->is_active || ! $trainee->isTrainee()) {
                    throw ValidationException::withMessages([
                        'trainee_id' => 'The selected trainee is not available.',
                    ]);
                }

                // Lock order: trainee -> coach -> relationships.
                $coach = User::query()->lockForUpdate()->find($coachId);

                if (! $coach || ! $coach->isCoach() || ! $coach->is_active || $coach->email_verified_at === null) {
                    throw ValidationException::withMessages([
                        'coach_id' => 'The selected coach is not available.',
                    ]);
                }

                if ($this->activeExists($traineeId)) {
                    throw ValidationException::withMessages([
                        'trainee_id' => 'The trainee already has an active coach.',
                    ]);
                }

                $this->cancelLegacyPending($admin, $traineeId);

                $relationship = CoachTraineeRelationship::create([
                    'coach_id' => $coach->id,
                    'trainee_id' => $trainee->id,
                    'relationship_type' => RelationshipType::PRIMARY,
                    'status' => RelationshipStatus::ACTIVE,
                    'started_at' => now(),
                ]);

                $this->auditLogger->log($admin, AuditAction::COACH_RELATIONSHIP_ASSIGNED->value, $relationship, [
                    'coach_id' => $coach->id,
                    'trainee_id' => $trainee->id,
                    'relationship_type' => RelationshipType::PRIMARY->value,
                    'status' => RelationshipStatus::ACTIVE->value,
                ]);

                return $relationship->fresh();
            }, 3);
        } catch (QueryException $exception) {
            $this->rethrowUniqueViolation($exception);

            throw $exception;
        }
    }

    /**
     * Close a legacy pending request (admin only).
     */
    public function reject(User $admin, CoachTraineeRelationship $relationship): CoachTraineeRelationship
    {
        Gate::forUser($admin)->authorize('reject', $relationship);

        return DB::transaction(function () use ($admin, $relationship) {
            $this->lockTrainee($relationship->trainee_id);
            $locked = $this->lockRelationship($relationship);

            if (! $locked->isPending()) {
                throw ValidationException::withMessages([
                    'status' => 'Only pending requests can be rejected.',
                ]);
            }

            $locked->update([
                'status' => RelationshipStatus::REJECTED,
                'responded_at' => now(),
                'ended_at' => now(),
            ]);

            $this->auditLogger->log($admin, AuditAction::COACH_RELATIONSHIP_REJECTED->value, $locked, [
                'coach_id' => $locked->coach_id,
                'trainee_id' => $locked->trainee_id,
                'relationship_type' => $locked->relationship_type?->value,
                'status' => RelationshipStatus::REJECTED->value,
            ]);

            return $locked->fresh();
        }, 3);
    }

    public function end(User $admin, CoachTraineeRelationship $relationship): CoachTraineeRelationship
    {
        Gate::forUser($admin)->authorize('end', $relationship);

        return DB::transaction(function () use ($admin, $relationship) {
            $this->lockTrainee($relationship->trainee_id);
            $locked = $this->lockRelationship($relationship);

            if (! $locked->isActive()) {
                throw ValidationException::withMessages([
                    'status' => 'Only active assignments can be ended.',
                ]);
            }

            $locked->update([
                'status' => RelationshipStatus::ENDED,
                'ended_at' => now(),
            ]);

            $this->programs->endActiveForRelationship($admin, $locked->coach_id, $locked->trainee_id);

            $this->auditLogger->log($admin, AuditAction::COACH_RELATIONSHIP_ENDED->value, $locked, [
                'coach_id' => $locked->coach_id,
                'trainee_id' => $locked->trainee_id,
                'relationship_type' => $locked->relationship_type?->value,
                'status' => RelationshipStatus::ENDED->value,
            ]);

            return $locked->fresh();
        }, 3);
    }

    private function lockTrainee(int $traineeId): User
    {
        // Lock ordering is trainee -> relationship so lifecycle races serialize.
        return User::query()
            ->whereKey($traineeId)
            ->lockForUpdate()
            ->first() ?? throw ValidationException::withMessages([
                'trainee_id' => 'The selected trainee is not available.',
            ]);
    }

    private function lockRelationship(CoachTraineeRelationship $relationship): CoachTraineeRelationship
    {
        return CoachTraineeRelationship::query()
            ->whereKey($relationship->getKey())
            ->lockForUpdate()
            ->firstOrFail();
    }

    /**
     * Any active relationship (of either type) counts as "has a coach".
     */
    private function activeExists(int $traineeId): bool
    {
        return CoachTraineeRelationship::query()
            ->where('trainee_id', $traineeId)
            ->where('status', RelationshipStatus::ACTIVE)
            ->whereNull('ended_at')
            ->exists();
    }

    private function cancelLegacyPending(User $admin, int $traineeId): void
    {
        $pending = CoachTraineeRelationship::query()
            ->where('trainee_id', $traineeId)
            ->where('status', RelationshipStatus::PENDING)
            ->lockForUpdate()
            ->get();

        foreach ($pending as $row) {
            $row->update([
                'status' => RelationshipStatus::CANCELLED,
                'responded_at' => null,
                'ended_at' => now(),
            ]);

            $this->auditLogger->log($admin, AuditAction::COACH_RELATIONSHIP_CANCELLED->value, $row, [
                'coach_id' => $row->coach_id,
                'trainee_id' => $row->trainee_id,
                'relationship_type' => $row->relationship_type?->value,
                'status' => RelationshipStatus::CANCELLED->value,
                'reason' => 'superseded_by_admin_assignment',
            ]);
        }
    }

    private function rethrowUniqueViolation(QueryException $exception): void
    {
        $message = strtolower($exception->getMessage());

        if (str_contains($message, 'unique') || str_contains($message, 'duplicate key')) {
            throw ValidationException::withMessages([
                'trainee_id' => 'A conflicting assignment already exists.',
            ]);
        }
    }
}
