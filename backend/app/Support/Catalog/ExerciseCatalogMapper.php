<?php

namespace App\Support\Catalog;

use App\Enums\Enums\ExerciseEquipment;
use App\Enums\Enums\ExerciseMetricType;
use App\Enums\Enums\ExerciseMuscleGroup;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Deterministic mapping from the owner's workbook (category + exercise name) to exercise attributes.
 * Pure: no database access. Rules are keyword based and intentionally simple; admins can refine an
 * imported exercise afterwards.
 */
class ExerciseCatalogMapper
{
    /** Workbook category => muscle group (used for the FIRST category an exercise appears in). */
    private const MUSCLE_GROUPS = [
        'Chest Workouts' => 'chest',
        'Back Workouts' => 'back',
        'Shoulder Workouts' => 'shoulders',
        'Abs Workouts' => 'core',
        'Core & Lower Back Workouts' => 'core',
        'Legs, Glutes & Calves Workouts' => 'legs',
        'Dance, Rhythm & Group Fitness' => 'cardio',
        'Cardio, HIIT & Combat' => 'cardio',
        // Library expansion (free-exercise-db and in-house rows carry explicit attributes; these are only defaults).
        'Arms Workouts' => 'biceps',
        'Olympic Lifting & Power' => 'full_body',
        'Plyometrics & Agility' => 'legs',
        'Strongman' => 'full_body',
        'Functional & CrossFit-Style' => 'full_body',
        'Endurance Cardio' => 'cardio',
        'HIIT & Conditioning' => 'cardio',
        'Mobility & Stretching' => 'full_body',
        'Rehab & Prehab' => 'full_body',
    ];

    private const DURATION_CATEGORIES = ['Dance, Rhythm & Group Fitness', 'Cardio, HIIT & Combat', 'HIIT & Conditioning', 'Mobility & Stretching'];

    /** @return list<string> */
    public static function categories(): array
    {
        return array_keys(self::MUSCLE_GROUPS);
    }

    public static function slug(string $category): string
    {
        return Str::slug($category);
    }

    public static function muscleGroup(string $category): ExerciseMuscleGroup
    {
        if (! isset(self::MUSCLE_GROUPS[$category])) {
            throw new InvalidArgumentException("Unknown workbook category: {$category}");
        }

        return ExerciseMuscleGroup::from(self::MUSCLE_GROUPS[$category]);
    }

    public static function metricType(string $name, string $category): ExerciseMetricType
    {
        self::muscleGroup($category);
        $lower = mb_strtolower($name);

        if ($category === 'Endurance Cardio') {
            return ExerciseMetricType::DISTANCE_DURATION;
        }

        if (in_array($category, self::DURATION_CATEGORIES, true)) {
            return ExerciseMetricType::DURATION;
        }

        if (preg_match('/plank|\bhold\b|\bhang\b|wall sit/', $lower)) {
            return ExerciseMetricType::DURATION;
        }

        if (preg_match('/barbell|dumbbell|cable|machine|kettlebell|smith|\bez\b|leg press|pulldown|pec deck|landmine|\bplate\b/', $lower)) {
            return ExerciseMetricType::WEIGHT_REPS;
        }

        return ExerciseMetricType::BODYWEIGHT_REPS;
    }

    public static function equipment(string $name, string $category): ?ExerciseEquipment
    {
        self::muscleGroup($category);
        $lower = mb_strtolower($name);

        $ordered = [
            [ExerciseEquipment::KETTLEBELL, '/kettlebell/'],
            [ExerciseEquipment::BARBELL, '/barbell|\bez\b/'],
            [ExerciseEquipment::DUMBBELL, '/dumbbell/'],
            [ExerciseEquipment::CABLE, '/cable/'],
            [ExerciseEquipment::RESISTANCE_BAND, '/\bbands?\b/'],
            [ExerciseEquipment::MACHINE, '/machine|smith|leg press|pulldown|pec deck/'],
            [ExerciseEquipment::BODYWEIGHT, '/push-?ups?|pull-?ups?|chin-?ups?|\bdips?\b|plank|crunch|burpee|sit-?ups?|lunge|mountain climber|jumping jack|bird-dog|dead bug|hollow body|superman|glute bridge|bodyweight|squat jump|jump squat|box jump|tuck jump|broad jump|high knees|butt kicks|leg raise|knee raise|flutter|scissor/'],
        ];

        foreach ($ordered as [$equipment, $pattern]) {
            if (preg_match($pattern, $lower)) {
                return $equipment;
            }
        }

        return in_array($category, [...self::DURATION_CATEGORIES, 'Endurance Cardio'], true) ? ExerciseEquipment::OTHER : null;
    }
}
