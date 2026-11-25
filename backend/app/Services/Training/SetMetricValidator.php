<?php

namespace App\Services\Training;

use App\Models\Exercise;
use Illuminate\Validation\ValidationException;

/**
 * Server-side enforcement of which set fields are required or prohibited for each exercise
 * metric type (PRODUCT_DECISIONS_R1 #3). Range checks live in the form requests.
 */
class SetMetricValidator
{
    private const REQUIRED = [
        'weight_reps' => ['reps'],
        'bodyweight_reps' => ['reps'],
        'duration' => ['duration_seconds'],
        'distance_duration' => ['duration_seconds', 'distance_km'],
    ];

    /** Fields a set may carry per metric type; any other metric field must be absent or null. */
    private const ALLOWED = [
        'weight_reps' => ['reps', 'weight_kg'],
        'bodyweight_reps' => ['reps', 'added_load_kg'],
        'duration' => ['duration_seconds'],
        'distance_duration' => ['duration_seconds', 'distance_km'],
    ];

    private const METRIC_FIELDS = ['reps', 'weight_kg', 'added_load_kg', 'duration_seconds', 'distance_km'];

    /**
     * @param  list<array<string, mixed>>  $sets
     * @return array<int, Exercise> exercises keyed by id (used for metric type snapshots)
     */
    public function validate(array $sets): array
    {
        $ids = array_values(array_unique(array_map(fn ($set) => (int) $set['exercise_id'], $sets)));
        $exercises = Exercise::query()->whereIn('id', $ids)->get()->keyBy('id')->all();
        $errors = [];

        foreach ($sets as $index => $set) {
            $exercise = $exercises[(int) $set['exercise_id']] ?? null;

            if ($exercise === null) {
                $errors["sets.{$index}.exercise_id"] = __('The selected exercise is not available.');

                continue;
            }

            $type = $exercise->metric_type->value;

            foreach (self::REQUIRED[$type] as $field) {
                if (($set[$field] ?? null) === null) {
                    $errors["sets.{$index}.{$field}"] = __('The :field field is required for :type exercises.', ['field' => $field, 'type' => $type]);
                }
            }

            foreach (array_diff(self::METRIC_FIELDS, self::ALLOWED[$type]) as $field) {
                if (($set[$field] ?? null) !== null) {
                    $errors["sets.{$index}.{$field}"] = __('The :field field is not allowed for :type exercises.', ['field' => $field, 'type' => $type]);
                }
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $exercises;
    }
}
