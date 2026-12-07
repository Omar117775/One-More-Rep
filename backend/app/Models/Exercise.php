<?php

namespace App\Models;

use App\Enums\Enums\ExerciseContentStatus;
use App\Enums\Enums\ExerciseDifficulty;
use App\Enums\Enums\ExerciseMetricType;
use App\Support\Text\ExerciseAliases;
use App\Support\Text\FoodTextNormalizer;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Exercise extends Model
{
    use HasFactory;

    /** Public-assets disk for exercise images (run `php artisan storage:link` once per environment). */
    public const IMAGE_DISK = 'public';

    protected $fillable = [
        'created_by',
        'name',
        'muscle_group',
        'equipment',
        'metric_type',
        'instructions',
        'is_public',
        'description',
        'primary_muscles',
        'secondary_muscles',
        'difficulty',
        'common_mistakes',
        'safety_notes',
        'image_path',
        'image_credit',
        'video_url',
        'name_ar',
        'description_ar',
        'instructions_ar',
        'common_mistakes_ar',
        'safety_notes_ar',
    ];

    // content_status, content_reviewed_by and content_reviewed_at are deliberately not mass assignable:
    // only ExerciseService (review action) and the draft importer set them. The same holds for the Arabic review
    // state (content_ar_*) and name_ar_normalized, which is derived from name_ar on every save.

    protected function casts(): array
    {
        return [
            'is_public' => 'boolean',
            'metric_type' => ExerciseMetricType::class,
            'difficulty' => ExerciseDifficulty::class,
            'content_status' => ExerciseContentStatus::class,
            'primary_muscles' => 'array',
            'secondary_muscles' => 'array',
            'common_mistakes' => 'array',
            'safety_notes' => 'array',
            'content_reviewed_at' => 'datetime',
            'common_mistakes_ar' => 'array',
            'safety_notes_ar' => 'array',
            'aliases' => 'array',
            'aliases_ar' => 'array',
            'content_ar_reviewed_at' => 'datetime',
            // Not mass assignable: only CustomExerciseService retires a custom exercise.
            'archived_at' => 'datetime',
        ];
    }

    /** Private exercises created by this user (a trainee's custom exercises). */
    protected static function booted(): void
    {
        // Storage and search share one normalizer, so an Arabic query matches whatever spelling variant was typed.
        static::saving(function (Exercise $exercise): void {
            if ($exercise->isDirty('name_ar')) {
                $normalized = FoodTextNormalizer::normalize($exercise->name_ar);
                $exercise->name_ar_normalized = $normalized === '' ? null : $normalized;
            }

            // aliases / aliases_ar / aliases_search are not mass assignable (set by the catalog importer only);
            // the search text is always rebuilt from the cleaned arrays.
            if ($exercise->isDirty(['aliases', 'aliases_ar'])) {
                $aliases = ExerciseAliases::clean($exercise->aliases);
                $aliasesAr = ExerciseAliases::clean($exercise->aliases_ar);
                $exercise->aliases = $aliases === [] ? null : $aliases;
                $exercise->aliases_ar = $aliasesAr === [] ? null : $aliasesAr;
                $exercise->aliases_search = ExerciseAliases::searchText($aliases, $aliasesAr);
            }
        });
    }

    public function scopeCustomOf($query, int $userId)
    {
        return $query->where($this->getTable().'.created_by', $userId)->where($this->getTable().'.is_public', false);
    }

    /**
     * Private exercises whose creator currently has the trainee role. The admin library never lists,
     * edits, reviews, deletes or publishes these (they belong to the trainee alone).
     */
    public function scopeTraineePrivate($query)
    {
        return $query->where('exercises.is_public', false)
            ->whereNotNull('exercises.created_by')
            ->whereExists(self::creatorIsTrainee());
    }

    public function scopeNotTraineePrivate($query)
    {
        return $query->where(function ($outer) {
            $outer->where('exercises.is_public', true)
                ->orWhereNull('exercises.created_by')
                ->orWhereNotExists(self::creatorIsTrainee());
        });
    }

    private static function creatorIsTrainee(): \Closure
    {
        return fn ($sub) => $sub->selectRaw('1')
            ->from('user_roles')
            ->join('roles', 'roles.id', '=', 'user_roles.role_id')
            ->whereColumn('user_roles.user_id', 'exercises.created_by')
            ->where('roles.name', 'trainee');
    }

    public function contentReviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'content_reviewed_by');
    }

    public function imageUrl(): ?string
    {
        return $this->image_path === null ? null : Storage::disk(self::IMAGE_DISK)->url($this->image_path);
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(ExerciseCategory::class, 'exercise_category_exercise')->withTimestamps();
    }

    public function dayExercises(): HasMany
    {
        return $this->hasMany(WorkoutDayExercise::class);
    }

    public function workoutSets(): HasMany
    {
        return $this->hasMany(WorkoutSet::class);
    }
}
