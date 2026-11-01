<?php

namespace App\Services\Training;

use App\Enums\Enums\AuditAction;
use App\Enums\Enums\ExerciseMetricType;
use App\Enums\Enums\WorkoutAssignmentStatus;
use App\Models\Exercise;
use App\Models\ScheduleEntry;
use App\Models\User;
use App\Models\WorkoutAssignment;
use App\Models\WorkoutProgram;
use App\Models\WorkoutProgramDay;
use App\Models\WorkoutSession;
use App\Services\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WorkoutProgramService
{
    public const MAX_ACTIVE_OWN_PROGRAMS = 10;

    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly ExerciseService $exercises,
        private readonly ScheduleService $schedule,
    ) {}

    public function create(User $coach, array $data): WorkoutProgram
    {
        return DB::transaction(function () use ($coach, $data) {
            $this->assertExerciseAvailability($coach, $data['days']);

            $program = WorkoutProgram::create([
                'owner_type' => WorkoutProgram::OWNER_COACH,
                'coach_id' => $coach->id,
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'is_active' => $data['is_active'] ?? true,
            ]);

            $this->createDays($program, $data['days']);

            $this->auditLogger->log($coach, AuditAction::WORKOUT_PROGRAM_CREATED->value, $program, [
                'owner_type' => WorkoutProgram::OWNER_COACH,
                'coach_id' => $coach->id,
                'days' => count($data['days']),
                'exercise_count' => $this->exerciseCount($data['days']),
                'cardio_item_count' => $this->cardioItemCount($data['days']),
            ]);

            return $this->loadProgram($program);
        }, 3);
    }

    /**
     * Create a private, trainee-owned program plus the self assignment that lets the existing
     * session logging work (PRODUCT_DECISIONS_R1 #2). Only trainees without an active coach.
     */
    public function createOwn(User $trainee, array $data): WorkoutProgram
    {
        return DB::transaction(function () use ($trainee, $data) {
            // Lock the trainee row so a coach relationship cannot activate concurrently.
            $locked = User::query()->lockForUpdate()->findOrFail($trainee->id);

            if (! $locked->isTrainee() || $locked->hasActivePrimaryCoach()) {
                throw new AuthorizationException('Trainees with an active coach cannot create their own programs.');
            }

            $activeOwn = WorkoutProgram::query()->ownedByTrainee($locked->id)->where('is_active', true)->count();

            if ($activeOwn >= self::MAX_ACTIVE_OWN_PROGRAMS) {
                throw ValidationException::withMessages([
                    'name' => 'You can have at most '.self::MAX_ACTIVE_OWN_PROGRAMS.' active programs. Deactivate one first.',
                ]);
            }

            $this->assertExerciseAvailability($locked, $data['days']);

            $program = WorkoutProgram::create([
                'owner_type' => WorkoutProgram::OWNER_TRAINEE,
                'trainee_owner_id' => $locked->id,
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'is_active' => $data['is_active'] ?? true,
            ]);

            $this->createDays($program, $data['days']);

            // A session's date is compared with starts_on in UTC, so never start later than UTC today.
            $utcToday = CarbonImmutable::now('UTC')->toDateString();
            $localToday = CarbonImmutable::now($this->schedule->timezoneFor($locked->id))->toDateString();

            $assignment = WorkoutAssignment::create([
                'workout_program_id' => $program->id,
                'trainee_id' => $locked->id,
                'assigned_by' => $locked->id,
                'starts_on' => min($utcToday, $localToday),
                'ends_on' => null,
                'status' => WorkoutAssignmentStatus::ACTIVE,
            ]);

            $this->auditLogger->log($locked, AuditAction::WORKOUT_PROGRAM_CREATED->value, $program, [
                'owner_type' => WorkoutProgram::OWNER_TRAINEE,
                'trainee_owner_id' => $locked->id,
                'days' => count($data['days']),
                'exercise_count' => $this->exerciseCount($data['days']),
                'cardio_item_count' => $this->cardioItemCount($data['days']),
            ]);
            $this->auditLogger->log($locked, AuditAction::WORKOUT_ASSIGNMENT_CREATED->value, $assignment, [
                'workout_program_id' => $program->id,
                'trainee_id' => $locked->id,
                'self_assigned' => true,
            ]);

            return $this->loadProgram($program);
        }, 3);
    }

    public function update(User $coach, WorkoutProgram $program, array $data): WorkoutProgram
    {
        return $this->applyUpdate($coach, $program, $data, WorkoutProgram::OWNER_COACH);
    }

    /** Update a trainee-owned program. Allowed even after the trainee gains a coach. */
    public function updateOwn(User $trainee, WorkoutProgram $program, array $data): WorkoutProgram
    {
        return $this->applyUpdate($trainee, $program, $data, WorkoutProgram::OWNER_TRAINEE);
    }

    /** Trainee "delete" keeps history: the program is only marked inactive. */
    public function deactivateOwn(User $trainee, WorkoutProgram $program): WorkoutProgram
    {
        return $this->applyUpdate($trainee, $program, ['is_active' => false], WorkoutProgram::OWNER_TRAINEE);
    }

    private function applyUpdate(User $actor, WorkoutProgram $program, array $data, string $ownerType): WorkoutProgram
    {
        return DB::transaction(function () use ($actor, $program, $data, $ownerType) {
            $locked = WorkoutProgram::query()->lockForUpdate()->findOrFail($program->id);
            $this->assertOwned($actor, $locked, $ownerType);

            if (array_key_exists('days', $data)) {
                $this->assertDaysReplaceable($locked, $ownerType);
                $this->assertExerciseAvailability($actor, $data['days']);
            }

            $locked->fill(array_intersect_key($data, array_flip(['name', 'description', 'is_active'])))->save();

            if (array_key_exists('days', $data)) {
                $locked->days()->delete();
                $this->createDays($locked, $data['days']);
            }

            $this->auditLogger->log($actor, AuditAction::WORKOUT_PROGRAM_UPDATED->value, $locked, [
                'owner_type' => $ownerType,
                'coach_id' => $locked->coach_id,
                'trainee_owner_id' => $locked->trainee_owner_id,
                'fields' => array_keys($data),
                'days' => $locked->days()->count(),
            ]);

            return $this->loadProgram($locked);
        }, 3);
    }

    /**
     * Coach programs are frozen once assigned. A trainee-owned program always has its self
     * assignment, so it stays editable until sessions or schedule entries reference it.
     */
    private function assertDaysReplaceable(WorkoutProgram $program, string $ownerType): void
    {
        if ($ownerType === WorkoutProgram::OWNER_COACH) {
            if ($program->assignments()->exists()) {
                throw ValidationException::withMessages([
                    'days' => 'A program with assignment history cannot have its schedule replaced. Create a new program version instead.',
                ]);
            }

            return;
        }

        $assignmentIds = $program->assignments()->pluck('id');
        $used = WorkoutSession::withTrashed()->whereIn('workout_assignment_id', $assignmentIds)->exists()
            || ScheduleEntry::query()->whereIn('workout_assignment_id', $assignmentIds)->exists();

        if ($used) {
            throw ValidationException::withMessages([
                'days' => 'A program with logged sessions or schedule entries cannot have its days replaced. Create a new program instead.',
            ]);
        }
    }

    public function delete(User $coach, WorkoutProgram $program): void
    {
        DB::transaction(function () use ($coach, $program) {
            $locked = WorkoutProgram::query()->lockForUpdate()->findOrFail($program->id);
            $this->assertOwned($coach, $locked, WorkoutProgram::OWNER_COACH);

            if ($locked->assignments()->exists()) {
                throw ValidationException::withMessages([
                    'program' => 'A program with assignment history cannot be deleted. Mark it inactive instead.',
                ]);
            }

            $this->auditLogger->log($coach, AuditAction::WORKOUT_PROGRAM_DELETED->value, $locked, [
                'coach_id' => $locked->coach_id,
            ]);

            $locked->delete();
        }, 3);
    }

    public function assign(User $coach, WorkoutProgram $program, array $data): WorkoutAssignment
    {
        try {
            return DB::transaction(function () use ($coach, $program, $data) {
                $lockedProgram = WorkoutProgram::query()->lockForUpdate()->findOrFail($program->id);
                $this->assertOwned($coach, $lockedProgram, WorkoutProgram::OWNER_COACH);

                if (! $lockedProgram->is_active) {
                    throw ValidationException::withMessages([
                        'program' => 'Inactive programs cannot be assigned.',
                    ]);
                }

                $unavailable = fn () => ValidationException::withMessages([
                    'trainee_id' => 'The selected trainee is not available.',
                ]);

                // Cheap unlocked relationship check first: callers outside their roster get the
                // generic failure without touching (or locking) arbitrary user rows.
                $related = fn () => $coach->activeCoachingRelationships()
                    ->where('trainee_id', (int) $data['trainee_id'])
                    ->exists();

                if (! $related()) {
                    throw $unavailable();
                }

                $trainee = User::query()->lockForUpdate()->find($data['trainee_id']);

                if (! $trainee || ! $related() || ! $trainee->isTrainee() || ! $trainee->is_active || $trainee->email_verified_at === null) {
                    throw $unavailable();
                }

                $duplicate = WorkoutAssignment::query()
                    ->where('workout_program_id', $lockedProgram->id)
                    ->where('trainee_id', $trainee->id)
                    ->where('status', WorkoutAssignmentStatus::ACTIVE)
                    ->lockForUpdate()
                    ->exists();

                if ($duplicate) {
                    throw ValidationException::withMessages([
                        'trainee_id' => 'This trainee already has an active assignment for this program.',
                    ]);
                }

                $assignment = WorkoutAssignment::create([
                    'workout_program_id' => $lockedProgram->id,
                    'trainee_id' => $trainee->id,
                    'assigned_by' => $coach->id,
                    'starts_on' => CarbonImmutable::parse($data['starts_on'])->toDateString(),
                    'ends_on' => isset($data['ends_on']) ? CarbonImmutable::parse($data['ends_on'])->toDateString() : null,
                    'status' => WorkoutAssignmentStatus::ACTIVE,
                ]);

                $this->auditLogger->log($coach, AuditAction::WORKOUT_ASSIGNMENT_CREATED->value, $assignment, [
                    'workout_program_id' => $lockedProgram->id,
                    'trainee_id' => $trainee->id,
                    'starts_on' => $assignment->starts_on->toDateString(),
                    'ends_on' => $assignment->ends_on?->toDateString(),
                ]);

                return $assignment->fresh()->load(['program.days.exercises.exercise', 'program.days.cardioItems']);
            }, 3);
        } catch (QueryException) {
            throw ValidationException::withMessages([
                'trainee_id' => 'This trainee already has an active assignment for this program.',
            ]);
        }
    }

    public function end(User $coach, WorkoutAssignment $assignment): WorkoutAssignment
    {
        return DB::transaction(function () use ($coach, $assignment) {
            $locked = WorkoutAssignment::query()->lockForUpdate()->findOrFail($assignment->id);
            $locked->loadMissing('program');
            $this->assertOwned($coach, $locked->program, WorkoutProgram::OWNER_COACH);

            if ($locked->status === WorkoutAssignmentStatus::ENDED) {
                throw ValidationException::withMessages([
                    'assignment' => 'This assignment has already ended.',
                ]);
            }

            $this->endAssignment($coach, $locked);

            return $locked->fresh()->load(['program.days.exercises.exercise', 'program.days.cardioItems']);
        }, 3);
    }

    /**
     * End every active assignment owned by the given coach for a trainee.
     *
     * Called inside the relationship-ending transaction so a former coach's
     * training program cannot remain usable after access is revoked.
     */
    public function endActiveForRelationship(?User $actor, int $coachId, int $traineeId): int
    {
        $assignments = WorkoutAssignment::query()
            ->where('trainee_id', $traineeId)
            ->where('status', WorkoutAssignmentStatus::ACTIVE)
            ->whereHas('program', fn ($query) => $query->ownedByCoach($coachId))
            ->lockForUpdate()
            ->get();

        foreach ($assignments as $assignment) {
            $this->endAssignment($actor, $assignment);
        }

        return $assignments->count();
    }

    private function endAssignment(?User $actor, WorkoutAssignment $assignment): void
    {
        $today = CarbonImmutable::today();
        $endsOn = $today->lt($assignment->starts_on) ? $assignment->starts_on : $today;

        $assignment->update([
            'status' => WorkoutAssignmentStatus::ENDED,
            'ends_on' => $endsOn->toDateString(),
        ]);

        $this->schedule->cancelFutureEntries($assignment);

        $this->auditLogger->log($actor, AuditAction::WORKOUT_ASSIGNMENT_ENDED->value, $assignment, [
            'workout_program_id' => $assignment->workout_program_id,
            'trainee_id' => $assignment->trainee_id,
            'ends_on' => $assignment->ends_on?->toDateString(),
        ]);
    }

    private function createDays(WorkoutProgram $program, array $days): void
    {
        foreach ($days as $dayData) {
            $day = WorkoutProgramDay::create([
                'workout_program_id' => $program->id,
                'day_number' => $dayData['day_number'],
                'name' => $dayData['name'],
            ]);

            foreach ($dayData['exercises'] as $exerciseData) {
                $day->exercises()->create([
                    'exercise_id' => $exerciseData['exercise_id'],
                    'sort_order' => $exerciseData['sort_order'],
                    'target_sets' => $exerciseData['target_sets'],
                    'target_reps_min' => $exerciseData['target_reps_min'] ?? null,
                    'target_reps_max' => $exerciseData['target_reps_max'] ?? null,
                    'target_weight_kg' => $exerciseData['target_weight_kg'] ?? null,
                    'target_duration_seconds' => $exerciseData['target_duration_seconds'] ?? null,
                    'target_distance_km' => $exerciseData['target_distance_km'] ?? null,
                    'rest_seconds' => $exerciseData['rest_seconds'] ?? null,
                ]);
            }

            foreach ($dayData['cardio_items'] ?? [] as $cardio) {
                $day->cardioItems()->create([
                    'sort_order' => $cardio['sort_order'],
                    'activity_type' => $cardio['activity_type'],
                    'target_duration_seconds' => $cardio['target_duration_seconds'] ?? null,
                    'target_distance_km' => $cardio['target_distance_km'] ?? null,
                    'notes' => $cardio['notes'] ?? null,
                ]);
            }
        }
    }

    private function assertExerciseAvailability(User $coach, array $days): void
    {
        $exerciseIds = [];

        foreach ($days as $day) {
            foreach ($day['exercises'] as $exercise) {
                $exerciseIds[] = $exercise['exercise_id'];
            }
        }

        $this->exercises->assertExercisesAvailable($coach, $exerciseIds);
        $this->assertTargetsMatchMetricTypes($days);
    }

    /**
     * Targets must fit the exercise metric type: reps targets for rep types, duration and/or
     * distance targets for the others (PRODUCT_DECISIONS_R1 #3).
     */
    private function assertTargetsMatchMetricTypes(array $days): void
    {
        $ids = [];
        foreach ($days as $day) {
            foreach ($day['exercises'] as $exercise) {
                $ids[] = (int) $exercise['exercise_id'];
            }
        }

        $metricTypes = Exercise::query()->whereIn('id', array_unique($ids))->get()->pluck('metric_type', 'id');
        $errors = [];

        foreach ($days as $dayIndex => $day) {
            foreach ($day['exercises'] as $index => $exercise) {
                $type = $metricTypes[(int) $exercise['exercise_id']] ?? null;

                if (! $type instanceof ExerciseMetricType) {
                    continue;
                }

                $path = "days.{$dayIndex}.exercises.{$index}";
                $present = fn (string $field) => ($exercise[$field] ?? null) !== null;

                $allowed = match ($type) {
                    ExerciseMetricType::WEIGHT_REPS => ['target_reps_min', 'target_reps_max', 'target_weight_kg'],
                    ExerciseMetricType::BODYWEIGHT_REPS => ['target_reps_min', 'target_reps_max'],
                    ExerciseMetricType::DURATION => ['target_duration_seconds'],
                    ExerciseMetricType::DISTANCE_DURATION => ['target_duration_seconds', 'target_distance_km'],
                };

                foreach (['target_reps_min', 'target_reps_max', 'target_weight_kg', 'target_duration_seconds', 'target_distance_km'] as $field) {
                    if ($present($field) && ! in_array($field, $allowed, true)) {
                        $errors["{$path}.{$field}"] = "The {$field} field is not allowed for {$type->value} exercises.";
                    }
                }

                if ($type->usesReps()) {
                    foreach (['target_reps_min', 'target_reps_max'] as $field) {
                        if (! $present($field)) {
                            $errors["{$path}.{$field}"] = "The {$field} field is required for {$type->value} exercises.";
                        }
                    }
                } elseif ($type === ExerciseMetricType::DURATION && ! $present('target_duration_seconds')) {
                    $errors["{$path}.target_duration_seconds"] = 'The target_duration_seconds field is required for duration exercises.';
                } elseif ($type === ExerciseMetricType::DISTANCE_DURATION && ! $present('target_duration_seconds') && ! $present('target_distance_km')) {
                    $errors["{$path}.target_duration_seconds"] = 'A target duration and/or distance is required for distance_duration exercises.';
                }
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function cardioItemCount(array $days): int
    {
        return array_sum(array_map(fn (array $day) => count($day['cardio_items'] ?? []), $days));
    }

    private function exerciseCount(array $days): int
    {
        return array_sum(array_map(fn (array $day) => count($day['exercises']), $days));
    }

    private function assertOwned(User $actor, WorkoutProgram $program, string $ownerType): void
    {
        $owns = $program->owner_type === $ownerType && match ($ownerType) {
            WorkoutProgram::OWNER_TRAINEE => $program->trainee_owner_id === $actor->id,
            default => $program->coach_id === $actor->id,
        };

        if (! $owns) {
            throw ValidationException::withMessages([
                'program' => 'Only the owner of this program can change it.',
            ]);
        }
    }

    private function loadProgram(WorkoutProgram $program): WorkoutProgram
    {
        return $program->fresh()->load(['days.exercises.exercise', 'days.cardioItems']);
    }
}
