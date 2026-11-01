<?php

namespace App\Http\Requests\Admin;

use App\Enums\Enums\ExerciseEquipment;
use App\Enums\Enums\ExerciseMuscleGroup;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ApproveExerciseRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isSuperAdmin();
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'min:2', 'max:120'],
            'muscle_group' => ['sometimes', Rule::enum(ExerciseMuscleGroup::class)],
            'equipment' => ['sometimes', 'nullable', Rule::enum(ExerciseEquipment::class)],
            'instructions' => ['sometimes', 'nullable', 'string', 'max:5000'],

            'id' => ['prohibited'],
            'status' => ['prohibited'],
            'requested_by' => ['prohibited'],
            'reviewed_by' => ['prohibited'],
            'reviewed_at' => ['prohibited'],
            'approved_exercise_id' => ['prohibited'],
            'is_public' => ['prohibited'],
            'created_by' => ['prohibited'],
        ];
    }
}
