<?php

namespace App\Services\Training;

use App\Enums\Enums\AuditAction;
use App\Enums\Enums\WorkoutAssignmentStatus;
use App\Models\Exercise;
use App\Models\ExerciseRequest;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Subscriptions\SubscriptionService;
use App\Support\Database\LikeEscaper;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ExerciseService
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function visibleTo(User $user): Builder
    {
        $query = Exercise::query();

        if ($user->isCoach()) {
            return $query->where(function (Builder $query) use ($user) {
                $query->where('is_public', true)
                    ->orWhere('created_by', $user->id);
            });
        }

        if ($user->isTrainee()) {
            return $query->where(function (Builder $query) use ($user) {
                $query->where('is_public', true)
                    ->orWhereHas('dayExercises.day.program', function (Builder $query) use ($user) {
                        $query->where('owner_type', 'coach')->whereHas('assignments', function (Builder $assignmentQuery) use ($user) {
                            $assignmentQuery->where('trainee_id', $user->id)
                                ->where('status', WorkoutAssignmentStatus::ACTIVE);
                            app(SubscriptionService::class)->applyTraineeVisibility($assignmentQuery, $user);
                        })->whereHas('coach.activeCoachingRelationships', function (Builder $relationshipQuery) use ($user) {
                            $relationshipQuery->where('trainee_id', $user->id);
                        });
                    });
            });
        }

        return $query->whereRaw('1 = 0');
    }

    /**
     * Super admin library listing (approved and unpublished).
     *
     * @param  array{is_public?: bool, muscle_group?: string, category?: string, search?: string|null}  $filters
     */
    public function adminQuery(array $filters): Builder
    {
        return Exercise::query()
            ->when(array_key_exists('is_public', $filters), fn (Builder $q) => $q->where('is_public', (bool) $filters['is_public']))
            ->when(isset($filters['muscle_group']), fn (Builder $q) => $q->where('muscle_group', $filters['muscle_group']))
            ->when(isset($filters['category']), fn (Builder $q) => $q->whereHas('categories', fn (Builder $c) => $c->where('slug', $filters['category'])))
            ->when(isset($filters['search']) && $filters['search'] !== '', fn (Builder $q) => LikeEscaper::whereContains($q, ['name'], (string) $filters['search']))
            ->with('categories')
            ->orderBy('name')
            ->orderBy('id');
    }

    /**
     * Serialise writes of a public exercise name for the rest of the current transaction, so a
     * duplicate check followed by an insert cannot interleave with another one for the same name.
     * PostgreSQL only (transaction-scoped advisory lock); SQLite already serialises writers.
     * There is no unique index on exercises(lower(name)) yet — see docs/EXECUTION_STATE.md.
     */
    public static function lockPublicName(string $name): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::select('SELECT pg_advisory_xact_lock(?, hashtext(lower(?)))', [self::PUBLIC_NAME_LOCK_SPACE, trim($name)]);
        }
    }

    /**
     * Reject a name already used by another public exercise (case-insensitive). Call after
     * lockPublicName() inside the same transaction.
     */
    public static function assertPublicNameAvailable(string $name, string $field = 'name', ?int $ignoreId = null): void
    {
        $exists = Exercise::query()
            ->where('is_public', true)
            ->whereRaw('lower(name) = ?', [mb_strtolower(trim($name))])
            ->when($ignoreId !== null, fn (Builder $q) => $q->whereKeyNot($ignoreId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                $field => 'An approved exercise with this name already exists.',
            ]);
        }
    }

    private static function auditValue(mixed $value): mixed
    {
        return $value instanceof \BackedEnum ? $value->value : $value;
    }

    /** First key of the two-key advisory lock, reserved for public exercise names. */
    public const PUBLIC_NAME_LOCK_SPACE = 41001;

    public function create(User $admin, array $data): Exercise
    {
        return DB::transaction(function () use ($admin, $data) {
            self::lockPublicName((string) ($data['name'] ?? ''));
            self::assertPublicNameAvailable((string) ($data['name'] ?? ''));

            $exercise = Exercise::create([
                ...Arr::only($data, ['name', 'muscle_group', 'equipment', 'metric_type', 'instructions']),
                'created_by' => $admin->id,
                'is_public' => true,
            ]);

            $this->auditLogger->log($admin, AuditAction::EXERCISE_CREATED->value, $exercise, [
                'muscle_group' => $exercise->muscle_group,
                'equipment' => $exercise->equipment,
                'metric_type' => self::auditValue($exercise->fresh()->metric_type),
                'is_public' => true,
            ]);

            return $exercise->fresh();
        });
    }

    public function update(User $admin, Exercise $exercise, array $data): Exercise
    {
        return DB::transaction(function () use ($admin, $exercise, $data) {
            $locked = Exercise::query()->lockForUpdate()->findOrFail($exercise->id);
            $fields = Arr::only($data, ['name', 'muscle_group', 'equipment', 'metric_type', 'instructions', 'is_public']);

            $locked->fill($fields);

            // Historical sets snapshot the metric type; changing it afterwards would misinterpret them.
            if ($locked->isDirty('metric_type') && ($locked->workoutSets()->exists() || $locked->dayExercises()->exists())) {
                throw ValidationException::withMessages([
                    'metric_type' => 'The metric type cannot be changed once workout sets have been logged for this exercise.',
                ]);
            }

            // A rename of a public exercise, or re-publishing one, must not duplicate a public name.
            if ($locked->is_public && ($locked->isDirty('name') || $locked->isDirty('is_public'))) {
                self::lockPublicName((string) $locked->name);
                self::assertPublicNameAvailable((string) $locked->name, 'name', $locked->id);
            }

            $dirty = array_keys($locked->getDirty());
            if ($dirty === []) {
                return $locked;
            }

            // Record old/new values for short fields; instructions only as "changed" (free text).
            $changes = [];
            foreach ($dirty as $field) {
                $changes[$field] = $field === 'instructions'
                    ? 'changed'
                    : ['from' => self::auditValue($locked->getOriginal($field)), 'to' => self::auditValue($locked->getAttribute($field))];
            }

            $locked->save();

            $this->auditLogger->log($admin, AuditAction::EXERCISE_UPDATED->value, $locked, [
                'fields' => $dirty,
                'changes' => $changes,
                'is_public' => $locked->is_public,
            ]);

            return $locked->fresh();
        });
    }

    public function delete(User $admin, Exercise $exercise): void
    {
        DB::transaction(function () use ($admin, $exercise) {
            $locked = Exercise::query()->lockForUpdate()->findOrFail($exercise->id);

            if (ExerciseRequest::query()->where('approved_exercise_id', $locked->id)->exists()) {
                throw ValidationException::withMessages([
                    'exercise' => 'This exercise was created from an approved coach request and cannot be deleted. Unpublish it instead.',
                ]);
            }

            if ($locked->dayExercises()->exists() || $locked->workoutSets()->exists()) {
                throw ValidationException::withMessages([
                    'exercise' => 'This exercise is referenced by workout programs or sessions and cannot be deleted. Unpublish it instead.',
                ]);
            }

            try {
                $this->auditLogger->log($admin, AuditAction::EXERCISE_DELETED->value, $locked, [
                    'name' => $locked->name,
                ]);
                $locked->delete();
            } catch (QueryException $exception) {
                if (! self::isForeignKeyViolation($exception)) {
                    throw $exception;
                }

                throw ValidationException::withMessages([
                    'exercise' => 'This exercise is referenced by workout programs or sessions and cannot be deleted. Unpublish it instead.',
                ]);
            }
        });
    }

    /**
     * True only for a referential-integrity failure (a row still references the exercise).
     * PostgreSQL reports SQLSTATE 23503; SQLite reports 23000 with a FOREIGN KEY message.
     * Any other database error must surface unchanged rather than be misreported.
     */
    public static function isForeignKeyViolation(QueryException $exception): bool
    {
        $sqlState = (string) ($exception->errorInfo[0] ?? $exception->getCode());

        if ($sqlState === '23503') {
            return true;
        }

        return $sqlState === '23000'
            && str_contains(strtolower($exception->getMessage()), 'foreign key');
    }

    /**
     * @param  list<int>  $exerciseIds
     */
    public function assertExercisesAvailable(User $coach, array $exerciseIds): void
    {
        $uniqueIds = array_values(array_unique(array_map('intval', $exerciseIds)));
        $query = Exercise::query()->where('is_public', true)->whereIn('id', $uniqueIds);

        // Program writes call this inside a transaction: hold a shared lock so an exercise
        // cannot be unpublished between this check and the insert.
        if (DB::transactionLevel() > 0) {
            $query->sharedLock();
        }

        $available = $query->pluck('id')->count();

        if ($available !== count($uniqueIds)) {
            throw ValidationException::withMessages([
                'days' => 'One or more exercises are not approved library exercises.',
            ]);
        }
    }
}
