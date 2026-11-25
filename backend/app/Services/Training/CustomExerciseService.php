<?php

namespace App\Services\Training;

use App\Enums\Enums\AuditAction;
use App\Enums\Enums\ExerciseMetricType;
use App\Models\Exercise;
use App\Models\User;
use App\Models\WorkoutDayExercise;
use App\Models\WorkoutProgram;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A trainee's private, manual exercises (independent workouts). They live in `exercises` with
 * created_by = trainee and is_public = false and are visible to that trainee only: every lookup is
 * scoped by owner, so another user's id is a plain 404 (no existence oracle).
 *
 * Writes run under the trainee row lock (lock order Q-H3: trainee first), which makes the per-trainee
 * name de-duplication and the quota race-free.
 */
class CustomExerciseService
{
    public const MAX_ACTIVE = 200;

    /** Active plus retired rows; retired exercises are reusable by name but must not pile up unbounded. */
    public const MAX_TOTAL = 500;

    /** muscle_group is NOT NULL with a CHECK list; 'full_body' is the neutral value for manual exercises. */
    public const MUSCLE_GROUP = 'full_body';

    public function __construct(private readonly AuditLogger $auditLogger) {}

    /** Active custom exercises of one trainee. */
    public function listFor(User $trainee): Builder
    {
        return Exercise::query()->customOf($trainee->id)->whereNull('archived_at')->orderBy('name')->orderBy('id');
    }

    public function create(User $trainee, array $data): Exercise
    {
        return DB::transaction(function () use ($trainee, $data) {
            $locked = $this->lockTrainee($trainee);
            $name = trim((string) $data['name']);
            $metric = $this->metric($data['metric_type'] ?? null);

            $existing = $this->findByName($locked, $name);
            if ($existing !== null && $existing->archived_at === null) {
                throw ValidationException::withMessages(['name' => __('You already have an exercise with this name.')]);
            }

            if ($existing !== null) {
                $this->assertSameMetric($existing, $data['metric_type'] ?? null, 'metric_type');
                $this->assertActiveQuota($locked, 'name');
                $existing->forceFill([
                    'archived_at' => null,
                    'equipment' => $data['equipment'] ?? $existing->equipment,
                    'instructions' => $data['notes'] ?? $existing->instructions,
                ])->save();
                $this->auditLogger->log($locked, AuditAction::CUSTOM_EXERCISE_CREATED->value, $existing, ['restored' => true, 'metric_type' => $existing->metric_type->value]);

                return $existing->fresh();
            }

            $exercise = $this->insert($locked, $name, $metric, $data['equipment'] ?? null, $data['notes'] ?? null, 'name');
            $this->auditLogger->log($locked, AuditAction::CUSTOM_EXERCISE_CREATED->value, $exercise, ['metric_type' => $metric->value]);

            return $exercise->fresh();
        }, 3);
    }

    public function update(User $trainee, int $exerciseId, array $data): Exercise
    {
        return DB::transaction(function () use ($trainee, $exerciseId, $data) {
            $locked = $this->lockTrainee($trainee);
            $row = $this->findOwnedActive($locked, $exerciseId, lock: true);

            if (array_key_exists('name', $data)) {
                $name = trim((string) $data['name']);
                $clash = $this->findByName($locked, $name);
                if ($clash !== null && $clash->id !== $row->id) {
                    throw ValidationException::withMessages(['name' => __('You already have an exercise with this name.')]);
                }
                $row->name = $name;
            }
            if (array_key_exists('equipment', $data)) {
                $row->equipment = $data['equipment'];
            }
            if (array_key_exists('notes', $data)) {
                $row->instructions = $data['notes'];
            }
            if (array_key_exists('metric_type', $data) && $data['metric_type'] !== null) {
                $row->metric_type = $this->metric($data['metric_type']);
            }

            // Logged sets snapshot the metric type; changing it afterwards would misread them.
            if ($row->isDirty('metric_type') && ($row->workoutSets()->exists() || $row->dayExercises()->exists())) {
                throw ValidationException::withMessages([
                    'metric_type' => __('The metric type cannot be changed once this exercise is used in a plan or a workout.'),
                ]);
            }

            $dirty = array_keys($row->getDirty());
            if ($dirty !== []) {
                $row->save();
                $this->auditLogger->log($locked, AuditAction::CUSTOM_EXERCISE_UPDATED->value, $row, ['fields' => $dirty]);
            }

            return $row->fresh();
        }, 3);
    }

    /**
     * Hard-deletes an unreferenced exercise; retires (archives) one that plans or logged sets still reference,
     * so history and the RESTRICT foreign keys stay intact.
     *
     * @return 'deleted'|'retired'
     */
    public function delete(User $trainee, int $exerciseId): string
    {
        return DB::transaction(function () use ($trainee, $exerciseId) {
            $locked = $this->lockTrainee($trainee);
            $row = $this->findOwnedActive($locked, $exerciseId, lock: true);

            $outcome = 'retired';
            if (! $row->dayExercises()->exists() && ! $row->workoutSets()->exists()) {
                try {
                    // Savepoint so a lost race with a concurrent reference does not abort the outer transaction.
                    DB::transaction(fn () => $row->delete());
                    $outcome = 'deleted';
                } catch (QueryException $e) {
                    if (! ExerciseService::isForeignKeyViolation($e)) {
                        throw $e;
                    }
                }
            }

            if ($outcome === 'retired') {
                $row->forceFill(['archived_at' => now()])->save();
            }

            $this->auditLogger->log($locked, AuditAction::CUSTOM_EXERCISE_DELETED->value, $row, ['outcome' => $outcome]);

            return $outcome;
        }, 3);
    }

