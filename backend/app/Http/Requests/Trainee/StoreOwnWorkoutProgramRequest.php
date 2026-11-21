<?php

namespace App\Http\Requests\Trainee;

use App\Http\Requests\Coach\StoreWorkoutProgramRequest;
use App\Models\WorkoutProgram;
use Illuminate\Validation\Validator;

/**
 * Same payload and metric validation as the coach request, plus manual exercises (`custom_exercise`),
 * notes and `target_reps`. Any trainee may author own programs, with 0, 1 or 2 coaches (owner decision
 * 2026-11-02 withdrew I-8).
 */
class StoreOwnWorkoutProgramRequest extends StoreWorkoutProgramRequest
{
    use OwnProgramExerciseRules;

    public function authorize(): bool
    {
        return (bool) $this->user()?->can('createOwn', WorkoutProgram::class);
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
