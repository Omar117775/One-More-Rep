<?php

namespace App\Services\Training;

use App\Enums\Enums\AuditAction;
use App\Enums\Enums\ExerciseMetricType;
use App\Enums\Enums\RelationshipStatus;
use App\Enums\Enums\WorkoutAssignmentStatus;
use App\Models\Exercise;
use App\Models\User;
use App\Models\WorkoutAssignment;
use App\Models\WorkoutProgram;
use App\Models\WorkoutSession;
use App\Models\WorkoutSet;
use App\Models\WorkoutSetRevision;
use App\Services\Achievements\AchievementService;
use App\Services\Audit\AuditLogger;
use App\Services\Subscriptions\WorkoutFeatureGate;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class WorkoutSessionService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly PersonalRecordService $personalRecords,
        private readonly SetMetricValidator $metricValidator,
        private readonly ScheduleService $schedule,
        private readonly AchievementService $achievements,
        private readonly WorkoutFeatureGate $workoutFeature,
    ) {}

    /**
     * Idempotent when `client_session_id` is sent: a repeated request for the same trainee and key returns
     * the existing session (wasRecentlyCreated = false) instead of logging a duplicate. The unique index is
     * the backstop for two concurrent first attempts.
     */
    public function create(User $trainee, array $data): WorkoutSession
    {
        $clientId = isset($data['client_session_id']) ? strtolower((string) $data['client_session_id']) : null;

        if ($clientId !== null && ($existing = $this->findByClientId($trainee, $clientId))) {
            return $existing;
        }

        try {
            return $this->createSession($trainee, $data, $clientId);
        } catch (UniqueConstraintViolationException $e) {
            if ($clientId !== null && ($existing = $this->findByClientId($trainee, $clientId))) {
                return $existing;
            }

            throw $e;
        }
    }

    private function findByClientId(User $trainee, string $clientId): ?WorkoutSession
    {
        $session = WorkoutSession::query()
            ->where('trainee_id', $trainee->id)
            ->where('client_session_id', $clientId)
            ->first();

        return $session ? $this->loadSession($session) : null;
    }

    private function createSession(User $trainee, array $data, ?string $clientId): WorkoutSession
    {
        return DB::transaction(function () use ($trainee, $data, $clientId) {
            // Lock order (Q-H3): trainee row first, then assignment, then children.
            User::query()->whereKey($trainee->id)->lockForUpdate()->first();

            $assignment = WorkoutAssignment::query()
                ->with('program.days.exercises')
                ->lockForUpdate()
                ->find($data['assignment_id']);

            if (! $assignment || $assignment->trainee_id !== $trainee->id) {
                throw ValidationException::withMessages([
                    'assignment_id' => __('The selected assignment is not available.'),
                ]);
            }

            if ($assignment->status !== WorkoutAssignmentStatus::ACTIVE) {
                throw ValidationException::withMessages([
                    'assignment_id' => __('Only active assignments can receive new sessions.'),
                ]);
            }

            if (! $assignment->program?->is_active) {
                throw ValidationException::withMessages([
                    'assignment_id' => __('The assigned program is inactive.'),
                ]);
            }

            // Trainee-owned programs need no coach (and keep working after the trainee gains one);
            // coach-owned programs require the coaching relationship to still be active.
            $program = $assignment->program;
            $this->workoutFeature->assertForProgram($trainee, $program);
            $usable = $program->owner_type === WorkoutProgram::OWNER_TRAINEE
                ? $program->trainee_owner_id === $trainee->id
                : $trainee->traineeRelationships()
                    ->where('coach_id', $program->coach_id)
                    ->where('status', RelationshipStatus::ACTIVE)
                    ->whereNull('ended_at')
                    ->exists();

            if (! $usable) {
                throw ValidationException::withMessages([
                    'assignment_id' => __('The coaching relationship for this assignment is no longer active.'),
                ]);
            }

            $startedAt = CarbonImmutable::parse($data['started_at']);
            $this->assertWithinAssignment($assignment, $startedAt);

            $allowedExerciseIds = $this->allowedExerciseIds($assignment);
            $this->assertSetsUseProgramExercises($data['sets'], $allowedExerciseIds);
            $exercises = $this->metricValidator->validate($data['sets']);

            $session = WorkoutSession::create([
                'workout_assignment_id' => $assignment->id,
                'trainee_id' => $trainee->id,
                'client_session_id' => $clientId,
                'started_at' => $startedAt,
                'completed_at' => isset($data['completed_at']) ? CarbonImmutable::parse($data['completed_at']) : null,
                'notes' => $data['notes'] ?? null,
            ]);

            $this->replaceSets($session, $data['sets'], $exercises);
            $this->personalRecords->recalculateForSession($session);
            $this->achievements->evaluateAfterCommit($trainee->id);

            if (isset($data['schedule_entry_id'])) {
                $this->schedule->completeEntry($trainee, (int) $data['schedule_entry_id'], $session);
            }

            $this->auditLogger->log($trainee, AuditAction::WORKOUT_SESSION_CREATED->value, $session, [
                'workout_assignment_id' => $assignment->id,
                'set_count' => count($data['sets']),
            ]);

            // loadSession() reloads the model; keep the creation flag the controller uses for 201 vs 200.
            return tap($this->loadSession($session), fn (WorkoutSession $loaded) => $loaded->wasRecentlyCreated = true);
        }, 3);
    }

    public function update(User $trainee, WorkoutSession $session, array $data): WorkoutSession
    {
        return DB::transaction(function () use ($trainee, $session, $data) {
            // Lock order (Q-H3): trainee row first, then the session (its trainee must be the caller, checked below).
            User::query()->whereKey($trainee->id)->lockForUpdate()->first();

            $locked = WorkoutSession::query()
                ->with('assignment.program.days.exercises')
                ->lockForUpdate()
                ->findOrFail($session->id);

            if ($locked->trainee_id !== $trainee->id) {
                throw ValidationException::withMessages(['session' => __('This session is not available.')]);
            }

            $assignment = $locked->assignment;

            if (! $assignment) {
                throw ValidationException::withMessages(['session' => __('This session has no assignment.')]);
            }

            $this->workoutFeature->assertForProgram($trainee, $assignment->program);

            $startedAt = array_key_exists('started_at', $data)
                ? CarbonImmutable::parse($data['started_at'])
                : CarbonImmutable::parse($locked->started_at);

            $this->assertWithinAssignment($assignment, $startedAt);

            $completedAt = array_key_exists('completed_at', $data)
                ? ($data['completed_at'] !== null ? CarbonImmutable::parse($data['completed_at']) : null)
                : $locked->completed_at;

            if ($completedAt !== null && $completedAt->lt($startedAt)) {
                throw ValidationException::withMessages([
                    'completed_at' => __('The completion time must be after the start time.'),
                ]);
            }

            $exercises = [];
            if (array_key_exists('sets', $data)) {
                // Exercises already logged in this session stay editable even after the plan dropped them.
                $allowedExerciseIds = array_values(array_unique([
                    ...$this->allowedExerciseIds($assignment),
                    ...array_map('intval', $locked->sets()->pluck('exercise_id')->all()),
                ]));
                $this->assertSetsUseProgramExercises($data['sets'], $allowedExerciseIds);
                $exercises = $this->metricValidator->validate($data['sets']);
            }

            $affectedExerciseIds = $locked->sets()->pluck('exercise_id')->all();

            $locked->update([
                'started_at' => $startedAt,
                'completed_at' => $completedAt,
                'notes' => array_key_exists('notes', $data) ? $data['notes'] : $locked->notes,
            ]);

            if ($completedAt === null) {
                $this->schedule->releaseForSession($locked);
            }

            $diff = null;
            if (array_key_exists('sets', $data)) {
                $diff = $this->applySetDiff($trainee, $locked, $data['sets'], $exercises, $data['reason'] ?? null);
            }

            $affectedExerciseIds = array_merge($affectedExerciseIds, $locked->sets()->pluck('exercise_id')->all());
            $this->personalRecords->recalculateExercises($locked->trainee_id, $affectedExerciseIds);
            $this->achievements->evaluateAfterCommit($locked->trainee_id);

            $this->auditLogger->log($trainee, AuditAction::WORKOUT_SESSION_UPDATED->value, $locked, [
                'workout_assignment_id' => $locked->workout_assignment_id,
                'fields' => array_keys($data),
                'edit_batch_id' => $diff['batch'] ?? null,
                'sets_added' => $diff['added'] ?? 0,
                'sets_updated' => $diff['updated'] ?? 0,
                'sets_removed' => $diff['removed'] ?? 0,
            ]);

            return $this->loadSession($locked);
        }, 3);
    }

    public function delete(User $trainee, WorkoutSession $session): void
    {
        DB::transaction(function () use ($trainee, $session) {
            $locked = WorkoutSession::query()->lockForUpdate()->findOrFail($session->id);

            if ($locked->trainee_id !== $trainee->id) {
                throw ValidationException::withMessages(['session' => __('This session is not available.')]);
            }

            $this->auditLogger->log($trainee, AuditAction::WORKOUT_SESSION_DELETED->value, $locked, [
                'workout_assignment_id' => $locked->workout_assignment_id,
                'trainee_id' => $locked->trainee_id,
            ]);

            $exerciseIds = $locked->sets()->pluck('exercise_id')->all();

            // Soft delete (PRODUCT_DECISIONS_R1 #18): the row and its sets are preserved.
            $locked->softDeleteBy($trainee->id);
            $this->schedule->releaseForSession($locked);

            $this->personalRecords->recalculateExercises($locked->trainee_id, $exerciseIds);
            $this->achievements->evaluateAfterCommit($locked->trainee_id);
        }, 3);
    }

    private function assertWithinAssignment(WorkoutAssignment $assignment, CarbonImmutable $startedAt): void
    {
        $date = $startedAt->toDateString();

        if ($date < $assignment->starts_on->toDateString()) {
            throw ValidationException::withMessages([
                'started_at' => __('The session cannot start before the assignment begins.'),
            ]);
        }

        if ($assignment->ends_on !== null && $date > $assignment->ends_on->toDateString()) {
            throw ValidationException::withMessages([
                'started_at' => __('The session cannot start after the assignment ends.'),
            ]);
        }
    }

    /**
     * @return list<int>
     */
    private function allowedExerciseIds(WorkoutAssignment $assignment): array
    {
        return $assignment->program->days
            ->flatMap(fn ($day) => $day->exercises->pluck('exercise_id'))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    private function assertSetsUseProgramExercises(array $sets, array $allowedExerciseIds): void
    {
        foreach ($sets as $index => $set) {
            if (! in_array((int) $set['exercise_id'], $allowedExerciseIds, true)) {
                throw ValidationException::withMessages([
                    "sets.{$index}.exercise_id" => __('This exercise is not part of the assigned program.'),
                ]);
            }
        }
    }

    /**
     * @param  array<int, Exercise>  $exercises  keyed by exercise id
     */
    private function replaceSets(WorkoutSession $session, array $sets, array $exercises): void
    {
        foreach ($sets as $set) {
            $session->sets()->create($this->newSetAttributes($session, $set, $exercises));
        }
    }

    /**
     * Attributes of a NEW set including the performance snapshots (owner decision J): the trainee, the exercise name
     * as it is called now, and when it was performed (the payload value, else the session start).
     *
     * @param  array<string, mixed>  $set
     * @param  array<int, Exercise>  $exercises
     * @return array<string, mixed>
     */
    private function newSetAttributes(WorkoutSession $session, array $set, array $exercises): array
    {
        $exercise = $exercises[(int) $set['exercise_id']];

        return [
            'exercise_id' => $set['exercise_id'],
            'set_number' => $set['set_number'],
            'metric_type' => $exercise->metric_type,
            'weight_kg' => $set['weight_kg'] ?? null,
            'added_load_kg' => $set['added_load_kg'] ?? null,
            'reps' => $set['reps'] ?? null,
            'duration_seconds' => $set['duration_seconds'] ?? null,
            'distance_km' => $set['distance_km'] ?? null,
            'is_completed' => $set['is_completed'] ?? true,
            'exercise_name_snapshot' => $exercise->name,
            'performed_at' => isset($set['performed_at']) ? CarbonImmutable::parse($set['performed_at']) : $session->started_at,
            'notes' => $set['notes'] ?? null,
        ];
    }

    /**
     * Diff-based set edit (fixes the hard-delete defect). Sets are identified by (exercise_id, set_number):
     *  - a changed set is updated IN PLACE (stable id, so personal-record pointers survive; its name snapshot is kept);
     *  - an unchanged set is not written at all;
     *  - a new set is inserted; a set absent from the payload is deleted;
     *  - every change writes one append-only revision row, all sharing one edit_batch_id, and bumps revision_count.
     * Runs inside the caller's transaction with the trainee and session rows locked.
     *
     * @param  array<int, array<string, mixed>>  $incoming
     * @param  array<int, Exercise>  $exercises  keyed by exercise id
     * @return array{batch: string, added: int, updated: int, removed: int}
     */
    private function applySetDiff(User $trainee, WorkoutSession $session, array $incoming, array $exercises, ?string $reason): array
    {
        $existing = $session->sets()->lockForUpdate()->get()->keyBy(fn (WorkoutSet $set) => $set->exercise_id.':'.$set->set_number);
        $batch = (string) Str::uuid();
        $counts = ['batch' => $batch, 'added' => 0, 'updated' => 0, 'removed' => 0];
        $keep = [];
        $toInsert = [];

        foreach ($incoming as $payload) {
            $key = (int) $payload['exercise_id'].':'.(int) $payload['set_number'];
            $keep[$key] = true;
            $current = $existing->get($key);

            if ($current === null) {
                $toInsert[] = $payload;

                continue;
            }

            $changes = $this->changedFields($current, $payload, $exercises[(int) $payload['exercise_id']]);

            if ($changes === []) {
                continue;
            }

            $before = $this->setSnapshot($current);
            $current->fill($changes);
            $current->forceFill(['revision_count' => $current->revision_count + 1])->save();
            $this->recordRevision($trainee, $session, $current->id, $current->exercise_id, $batch, 'updated', $before, $this->setSnapshot($current->refresh()), $reason);
            $counts['updated']++;
        }

        foreach ($existing as $key => $set) {
            if (isset($keep[$key])) {
                continue;
            }

            $before = $this->setSnapshot($set);
            // Personal records pointing at the set go with it (FK cascade) and are rebuilt by the caller's recalculation.
            $set->delete();
            $this->recordRevision($trainee, $session, $set->id, $set->exercise_id, $batch, 'removed', $before, null, $reason);
            $counts['removed']++;
        }

        foreach ($toInsert as $payload) {
            $created = $session->sets()->create($this->newSetAttributes($session, $payload, $exercises));
            $this->recordRevision($trainee, $session, $created->id, $created->exercise_id, $batch, 'added', null, $this->setSnapshot($created->refresh()), $reason);
            $counts['added']++;
        }

        return $counts;
    }

    /**
     * The attributes of `$current` that the payload really changes. Omitted optional fields mean "no change" for
     * performed_at and notes; the measurement fields always follow the payload (null clears them).
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function changedFields(WorkoutSet $current, array $payload, Exercise $exercise): array
    {
        $decimal = fn ($value) => $value === null ? null : round((float) $value, 2);
        $wanted = [
            'metric_type' => $exercise->metric_type,
            'weight_kg' => $payload['weight_kg'] ?? null,
            'added_load_kg' => $payload['added_load_kg'] ?? null,
            'reps' => isset($payload['reps']) ? (int) $payload['reps'] : null,
            'duration_seconds' => isset($payload['duration_seconds']) ? (int) $payload['duration_seconds'] : null,
            'distance_km' => $payload['distance_km'] ?? null,
            'is_completed' => (bool) ($payload['is_completed'] ?? true),
        ];

        $changes = [];

        if ($current->metric_type !== $wanted['metric_type']) {
            $changes['metric_type'] = $wanted['metric_type'];
        }

        foreach (['weight_kg', 'added_load_kg', 'distance_km'] as $field) {
            if ($decimal($current->{$field}) !== $decimal($wanted[$field])) {
                $changes[$field] = $wanted[$field];
            }
        }

        foreach (['reps', 'duration_seconds'] as $field) {
            if ($current->{$field} !== $wanted[$field]) {
                $changes[$field] = $wanted[$field];
            }
        }

        if ($current->is_completed !== $wanted['is_completed']) {
            $changes['is_completed'] = $wanted['is_completed'];
        }

        if (isset($payload['performed_at']) && ! CarbonImmutable::parse($payload['performed_at'])->equalTo($current->performed_at)) {
            $changes['performed_at'] = CarbonImmutable::parse($payload['performed_at']);
        }

        if (array_key_exists('notes', $payload) && ($payload['notes'] ?? null) !== $current->notes) {
            $changes['notes'] = $payload['notes'] ?? null;
        }

        return $changes;
    }

    /** @return array<string, mixed> */
    private function setSnapshot(WorkoutSet $set): array
    {
        return [
            'exercise_id' => $set->exercise_id,
            'exercise_name_snapshot' => $set->exercise_name_snapshot,
            'set_number' => $set->set_number,
            'metric_type' => $set->metric_type instanceof ExerciseMetricType ? $set->metric_type->value : $set->metric_type,
            'weight_kg' => $set->weight_kg,
            'added_load_kg' => $set->added_load_kg,
            'reps' => $set->reps,
            'duration_seconds' => $set->duration_seconds,
            'distance_km' => $set->distance_km,
            'is_completed' => (bool) $set->is_completed,
            'performed_at' => $set->performed_at?->toIso8601String(),
            'notes' => $set->notes,
        ];
    }

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    private function recordRevision(User $trainee, WorkoutSession $session, int $setId, int $exerciseId, string $batch, string $type, ?array $before, ?array $after, ?string $reason): void
    {
        (new WorkoutSetRevision)->forceFill([
            'original_set_id' => $setId,
            'workout_session_id' => $session->id,
            'trainee_id' => $session->trainee_id,
            'exercise_id' => $exerciseId,
            'edit_batch_id' => $batch,
            'change_type' => $type,
            'before' => $before,
            'after' => $after,
            'reason' => $reason,
            'changed_by' => $trainee->id,
            'changed_at' => CarbonImmutable::now(),
        ])->save();
    }

    private function loadSession(WorkoutSession $session): WorkoutSession
    {
        return $session->fresh()->load([
            'sets.exercise',
            'assignment.program.days.exercises.exercise',
        ]);
    }
}
