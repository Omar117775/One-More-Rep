<?php

namespace App\Http\Requests\Trainee;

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
        return (bool) $this->user()?->can('createOwn', WorkoutProgram::class);
    }
}
