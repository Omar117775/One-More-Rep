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
        'exercise_name_snapshot',
        'performed_at',
        'notes',
    ];

    protected static function booted(): void
    {
        // Snapshot fields are filled for every creation path (services, factories, imports): the trainee and the
        // time come from the session, the name from the exercise as it is called right now.
        static::creating(function (WorkoutSet $set): void {
            // trainee_id is never client- or caller-supplied (not fillable): it is always the session's trainee.
            $session = WorkoutSession::withTrashed()->find($set->workout_session_id, ['id', 'trainee_id', 'started_at']);
            $set->trainee_id = $session?->trainee_id;
            $set->performed_at ??= $session?->started_at;

            if ($set->exercise_name_snapshot === null) {
                $set->exercise_name_snapshot = Exercise::query()->whereKey($set->exercise_id)->value('name');
            }
        });
    }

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
            'performed_at' => 'datetime',
            'revision_count' => 'integer',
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
