<?php

namespace App\Http\Requests\Trainee;

use App\Enums\Enums\ExerciseEquipment;
use App\Enums\Enums\ExerciseMetricType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCustomExerciseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isTrainee();
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'metric_type' => ['sometimes', 'nullable', Rule::enum(ExerciseMetricType::class)],
            'equipment' => ['sometimes', 'nullable', Rule::enum(ExerciseEquipment::class)],
            'notes' => ['sometimes', 'nullable', 'string', 'max:1000'],

            'created_by' => ['prohibited'],
            'is_public' => ['prohibited'],
            'muscle_group' => ['prohibited'],
            'id' => ['prohibited'],
        ];
    }
}
