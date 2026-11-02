<?php

namespace App\Http\Requests\Coach;

/** Web assignment form: the program travels as a field so the form works without JavaScript. */
class AssignProgramRequest extends StoreWorkoutAssignmentRequest
{
    public function rules(): array
    {
        return ['program_id' => ['required', 'integer', 'min:1']] + parent::rules();
    }
}
