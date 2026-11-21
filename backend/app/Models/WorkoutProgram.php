<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkoutProgram extends Model
{
    use HasFactory;

    public const OWNER_COACH = 'coach';

    public const OWNER_TRAINEE = 'trainee';

    /** How the program came to be: written by hand, or adopted from a Spartan AI plan (always trainee-owned). */
    public const ORIGIN_MANUAL = 'manual';

    public const ORIGIN_AI = 'ai';

    protected $attributes = [
        'owner_type' => self::OWNER_COACH,
        'origin' => self::ORIGIN_MANUAL,
    ];

    protected $fillable = [
        'owner_type',
        'coach_id',
        'trainee_owner_id',
        'origin',
        'name',
        'description',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /** Programs authored by this coach. Every coach-facing query must use this scope. */
    public function scopeOwnedByCoach(Builder $query, int $coachId): Builder
    {
        return $query->where($query->getModel()->getTable().'.owner_type', self::OWNER_COACH)
            ->where($query->getModel()->getTable().'.coach_id', $coachId);
    }

    /** Private programs owned by this trainee. */
    public function scopeOwnedByTrainee(Builder $query, int $traineeId): Builder
    {
        return $query->where($query->getModel()->getTable().'.owner_type', self::OWNER_TRAINEE)
            ->where($query->getModel()->getTable().'.trainee_owner_id', $traineeId);
    }

    public function isTraineeOwned(): bool
    {
        return $this->owner_type === self::OWNER_TRAINEE;
    }

    public function coach(): BelongsTo
    {
        return $this->belongsTo(User::class, 'coach_id');
    }

    public function days(): HasMany
    {
        return $this->hasMany(WorkoutProgramDay::class, 'workout_program_id')->orderBy('day_number');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(WorkoutAssignment::class, 'workout_program_id');
    }
}
