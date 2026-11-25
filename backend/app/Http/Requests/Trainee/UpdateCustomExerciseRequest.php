<?php

namespace App\Http\Requests\Trainee;

use App\Models\Exercise;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class UpdateCustomExerciseRequest extends StoreCustomExerciseRequest
{
    /** Ownership first: a foreign or retired id is a 404 before any validation error can reveal it exists. */
    public function authorize(): bool
    {
        $user = $this->user();

        if (! $user?->isTrainee()
            || ! Exercise::query()->customOf($user->id)->whereNull('archived_at')->whereKey((int) $this->route('id'))->exists()) {
            throw (new ModelNotFoundException)->setModel(Exercise::class);
        }

        return true;
    }

    public function rules(): array
    {
        return [
            ...parent::rules(),
            'name' => ['sometimes', 'string', 'min:2', 'max:80'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if (array_intersect(['name', 'metric_type', 'equipment', 'notes'], array_keys($this->all())) === []) {
                $validator->errors()->add('exercise', __('At least one editable field is required.'));
            }
        });
    }
}
