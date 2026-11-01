<?php

namespace App\Models;

use App\Enums\Enums\CardioActivityType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkoutDayCardioItem extends Model
{
    protected $fillable = [
        'workout_program_day_id',
        'sort_order',
        'activity_type',
        'target_duration_seconds',
        'target_distance_km',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'activity_type' => CardioActivityType::class,
            'target_duration_seconds' => 'integer',
            'target_distance_km' => 'decimal:2',
        ];
    }

    public function day(): BelongsTo
    {
        return $this->belongsTo(WorkoutProgramDay::class, 'workout_program_day_id');
    }
}
