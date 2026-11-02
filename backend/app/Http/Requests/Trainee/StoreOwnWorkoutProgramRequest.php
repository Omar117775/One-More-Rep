<?php

namespace App\Http\Requests\Trainee;

use App\Exceptions\CoachManagedTraineeException;
use App\Http\Requests\Coach\StoreWorkoutProgramRequest;
use App\Models\WorkoutProgram;

/**
 * Same payload and metric validation as the coach request. A trainee with an active coach gets
 * 403 (PRODUCT_DECISIONS_R1 #2); the service re-checks under a row lock.
 */
class StoreOwnWorkoutProgramRequest extends StoreWorkoutProgramRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user?->isTrainee() && $user->hasActivePrimaryCoach()) {
            throw new CoachManagedTraineeException;
        }

        return (bool) $user?->can('createOwn', WorkoutProgram::class);
    }
}
