<?php

namespace App\Models;

use App\Enums\Enums\ScheduleEntryStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScheduleEntry extends Model
{
    protected $fillable = [
        'trainee_id',
        'workout_assignment_id',
        'workout_program_day_id',
        'scheduled_date',
        'status',
        'workout_session_id',
        'status_changed_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => ScheduleEntryStatus::class,
            'status_changed_at' => 'datetime',
        ];
    }

    public function trainee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'trainee_id');
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(WorkoutAssignment::class, 'workout_assignment_id');
    }

    public function day(): BelongsTo
    {
        return $this->belongsTo(WorkoutProgramDay::class, 'workout_program_day_id');
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(WorkoutSession::class, 'workout_session_id')->withTrashed();
    }
}
