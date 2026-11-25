<?php

namespace App\Http\Requests\Trainee;

use App\Enums\Enums\ExerciseMetricType;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Extra per-exercise fields of a trainee-owned program: each row names its exercise either by
 * `exercise_id` (library or own custom exercise) or by an inline `custom_exercise`, and may carry notes
 * and a single `target_reps` (reps per set).
 */
trait OwnProgramExerciseRules
{
    /** Distinct inline custom exercise names per request (each may create a row). */
    private const MAX_INLINE_NEW = 30;

    /** @return array<string, array<int, mixed>> */
    protected function ownExerciseRules(): array
    {
        return [
            'days.*.exercises.*.exercise_id' => ['nullable', 'integer', 'min:1'],
            'days.*.exercises.*.custom_exercise' => ['nullable', 'array'],
            'days.*.exercises.*.custom_exercise.name' => ['required_with:days.*.exercises.*.custom_exercise', 'string', 'min:2', 'max:80'],
            'days.*.exercises.*.custom_exercise.metric_type' => ['nullable', Rule::enum(ExerciseMetricType::class)],
            'days.*.exercises.*.target_reps' => ['nullable', 'integer', 'between:1,100'],
            'days.*.exercises.*.notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    protected function validateOwnExerciseSources(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $inlineNames = [];

            foreach ((array) $this->input('days', []) as $dayIndex => $day) {
                foreach ((array) (is_array($day) ? ($day['exercises'] ?? []) : []) as $index => $exercise) {
                    if (! is_array($exercise)) {
                        continue;
                    }

                    $path = "days.{$dayIndex}.exercises.{$index}";
                    $hasId = ($exercise['exercise_id'] ?? null) !== null;
                    $hasCustom = is_array($exercise['custom_exercise'] ?? null);

                    if ($hasCustom && is_string($exercise['custom_exercise']['name'] ?? null)) {
                        $inlineNames[mb_strtolower(trim($exercise['custom_exercise']['name']))] = true;
                    }

                    if ($hasId === $hasCustom) {
                        $validator->errors()->add("{$path}.exercise_id", __('Provide either exercise_id or custom_exercise.'));
                    }

                    $reps = $exercise['target_reps'] ?? null;
                    if ($reps !== null && (($exercise['target_reps_min'] ?? null) !== null || ($exercise['target_reps_max'] ?? null) !== null)) {
                        $validator->errors()->add("{$path}.target_reps", __('Use target_reps or target_reps_min/target_reps_max, not both.'));
                    }
                }
            }

            if (count($inlineNames) > self::MAX_INLINE_NEW) {
                $validator->errors()->add('days', __('At most :max different custom exercises can be created in one request.', ['max' => self::MAX_INLINE_NEW]));
            }
        });
    }
}
