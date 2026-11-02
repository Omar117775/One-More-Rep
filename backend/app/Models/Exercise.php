<?php

namespace App\Models;

use App\Enums\Enums\ExerciseMetricType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Exercise extends Model
{
    use HasFactory;

    protected $fillable = [
        'created_by',
        'name',
        'muscle_group',
        'equipment',
        'metric_type',
        'instructions',
        'is_public',
    ];

    protected function casts(): array
    {
        return [
            'is_public' => 'boolean',
            'metric_type' => ExerciseMetricType::class,
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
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
