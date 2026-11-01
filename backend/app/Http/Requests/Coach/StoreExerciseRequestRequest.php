<?php

namespace App\Http\Requests\Coach;

use App\Enums\Enums\ExerciseEquipment;
use App\Enums\Enums\ExerciseMuscleGroup;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreExerciseRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isCoach();
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'muscle_group' => ['required', Rule::enum(ExerciseMuscleGroup::class)],
            'equipment' => ['nullable', Rule::enum(ExerciseEquipment::class)],
            'instructions' => ['nullable', 'string', 'max:5000'],
            'justification' => ['nullable', 'string', 'max:1000'],

            'id' => ['prohibited'],
            'status' => ['prohibited'],
            'requested_by' => ['prohibited'],
            'user_id' => ['prohibited'],
            'reviewed_by' => ['prohibited'],
            'reviewed_at' => ['prohibited'],
            'rejection_reason' => ['prohibited'],
            'approved_exercise_id' => ['prohibited'],
            'is_public' => ['prohibited'],
            'created_by' => ['prohibited'],
        ];
    }
}
