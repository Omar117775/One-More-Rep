<?php

namespace App\Http\Requests\Admin;

use App\Enums\Enums\ExerciseEquipment;
use App\Enums\Enums\ExerciseMetricType;
use App\Enums\Enums\ExerciseMuscleGroup;
use App\Models\Exercise;
use App\Support\Catalog\ExerciseDetailRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateExerciseRequest extends FormRequest
{
    public function authorize(): bool
    {
        if (! $this->user()?->isSuperAdmin()) {
            return false;
        }

        // A trainee's private exercise is a 404 before any validation error can reveal it exists.
        $target = $this->route('exercise') ?? $this->route('id');
        $id = $target instanceof Exercise ? $target->id : (int) $target;
        abort_if($id > 0 && Exercise::query()->whereKey($id)->traineePrivate()->exists(), 404);

        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(ExerciseDetailRules::normalise($this->all()));
    }

    public function rules(): array
    {
        return [
            ...ExerciseDetailRules::rules(),
            ...ExerciseDetailRules::arabicRules(),
            'name' => ['sometimes', 'string', 'min:2', 'max:120'],
            'muscle_group' => ['sometimes', Rule::enum(ExerciseMuscleGroup::class)],
            'equipment' => ['sometimes', 'nullable', Rule::enum(ExerciseEquipment::class)],
            'metric_type' => ['sometimes', Rule::enum(ExerciseMetricType::class)],
            'instructions' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'is_public' => ['sometimes', 'boolean'],

            'created_by' => ['prohibited'],
            'user_id' => ['prohibited'],
            'id' => ['prohibited'],
        ];
    }
}