    /**
     * Create or reuse (case-insensitive name, per trainee) the exercise behind an inline `custom_exercise`.
     * The caller holds the trainee row lock inside its own transaction.
     *
     * @param  array{name: string, metric_type?: string|null}  $data
     */
    public function resolveInline(User $lockedTrainee, array $data, string $errorKey): Exercise
    {
        $name = trim((string) $data['name']);
        $existing = $this->findByName($lockedTrainee, $name);

        if ($existing !== null) {
            $this->assertSameMetric($existing, $data['metric_type'] ?? null, "{$errorKey}.metric_type");
            if ($existing->archived_at !== null) {
                $this->assertActiveQuota($lockedTrainee, "{$errorKey}.name");
                $existing->forceFill(['archived_at' => null])->save();
            }

            return $existing;
        }

        $exercise = $this->insert($lockedTrainee, $name, $this->metric($data['metric_type'] ?? null), null, null, "{$errorKey}.name");
        $this->auditLogger->log($lockedTrainee, AuditAction::CUSTOM_EXERCISE_CREATED->value, $exercise, [
            'metric_type' => $exercise->metric_type->value,
            'via' => 'program',
        ]);

        return $exercise;
    }

    /**
     * Every id must be a public library exercise or one of the trainee's own custom exercises. A retired
     * custom exercise is accepted only while the program being updated already contains it.
     *
     * @param  list<int|string>  $exerciseIds
     */
    public function assertAvailableForProgram(User $trainee, array $exerciseIds, ?WorkoutProgram $program = null): void
    {
        $unique = array_values(array_unique(array_map('intval', $exerciseIds)));

        $keep = $program === null ? [] : WorkoutDayExercise::query()
            ->whereIn('workout_program_day_id', $program->days()->select('workout_program_days.id'))
            ->pluck('exercise_id')->map(fn ($id) => (int) $id)->all();

        $query = Exercise::query()->whereIn('id', $unique)->where(function (Builder $q) use ($trainee, $keep) {
            $q->where('is_public', true)
                ->orWhere(fn (Builder $own) => $own->customOf($trainee->id)->where(fn (Builder $a) => $a->whereNull('archived_at')->orWhereIn('id', $keep)));
        });

        // Hold a shared lock so a custom exercise cannot be retired/deleted between this check and the insert.
        if (DB::transactionLevel() > 0) {
            $query->sharedLock();
        }

        // Row-locked check: PostgreSQL forbids FOR SHARE with an aggregate, so the ids are fetched (locking them) and counted in PHP.
        // @phpstan-ignore larastan.noUnnecessaryCollectionCall
        if ($query->pluck('id')->count() !== count($unique)) {
            throw ValidationException::withMessages([
                'days' => __('One or more exercises are not available to you.'),
            ]);
        }
    }

    private function lockTrainee(User $trainee): User
    {
        $locked = User::query()->lockForUpdate()->findOrFail($trainee->id);

        abort_unless($locked->isTrainee(), 403);

        return $locked;
    }

    private function metric(mixed $value): ExerciseMetricType
    {
        if ($value instanceof ExerciseMetricType) {
            return $value;
        }

        return ExerciseMetricType::tryFrom((string) ($value ?? '')) ?? ExerciseMetricType::WEIGHT_REPS;
    }

    private function assertSameMetric(Exercise $existing, mixed $requested, string $errorKey): void
    {
        if ($requested !== null && $this->metric($requested) !== $existing->metric_type) {
            throw ValidationException::withMessages([
                $errorKey => __('You already have an exercise with this name and a different metric type.'),
            ]);
        }
    }

    private function findByName(User $trainee, string $name): ?Exercise
    {
        // Same expression as the PostgreSQL index exercises_private_owner_name_index (btrim does not exist on SQLite).
        $expression = DB::getDriverName() === 'pgsql' ? 'lower(btrim(name))' : 'lower(trim(name))';

        return Exercise::query()->customOf($trainee->id)
            ->whereRaw("{$expression} = ?", [mb_strtolower(trim($name))])
            ->orderBy('id')
            ->first();
    }

    /** Owner-scoped lookup: a missing id and someone else's id are indistinguishable (404). */
    private function findOwnedActive(User $trainee, int $id, bool $lock = false): Exercise
    {
        $query = Exercise::query()->customOf($trainee->id)->whereNull('archived_at');

        return ($lock ? $query->lockForUpdate() : $query)->findOrFail($id);
    }

    /** Creating a row and restoring a retired one both add an active exercise. */
    private function assertActiveQuota(User $trainee, string $errorKey): void
    {
        if (Exercise::query()->customOf($trainee->id)->whereNull('archived_at')->count() >= self::MAX_ACTIVE) {
            throw ValidationException::withMessages([
                $errorKey => __('You can have at most :max custom exercises. Delete one first.', ['max' => self::MAX_ACTIVE]),
            ]);
        }
    }

    private function insert(User $trainee, string $name, ExerciseMetricType $metric, ?string $equipment, ?string $notes, string $errorKey): Exercise
    {
        $this->assertActiveQuota($trainee, $errorKey);

        if (Exercise::query()->customOf($trainee->id)->count() >= self::MAX_TOTAL) {
            throw ValidationException::withMessages([
                $errorKey => __('You can have at most :max custom exercises. Delete one first.', ['max' => self::MAX_ACTIVE]),
            ]);
        }

        return Exercise::create([
            'created_by' => $trainee->id,
            'name' => $name,
            'muscle_group' => self::MUSCLE_GROUP,
            'equipment' => $equipment,
            'metric_type' => $metric,
            'instructions' => $notes,
            'is_public' => false,
        ]);
    }
}
