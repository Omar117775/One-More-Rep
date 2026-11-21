<?php

namespace App\Http\Requests\Trainee;

use App\Http\Requests\Coach\UpdateWorkoutProgramRequest;
use Illuminate\Validation\Validator;

class UpdateOwnWorkoutProgramRequest extends UpdateWorkoutProgramRequest
{
    use OwnProgramExerciseRules;

    public function authorize(): bool
    {
        return (bool) $this->user()?->isTrainee();
    }

    public function rules(): array
    {
        return [...parent::rules(), ...$this->ownExerciseRules()];
    }

    public function withValidator(Validator $validator): void
    {
        parent::withValidator($validator);
        $this->validateOwnExerciseSources($validator);
    }
}
