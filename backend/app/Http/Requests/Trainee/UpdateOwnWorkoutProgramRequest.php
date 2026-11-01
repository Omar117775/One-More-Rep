<?php

namespace App\Http\Requests\Trainee;

use App\Http\Requests\Coach\UpdateWorkoutProgramRequest;

class UpdateOwnWorkoutProgramRequest extends UpdateWorkoutProgramRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isTrainee();
    }
}
