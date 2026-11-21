<?php

namespace App\Models;

use App\Enums\Enums\PersonalRecordType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PersonalRecord extends Model
{
    protected $fillable = [
        'trainee_id',
        'exercise_id',
        'record_type',
        'value',
        'reps',
        'workout_session_id',
        'workout_set_id',
        'achieved_at',
    ];

    protected function casts(): array
    {
        return [
            'record_type' => PersonalRecordType::class,
            'value' => 'decimal:2',
            'reps' => 'integer',
            'achieved_at' => 'datetime',
        ];
    }

    public function trainee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'trainee_id');
    }

    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class);
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(WorkoutSession::class, 'workout_session_id');
    }

    public function set(): BelongsTo
    {
        return $this->belongsTo(WorkoutSet::class, 'workout_set_id');
    }

    /** Records set in a session of a program authored by this coach. */
    public function scopeOfCoachPrograms(Builder $query, int $coachId): Builder
    {
        return $query->whereHas('session.assignment.program', fn ($program) => $program->ownedByCoach($coachId));
    }

    public function belongsToCoachProgram(int $coachId): bool
    {
        return static::query()->whereKey($this->getKey())->ofCoachPrograms($coachId)->exists();
    }
}
