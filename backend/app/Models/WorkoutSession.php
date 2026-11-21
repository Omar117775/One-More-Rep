<?php

namespace App\Models;

use App\Models\Concerns\RecordsSoftDeleter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class WorkoutSession extends Model
{
    use HasFactory, RecordsSoftDeleter, SoftDeletes;

    protected $fillable = [
        'workout_assignment_id',
        'trainee_id',
        'client_session_id',
        'started_at',
        'completed_at',
        'notes',
        'program_name_snapshot',
    ];

    protected static function booted(): void
    {
        static::creating(function (WorkoutSession $session): void {
            if ($session->program_name_snapshot === null && $session->workout_assignment_id !== null) {
                $session->program_name_snapshot = WorkoutProgram::query()
                    ->whereIn('id', WorkoutAssignment::query()->whereKey($session->workout_assignment_id)->select('workout_program_id'))
                    ->value('name');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(WorkoutAssignment::class, 'workout_assignment_id');
    }

    public function trainee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'trainee_id');
    }

    public function sets(): HasMany
    {
        return $this->hasMany(WorkoutSet::class)->orderBy('exercise_id')->orderBy('set_number');
    }

    /** Sessions logged against a program authored by this coach. Personal/free-form sessions never match. */
    public function scopeOfCoachPrograms(Builder $query, int $coachId): Builder
    {
        return $query->whereHas('assignment.program', fn ($program) => $program->ownedByCoach($coachId));
    }

    public function belongsToCoachProgram(int $coachId): bool
    {
        return static::query()->whereKey($this->getKey())->ofCoachPrograms($coachId)->exists();
    }
}
