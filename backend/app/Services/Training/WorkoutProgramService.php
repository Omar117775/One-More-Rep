<?php

namespace App\Services\Training;

use App\Enums\Enums\AuditAction;
use App\Enums\Enums\CoachService;
use App\Enums\Enums\ExerciseMetricType;
use App\Enums\Enums\WorkoutAssignmentStatus;
use App\Models\Exercise;
use App\Models\ScheduleEntry;
use App\Models\User;
use App\Models\WorkoutAssignment;
use App\Models\WorkoutProgram;
use App\Models\WorkoutProgramDay;
use App\Services\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WorkoutProgramService
{
    public const MAX_ACTIVE_OWN_PROGRAMS = 10;

    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly ExerciseService $exercises,
        private readonly ScheduleService $schedule,
        private readonly CustomExerciseService $customExercises,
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
     * session logging work (PRODUCT_DECISIONS_R1 #2). Allowed with 0, 1 or 2 coaches.
     */
    public function createOwn(User $trainee, array $data, string $origin = WorkoutProgram::ORIGIN_MANUAL): WorkoutProgram
    {
        return DB::transaction(function () use ($trainee, $data, $origin) {
            // Lock the trainee row so the active-program cap is race-free.
            $locked = User::query()->lockForUpdate()->findOrFail($trainee->id);

            if (! $locked->isTrainee()) {
                throw new AuthorizationException(__('Only trainees can create their own programs.'));
            }

            $activeOwn = WorkoutProgram::query()->ownedByTrainee($locked->id)->where('is_active', true)->count();

            if ($activeOwn >= self::MAX_ACTIVE_OWN_PROGRAMS) {
                throw ValidationException::withMessages([
                    'name' => __('You can have at most :max active programs. Deactivate one first.', ['max' => self::MAX_ACTIVE_OWN_PROGRAMS]),
                ]);
            }

            $data['days'] = $this->prepareOwnDays($locked, $data['days']);
            $this->assertOwnExerciseAvailability($locked, $data['days']);

            $program = WorkoutProgram::create([
                'owner_type' => WorkoutProgram::OWNER_TRAINEE,
                'trainee_owner_id' => $locked->id,
                'origin' => $origin === WorkoutProgram::ORIGIN_AI ? WorkoutProgram::ORIGIN_AI : WorkoutProgram::ORIGIN_MANUAL,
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
                'origin' => $origin,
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
            // Lock order (Q-H3): trainee row first, then the program. The owner id comes from the unlocked read.
            if ($ownerType === WorkoutProgram::OWNER_TRAINEE && $program->trainee_owner_id !== null) {
                User::query()->lockForUpdate()->find($program->trainee_owner_id);
            }

            $locked = WorkoutProgram::query()->lockForUpdate()->findOrFail($program->id);
            $this->assertOwned($actor, $locked, $ownerType);

            // Q-H2: reactivating an own program counts against the same cap as creating one.
            if ($ownerType === WorkoutProgram::OWNER_TRAINEE && filter_var($data['is_active'] ?? false, FILTER_VALIDATE_BOOLEAN) && ! $locked->is_active) {
                $activeOwn = WorkoutProgram::query()->ownedByTrainee($locked->trainee_owner_id)->where('is_active', true)->count();

                if ($activeOwn >= self::MAX_ACTIVE_OWN_PROGRAMS) {
                    throw ValidationException::withMessages([
                        'is_active' => __('You can have at most :max active programs. Deactivate one first.', ['max' => self::MAX_ACTIVE_OWN_PROGRAMS]),
                    ]);
                }
            }

            if (array_key_exists('days', $data)) {
                if ($ownerType === WorkoutProgram::OWNER_TRAINEE) {
                    $data['days'] = $this->prepareOwnDays($actor, $data['days']);
                    $this->assertOwnExerciseAvailability($actor, $data['days'], $locked);
                } else {
                    $this->assertDaysReplaceable($locked);
                    $this->assertExerciseAvailability($actor, $data['days']);
                }
            }

            $locked->fill(array_intersect_key($data, array_flip(['name', 'description', 'is_active'])))->save();

            if (array_key_exists('days', $data)) {
                if ($ownerType === WorkoutProgram::OWNER_TRAINEE) {
                    $this->syncOwnDays($locked, $data['days']);
                } else {
                    $locked->days()->delete();
                    $this->createDays($locked, $data['days']);
                }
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

    /** Coach programs are frozen once assigned: a new program version is required. */
    private function assertDaysReplaceable(WorkoutProgram $program): void
    {
        if ($program->assignments()->exists()) {
            throw ValidationException::withMessages([
                'days' => __('A program with assignment history cannot have its schedule replaced. Create a new program version instead.'),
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
                    'program' => __('A program with assignment history cannot be deleted. Mark it inactive instead.'),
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
                // Lock order (Q-H3): trainee row first, then the program. Ownership and the relationship are
                // checked on unlocked reads first, so callers outside their roster never lock arbitrary rows.
                $this->assertOwned($coach, $program, WorkoutProgram::OWNER_COACH);

                $unavailable = fn () => ValidationException::withMessages([
                    'trainee_id' => __('The selected trainee is not available.'),
                ]);

                $related = fn () => $coach->activeCoachingRelationships()
                    ->where('trainee_id', (int) $data['trainee_id'])
                    ->holdingService(CoachService::WORKOUT)
                    ->exists();

                if (! $related()) {
                    throw $unavailable();
                }

                $trainee = User::query()->lockForUpdate()->find($data['trainee_id']);

                $lockedProgram = WorkoutProgram::query()->lockForUpdate()->findOrFail($program->id);
                $this->assertOwned($coach, $lockedProgram, WorkoutProgram::OWNER_COACH);

                if (! $lockedProgram->is_active) {
                    throw ValidationException::withMessages([
                        'program' => __('Inactive programs cannot be assigned.'),
                    ]);
                }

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
                        'trainee_id' => __('This trainee already has an active assignment for this program.'),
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
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'trainee_id' => __('This trainee already has an active assignment for this program.'),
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
                    'assignment' => __('This assignment has already ended.'),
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

            $this->createDayExercises($day, $dayData['exercises']);
            $this->createDayCardio($day, $dayData['cardio_items'] ?? []);
        }
    }

    private function createDayExercises(WorkoutProgramDay $day, array $exercises): void
    {
        foreach ($exercises as $exerciseData) {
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
                'notes' => $exerciseData['notes'] ?? null,
            ]);
        }
    }

    private function createDayCardio(WorkoutProgramDay $day, array $items): void
    {
        foreach ($items as $cardio) {
            $day->cardioItems()->create([
                'sort_order' => $cardio['sort_order'],
                'activity_type' => $cardio['activity_type'],
                'target_duration_seconds' => $cardio['target_duration_seconds'] ?? null,
                'target_distance_km' => $cardio['target_distance_km'] ?? null,
                'notes' => $cardio['notes'] ?? null,
            ]);
        }
    }

    /**
     * Trainee-owned programs stay editable after sessions were logged. Day rows are matched by day_number and
     * kept (schedule entries point at them); only the day's exercises (and cardio items, when the key is
     * sent) are replaced. Logged sets reference exercises, never plan rows, so history is untouched.
     * A day that is still scheduled cannot be dropped.
     */
    private function syncOwnDays(WorkoutProgram $program, array $days): void
    {
        $existing = $program->days()->get()->keyBy('day_number');
        $incoming = array_map(fn (array $day) => (int) $day['day_number'], $days);

        foreach ($existing as $number => $day) {
            if (in_array((int) $number, $incoming, true)) {
                continue;
            }

            if (ScheduleEntry::query()->where('workout_program_day_id', $day->id)->exists()) {
                throw ValidationException::withMessages([
                    'days' => __('Day :number has scheduled workouts and cannot be removed. Cancel its schedule entries first.', ['number' => $number]),
                ]);
            }

            $day->delete();
        }

        foreach ($days as $dayData) {
            $day = $existing[(int) $dayData['day_number']] ?? WorkoutProgramDay::create([
                'workout_program_id' => $program->id,
                'day_number' => $dayData['day_number'],
                'name' => $dayData['name'],
            ]);

            if ($day->name !== $dayData['name']) {
                $day->update(['name' => $dayData['name']]);
            }

            $day->exercises()->delete();
            $this->createDayExercises($day, $dayData['exercises']);

            if (array_key_exists('cardio_items', $dayData)) {
                $day->cardioItems()->delete();
                $this->createDayCardio($day, $dayData['cardio_items'] ?? []);
            }
        }
    }

    /**
     * Own-program payload normalisation (runs under the trainee row lock, inside the transaction): an inline
     * `custom_exercise` is created or reused and replaced by its `exercise_id`; a single `target_reps`
     * (reps per set) becomes min = max.
     */
    private function prepareOwnDays(User $lockedTrainee, array $days): array
    {
        foreach ($days as $dayIndex => $day) {
            foreach ($day['exercises'] as $index => $exercise) {
                if (isset($exercise['custom_exercise']) && is_array($exercise['custom_exercise'])) {
                    $exercise['exercise_id'] = $this->customExercises
                        ->resolveInline($lockedTrainee, $exercise['custom_exercise'], "days.{$dayIndex}.exercises.{$index}.custom_exercise")
                        ->id;
                }

                if (($exercise['target_reps'] ?? null) !== null) {
                    $exercise['target_reps_min'] ??= $exercise['target_reps'];
                    $exercise['target_reps_max'] ??= $exercise['target_reps'];
                }

                unset($exercise['custom_exercise'], $exercise['target_reps']);
                $days[$dayIndex]['exercises'][$index] = $exercise;
            }
        }

        return $days;
    }

    private function assertOwnExerciseAvailability(User $trainee, array $days, ?WorkoutProgram $program = null): void
    {
        $ids = [];
        foreach ($days as $day) {
            foreach ($day['exercises'] as $exercise) {
                $ids[] = $exercise['exercise_id'];
            }
        }

        $this->customExercises->assertAvailableForProgram($trainee, $ids, $program);
        $this->assertTargetsMatchMetricTypes($days);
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

        $metricTypes = Exercise::query()->whereIn('id', array_unique($ids))->pluck('metric_type', 'id');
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
                        $errors["{$path}.{$field}"] = __('The :field field is not allowed for :type exercises.', ['field' => $field, 'type' => $type->value]);
                    }
                }

                if ($type->usesReps()) {
                    foreach (['target_reps_min', 'target_reps_max'] as $field) {
                        if (! $present($field)) {
                            $errors["{$path}.{$field}"] = __('The :field field is required for :type exercises.', ['field' => $field, 'type' => $type->value]);
                        }
                    }
                } elseif ($type === ExerciseMetricType::DURATION && ! $present('target_duration_seconds')) {
                    $errors["{$path}.target_duration_seconds"] = __('The :field field is required for :type exercises.', ['field' => 'target_duration_seconds', 'type' => 'duration']);
                } elseif ($type === ExerciseMetricType::DISTANCE_DURATION && ! $present('target_duration_seconds') && ! $present('target_distance_km')) {
                    $errors["{$path}.target_duration_seconds"] = __('A target duration and/or distance is required for :type exercises.', ['type' => 'distance_duration']);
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
                'program' => __('Only the owner of this program can change it.'),
            ]);
        }
    }

    private function loadProgram(WorkoutProgram $program): WorkoutProgram
    {
        return $program->fresh()->load(['days.exercises.exercise', 'days.cardioItems']);
    }
}
