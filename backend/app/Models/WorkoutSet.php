<?php

namespace App\Models;

use App\Enums\Enums\ExerciseMetricType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkoutSet extends Model
{
    use HasFactory;

    protected $fillable = [
        'workout_session_id',
        'exercise_id',
        'set_number',
        'metric_type',
        'weight_kg',
        'added_load_kg',
        'reps',
        'duration_seconds',
        'distance_km',
        'is_completed',
    ];

    protected function casts(): array
    {
        return [
            'set_number' => 'integer',
            'metric_type' => ExerciseMetricType::class,
            'weight_kg' => 'decimal:2',
            'added_load_kg' => 'decimal:2',
            'duration_seconds' => 'integer',
            'distance_km' => 'decimal:2',
            'reps' => 'integer',
            'is_completed' => 'boolean',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(WorkoutSession::class, 'workout_session_id');
    }

    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class);
    }
}
