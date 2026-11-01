<?php

namespace App\Models;

use App\Enums\Enums\ExerciseRequestStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExerciseRequest extends Model
{
    /**
     * Only coach-supplied content is mass assignable. Status, requester, reviewer and
     * approved_exercise_id are set explicitly by ExerciseRequestService.
     */
    protected $fillable = [
        'name',
        'muscle_group',
        'equipment',
        'instructions',
        'justification',
    ];

    protected function casts(): array
    {
        return [
            'status' => ExerciseRequestStatus::class,
            'reviewed_at' => 'datetime',
        ];
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function approvedExercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class, 'approved_exercise_id');
    }
}
