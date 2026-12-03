<?php

namespace App\Http\Requests\Coach;

use App\Enums\Enums\CardioActivityType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreWorkoutProgramRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isCoach();
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'description' => ['nullable', 'string', 'max:5000'],
            'is_active' => ['sometimes', 'boolean'],

            'days' => ['required', 'array', 'min:1', 'max:7'],
            'days.*.day_number' => ['required', 'integer', 'between:1,7', 'distinct'],
            'days.*.name' => ['required', 'string', 'min:2', 'max:100'],
            'days.*.exercises' => ['required', 'array', 'min:1', 'max:30'],
            'days.*.exercises.*.exercise_id' => ['required', 'integer', 'min:1'],
            'days.*.exercises.*.sort_order' => ['required', 'integer', 'between:0,50'],
            'days.*.exercises.*.target_sets' => ['required', 'integer', 'between:1,20'],
            'days.*.exercises.*.target_reps_min' => ['nullable', 'integer', 'between:1,100'],
            'days.*.exercises.*.target_reps_max' => ['nullable', 'integer', 'between:1,100'],
            'days.*.exercises.*.target_duration_seconds' => ['nullable', 'integer', 'between:1,86400'],
            'days.*.exercises.*.target_distance_km' => ['nullable', 'numeric', 'between:0,1000'],
            'days.*.exercises.*.target_weight_kg' => ['nullable', 'numeric', 'between:0,1000'],
            'days.*.exercises.*.rest_seconds' => ['nullable', 'integer', 'between:0,3600'],

            ...$this->cardioRules(),

            'coach_id' => ['prohibited'],
            'trainee_owner_id' => ['prohibited'],
            'owner_type' => ['prohibited'],
            'user_id' => ['prohibited'],
            'id' => ['prohibited'],
        ];
    }

    /** E2E 2026-12-03: the raw path "days.0.exercises" reached the Arabic dashboard banner. */
    public function messages(): array
    {
        return [
            'days.*.exercises.required' => __('Add at least one exercise to this day.'),
            'days.*.exercises.min' => __('Add at least one exercise to this day.'),
        ];
    }

    /** Planned cardio on a day (PRODUCT_DECISIONS_R1 #4): targets only, actuals live on sessions. */
    protected function cardioRules(): array
    {
        return [
            'days.*.cardio_items' => ['sometimes', 'array', 'max:5'],
            'days.*.cardio_items.*.sort_order' => ['required', 'integer', 'between:0,50'],
            'days.*.cardio_items.*.activity_type' => ['required', Rule::enum(CardioActivityType::class)],
            'days.*.cardio_items.*.target_duration_seconds' => ['nullable', 'integer', 'between:1,86400'],
            'days.*.cardio_items.*.target_distance_km' => ['nullable', 'numeric', 'gt:0', 'max:1000'],
            'days.*.cardio_items.*.notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $this->validateRepRanges($validator);
        $this->validateUniqueSortOrders($validator);
        $this->validateCardioItems($validator);
    }

    protected function validateCardioItems(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            foreach ((array) $this->input('days', []) as $dayIndex => $day) {
                $seen = [];

                foreach ((array) (is_array($day) ? ($day['cardio_items'] ?? []) : []) as $index => $item) {
                    if (! is_array($item)) {
                        continue;
                    }

                    $path = "days.{$dayIndex}.cardio_items.{$index}";

                    if (($item['target_duration_seconds'] ?? null) === null && ($item['target_distance_km'] ?? null) === null) {
                        $validator->errors()->add("{$path}.target_duration_seconds", __('A target duration and/or distance is required.'));
                    }

                    if (isset($item['sort_order'])) {
                        if (isset($seen[(int) $item['sort_order']])) {
                            $validator->errors()->add("{$path}.sort_order", __('The sort order must be unique within a program day.'));
                        }

                        $seen[(int) $item['sort_order']] = true;
                    }
                }
            }
        });
    }

    protected function validateRepRanges(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            foreach ((array) $this->input('days', []) as $dayIndex => $day) {
                foreach ((array) ($day['exercises'] ?? []) as $exerciseIndex => $exercise) {
                    if (! is_array($exercise)) {
                        continue;
                    }

                    $min = $exercise['target_reps_min'] ?? null;
                    $max = $exercise['target_reps_max'] ?? null;

                    if (is_numeric($min) && is_numeric($max) && (int) $min > (int) $max) {
                        $validator->errors()->add(
                            "days.{$dayIndex}.exercises.{$exerciseIndex}.target_reps_max",
                            __('The maximum repetitions must be greater than or equal to the minimum repetitions.'),
                        );
                    }
                }
            }
        });
    }

    protected function validateUniqueSortOrders(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            foreach ((array) $this->input('days', []) as $dayIndex => $day) {
                $seen = [];

                foreach ((array) ($day['exercises'] ?? []) as $exerciseIndex => $exercise) {
                    if (! is_array($exercise) || ! isset($exercise['sort_order'])) {
                        continue;
                    }

                    $sortOrder = (int) $exercise['sort_order'];

                    if (isset($seen[$sortOrder])) {
                        $validator->errors()->add(
                            "days.{$dayIndex}.exercises.{$exerciseIndex}.sort_order",
                            __('The sort order must be unique within a program day.'),
                        );
                    }

                    $seen[$sortOrder] = true;
                }
            }
        });
    }
}
