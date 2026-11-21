<?php

namespace App\Enums\Enums;

/** Granular muscle taxonomy for exercise detail (primary/secondary); muscle_group stays the coarse filter. */
enum ExerciseMuscle: string
{
    case CHEST = 'chest';
    case UPPER_BACK = 'upper_back';
    case LATS = 'lats';
    case TRAPS = 'traps';
    case FRONT_DELTS = 'front_delts';
    case SIDE_DELTS = 'side_delts';
    case REAR_DELTS = 'rear_delts';
    case BICEPS = 'biceps';
    case TRICEPS = 'triceps';
    case FOREARMS = 'forearms';
    case ABS = 'abs';
    case OBLIQUES = 'obliques';
    case LOWER_BACK = 'lower_back';
    case GLUTES = 'glutes';
    case QUADS = 'quads';
    case HAMSTRINGS = 'hamstrings';
    case ADDUCTORS = 'adductors';
    case ABDUCTORS = 'abductors';
    case CALVES = 'calves';
    case HIP_FLEXORS = 'hip_flexors';
    case FULL_BODY = 'full_body';
    case CARDIOVASCULAR = 'cardiovascular';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $case) => $case->value, self::cases());
    }
}
