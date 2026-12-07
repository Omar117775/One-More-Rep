<?php

namespace App\Services\Training;

use App\Enums\Enums\AuditAction;
use App\Enums\Enums\ExerciseContentStatus;
use App\Enums\Enums\WorkoutAssignmentStatus;
use App\Models\Exercise;
use App\Models\ExerciseRequest;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Subscriptions\SubscriptionService;
use App\Support\Database\LikeEscaper;
use App\Support\Media\ImageMetadataStripper;
use App\Support\Text\FoodTextNormalizer;
use App\Support\Uploads;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ExerciseService
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * @param  bool  $includeCustom  also list the trainee's own active custom exercises (never anyone else's)
     */
    public function visibleTo(User $user, bool $includeCustom = false): Builder
    {
        $query = Exercise::query();

        if ($user->isCoach()) {
            return $query->where(function (Builder $query) use ($user) {
                $query->where('is_public', true)
                    ->orWhere('created_by', $user->id);
            });
        }

        if ($user->isTrainee()) {
            return $query->where(function (Builder $query) use ($user, $includeCustom) {
                $query->where('is_public', true)
                    ->when($includeCustom, fn (Builder $q) => $q->orWhere(fn (Builder $own) => $own->customOf($user->id)->whereNull('archived_at')))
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
     * @param  array{is_public?: bool, muscle_group?: string, category?: string, search?: string|null, content_status?: string, missing_image?: bool}  $filters
     */
    public function adminQuery(array $filters): Builder
    {
        return Exercise::query()
            ->notTraineePrivate()
            ->when(array_key_exists('is_public', $filters), fn (Builder $q) => $q->where('is_public', (bool) $filters['is_public']))
            ->when(isset($filters['muscle_group']), fn (Builder $q) => $q->where('muscle_group', $filters['muscle_group']))
            ->when(isset($filters['category']), fn (Builder $q) => $q->whereHas('categories', fn (Builder $c) => $c->where('slug', $filters['category'])))
            ->when(isset($filters['search']) && $filters['search'] !== '', fn (Builder $q) => self::whereNameMatches($q, (string) $filters['search']))
            ->when(isset($filters['content_status']), fn (Builder $q) => $q->where('content_status', $filters['content_status']))
            ->when(! empty($filters['missing_image']), fn (Builder $q) => $q->whereNull('image_path'))
            ->with('categories')
            ->orderBy('name')
            ->orderBy('id');
    }

    /**
     * Name search in either language: the English name as typed (case-insensitive), or the Arabic name through the
     * shared normalizer (hamza, ta marbuta and diacritic variants all match).
     */
    public static function whereNameMatches(Builder $query, string $term): Builder
    {
        $arabic = FoodTextNormalizer::normalize($term);

        return $query->where(function (Builder $group) use ($term, $arabic) {
            LikeEscaper::whereContains($group, ['name'], $term);
            // aliases_search holds lowercased English aliases and normalized Arabic aliases (see ExerciseAliases).
            $group->orWhereRaw("LOWER(aliases_search) LIKE ? ESCAPE '\\'", [LikeEscaper::contains($term)]);
            if ($arabic !== '') {
                $group->orWhereRaw("name_ar_normalized LIKE ? ESCAPE '\\'", ['%'.LikeEscaper::escape($arabic).'%']);
                $group->orWhereRaw("aliases_search LIKE ? ESCAPE '\\'", ['%'.LikeEscaper::escape($arabic).'%']);
            }
        });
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
                $field => __('An approved exercise with this name already exists.'),
            ]);
        }
    }

    private static function auditValue(mixed $value): mixed
    {
        return $value instanceof \BackedEnum ? $value->value : $value;
    }

    /** Detail fields an admin may write (image and review state are handled separately). */
    private const DETAIL_FIELDS = ['description', 'primary_muscles', 'secondary_muscles', 'difficulty', 'common_mistakes', 'safety_notes', 'image_credit', 'video_url'];

    /** Arabic content an admin may write; it has its own review state (content_ar_*). */
    private const ARABIC_FIELDS = ['name_ar', 'description_ar', 'instructions_ar', 'common_mistakes_ar', 'safety_notes_ar'];

    /** Free-text fields: audited as "changed" without copying the content. */
    private const FREE_TEXT_FIELDS = ['instructions', 'description', 'common_mistakes', 'safety_notes', 'description_ar', 'instructions_ar', 'common_mistakes_ar', 'safety_notes_ar'];

    /** @return array<string, mixed> */
    private function detailAttributes(array $data): array
    {
        $detail = Arr::only($data, self::DETAIL_FIELDS);
        foreach (['primary_muscles', 'secondary_muscles', 'common_mistakes', 'safety_notes'] as $key) {
            if (array_key_exists($key, $detail) && $detail[$key] === []) {
                $detail[$key] = null;
            }
        }

        foreach (Arr::only($data, self::ARABIC_FIELDS) as $key => $value) {
            $detail[$key] = $value === [] ? null : $value;
        }

        return $detail;
    }

    /**
     * Arabic text written by an admin is a draft until an Arabic review: new Arabic content starts as draft, and a
     * change to reviewed Arabic content sends it back to draft. English review state is never touched here.
     */
    private function applyArabicReviewState(Exercise $exercise): bool
    {
        if (array_intersect(array_keys($exercise->getDirty()), self::ARABIC_FIELDS) === []) {
            return false;
        }
        $hasArabic = collect(self::ARABIC_FIELDS)->contains(fn ($field) => ! in_array($exercise->getAttribute($field), [null, '', []], true));
        if (! $hasArabic) {
            $exercise->forceFill(['content_ar_status' => null, 'content_ar_reviewed_by' => null, 'content_ar_reviewed_at' => null]);

            return $exercise->getOriginal('content_ar_status') === 'reviewed';
        }
        $wasReviewed = $exercise->getOriginal('content_ar_status') === 'reviewed';
        $exercise->forceFill(['content_ar_status' => 'draft', 'content_ar_reviewed_by' => null, 'content_ar_reviewed_at' => null]);

        return $wasReviewed;
    }

    private function storeImage(UploadedFile $file): string
    {
        // Ephemeral hosting (Render free): a stored file would vanish at the next spin-down or redeploy while the
        // database kept pointing at it, so refuse explicitly (config uploads.enabled). Runs before any write.
        if (! Uploads::enabled()) {
            throw ValidationException::withMessages(['image' => __('Image uploads are temporarily disabled on this server.')]);
        }

        // Re-write the bytes without EXIF/GPS/XMP/IPTC metadata; the extension comes from the
        // content, never from the client file name.
        try {
            [$bytes, $extension] = ImageMetadataStripper::strip((string) file_get_contents($file->getRealPath()));
        } catch (\InvalidArgumentException) {
            throw ValidationException::withMessages(['image' => __('The image could not be processed.')]);
        }

        $path = 'exercises/'.Str::random(40).'.'.$extension;
        if (! Storage::disk(Exercise::IMAGE_DISK)->put($path, $bytes)) {
            throw ValidationException::withMessages(['image' => __('The image could not be stored.')]);
        }

        return $path;
    }

    /** First key of the two-key advisory lock, reserved for public exercise names. */
    public const PUBLIC_NAME_LOCK_SPACE = 41001;

    public function create(User $admin, array $data): Exercise
    {
        $newImage = ($data['image'] ?? null) instanceof UploadedFile ? $this->storeImage($data['image']) : null;

        try {
            return $this->createInTransaction($admin, $data, $newImage);
        } catch (\Throwable $e) {
            if ($newImage !== null) {
                Storage::disk(Exercise::IMAGE_DISK)->delete($newImage);
            }

            throw $e;
        }
    }

    private function createInTransaction(User $admin, array $data, ?string $newImage): Exercise
    {
        return DB::transaction(function () use ($admin, $data, $newImage) {
            self::lockPublicName((string) ($data['name'] ?? ''));
            self::assertPublicNameAvailable((string) ($data['name'] ?? ''));

            $exercise = new Exercise([
                ...Arr::only($data, ['name', 'muscle_group', 'equipment', 'metric_type', 'instructions']),
                ...$this->detailAttributes($data),
                'image_path' => $newImage,
                'created_by' => $admin->id,
                'is_public' => true,
            ]);
            $this->applyArabicReviewState($exercise);
            $exercise->save();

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
        $newImage = ($data['image'] ?? null) instanceof UploadedFile ? $this->storeImage($data['image']) : null;

        try {
            [$updated, $oldImage] = $this->updateInTransaction($admin, $exercise, $data, $newImage);
        } catch (\Throwable $e) {
            if ($newImage !== null) {
                Storage::disk(Exercise::IMAGE_DISK)->delete($newImage);
            }

            throw $e;
        }

        if ($newImage !== null && $oldImage !== null && $oldImage !== $newImage) {
            Storage::disk(Exercise::IMAGE_DISK)->delete($oldImage);
        }

        return $updated;
    }

    /** @return array{0: Exercise, 1: string|null} the updated exercise and the replaced image path */
    private function updateInTransaction(User $admin, Exercise $exercise, array $data, ?string $newImage): array
    {
        return DB::transaction(function () use ($admin, $exercise, $data, $newImage) {
            $locked = Exercise::query()->lockForUpdate()->findOrFail($exercise->id);
            $oldImage = $locked->image_path;
            $fields = [
                ...Arr::only($data, ['name', 'muscle_group', 'equipment', 'metric_type', 'instructions', 'is_public']),
                ...$this->detailAttributes($data),
            ];
            if ($newImage !== null) {
                $fields['image_path'] = $newImage;
            }

            $locked->fill($fields);

            // Historical sets snapshot the metric type; changing it afterwards would misinterpret them.
            if ($locked->isDirty('metric_type') && ($locked->workoutSets()->exists() || $locked->dayExercises()->exists())) {
                throw ValidationException::withMessages([
                    'metric_type' => __('The metric type cannot be changed once workout sets have been logged for this exercise.'),
                ]);
            }

            // A rename of a public exercise, or re-publishing one, must not duplicate a public name.
            if ($locked->is_public && ($locked->isDirty('name') || $locked->isDirty('is_public'))) {
                self::lockPublicName((string) $locked->name);
                self::assertPublicNameAvailable((string) $locked->name, 'name', $locked->id);
            }

            $dirty = array_keys($locked->getDirty());
            if ($dirty === []) {
                return [$locked, null];
            }

            // Reviewed content that changes is no longer reviewed: back to draft until re-reviewed.
            $resetReview = $locked->content_status === ExerciseContentStatus::REVIEWED
                && array_intersect($dirty, [...self::DETAIL_FIELDS, 'instructions', 'image_path']) !== [];
            if ($resetReview) {
                $locked->forceFill([
                    'content_status' => ExerciseContentStatus::DRAFT,
                    'content_reviewed_by' => null,
                    'content_reviewed_at' => null,
                ]);
            }

            $arabicResetReview = $this->applyArabicReviewState($locked);

            // Record old/new values for short fields; instructions only as "changed" (free text).
            $changes = [];
            foreach ($dirty as $field) {
                $changes[$field] = in_array($field, self::FREE_TEXT_FIELDS, true)
                    ? 'changed'
                    : ['from' => self::auditValue($locked->getOriginal($field)), 'to' => self::auditValue($locked->getAttribute($field))];
            }

            $locked->save();

            $this->auditLogger->log($admin, AuditAction::EXERCISE_UPDATED->value, $locked, [
                'fields' => $dirty,
                'changes' => $changes,
                'content_reset_to_draft' => $resetReview,
                'content_ar_reset_to_draft' => $arabicResetReview,
                'is_public' => $locked->is_public,
            ]);

            return [$locked->fresh(), $oldImage];
        });
    }

    /**
     * Record that an admin has reviewed the exercise detail content. Only this admin action moves
     * content out of draft; the importer never does.
     */
    public function markReviewed(User $admin, Exercise $exercise): Exercise
    {
        return DB::transaction(function () use ($admin, $exercise) {
            $locked = Exercise::query()->lockForUpdate()->findOrFail($exercise->id);

            if ($locked->description === null || $locked->primary_muscles === null || $locked->difficulty === null) {
                throw ValidationException::withMessages([
                    'content' => __('Add a description, primary muscles and difficulty before marking the content as reviewed.'),
                ]);
            }

            $locked->forceFill([
                'content_status' => ExerciseContentStatus::REVIEWED,
                'content_reviewed_by' => $admin->id,
                'content_reviewed_at' => now(),
            ])->save();

            $this->auditLogger->log($admin, AuditAction::EXERCISE_CONTENT_REVIEWED->value, $locked, [
                'content_status' => ExerciseContentStatus::REVIEWED->value,
            ]);

            return $locked->fresh();
        });
    }

    /** Record an admin review of the Arabic text only; the English review state is independent. */
    public function markArabicReviewed(User $admin, Exercise $exercise): Exercise
    {
        return DB::transaction(function () use ($admin, $exercise) {
            $locked = Exercise::query()->lockForUpdate()->findOrFail($exercise->id);

            if (blank($locked->name_ar) || (blank($locked->description_ar) && blank($locked->instructions_ar))) {
                throw ValidationException::withMessages([
                    'content_ar' => __('Add an Arabic name and an Arabic description or instructions before marking the Arabic content as reviewed.'),
                ]);
            }

            $locked->forceFill([
                'content_ar_status' => 'reviewed',
                'content_ar_reviewed_by' => $admin->id,
                'content_ar_reviewed_at' => now(),
            ])->save();

            $this->auditLogger->log($admin, AuditAction::EXERCISE_ARABIC_CONTENT_REVIEWED->value, $locked, [
                'content_ar_status' => 'reviewed',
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
                    'exercise' => __('This exercise was created from an approved coach request and cannot be deleted. Unpublish it instead.'),
                ]);
            }

            if ($locked->dayExercises()->exists() || $locked->workoutSets()->exists()) {
                throw ValidationException::withMessages([
                    'exercise' => __('This exercise is referenced by workout programs or sessions and cannot be deleted. Unpublish it instead.'),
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
                    'exercise' => __('This exercise is referenced by workout programs or sessions and cannot be deleted. Unpublish it instead.'),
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

        // Row-locked check: PostgreSQL forbids FOR SHARE with an aggregate, so the ids are fetched (locking them) and counted in PHP.
        // @phpstan-ignore larastan.noUnnecessaryCollectionCall
        $available = $query->pluck('id')->count();

        if ($available !== count($uniqueIds)) {
            throw ValidationException::withMessages([
                'days' => __('One or more exercises are not approved library exercises.'),
            ]);
        }
    }
}
