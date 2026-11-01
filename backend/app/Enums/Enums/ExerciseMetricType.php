<?php

namespace App\Enums\Enums;

enum ExerciseMetricType: string
{
    case WEIGHT_REPS = 'weight_reps';
    case BODYWEIGHT_REPS = 'bodyweight_reps';
    case DURATION = 'duration';
    case DISTANCE_DURATION = 'distance_duration';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $case) => $case->value, self::cases());
    }

    public function usesReps(): bool
    {
        return $this === self::WEIGHT_REPS || $this === self::BODYWEIGHT_REPS;
    }
}
