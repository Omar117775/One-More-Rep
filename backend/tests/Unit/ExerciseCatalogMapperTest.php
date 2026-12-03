<?php

namespace Tests\Unit;

use App\Enums\Enums\ExerciseEquipment;
use App\Support\Catalog\ExerciseCatalogMapper;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ExerciseCatalogMapperTest extends TestCase
{
    public static function muscleGroups(): array
    {
        return [
            ['Chest Workouts', 'chest'],
            ['Back Workouts', 'back'],
            ['Shoulder Workouts', 'shoulders'],
            ['Abs Workouts', 'core'],
            ['Core & Lower Back Workouts', 'core'],
            ['Legs, Glutes & Calves Workouts', 'legs'],
            ['Dance, Rhythm & Group Fitness', 'cardio'],
            ['Cardio, HIIT & Combat', 'cardio'],
        ];
    }

    #[DataProvider('muscleGroups')]
    public function test_muscle_group_by_category(string $category, string $expected): void
    {
        $this->assertSame($expected, ExerciseCatalogMapper::muscleGroup($category)->value);
    }

    public function test_unknown_category_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ExerciseCatalogMapper::muscleGroup('Nope');
    }

    public static function metrics(): array
    {
        return [
            ['Zumba', 'Dance, Rhythm & Group Fitness', 'duration'],
            ['Burpees', 'Cardio, HIIT & Combat', 'duration'],
            ['Standard Plank (Forearm Plank)', 'Core & Lower Back Workouts', 'duration'],
            ['Bodyweight Hollow Body Hold', 'Core & Lower Back Workouts', 'duration'],
            ['Incline Barbell Bench Press', 'Chest Workouts', 'weight_reps'],
            ['Leg Press', 'Legs, Glutes & Calves Workouts', 'weight_reps'],
            ['Incline Smith Machine Press', 'Chest Workouts', 'weight_reps'],
            ['Standard Push-ups', 'Chest Workouts', 'bodyweight_reps'],
            ['Hanging Leg Raise', 'Abs Workouts', 'bodyweight_reps'],
        ];
    }

    #[DataProvider('metrics')]
    public function test_metric_type(string $name, string $category, string $expected): void
    {
        $this->assertSame($expected, ExerciseCatalogMapper::metricType($name, $category)->value);
    }

    public static function equipment(): array
    {
        return [
            ['Incline Barbell Bench Press', 'Chest Workouts', ExerciseEquipment::BARBELL],
            ['Flat Dumbbell Flyes', 'Chest Workouts', ExerciseEquipment::DUMBBELL],
            ['Cable Crunch', 'Abs Workouts', ExerciseEquipment::CABLE],
            ['Lat Pulldown (Wide Grip)', 'Back Workouts', ExerciseEquipment::MACHINE],
            ['Leg Press', 'Legs, Glutes & Calves Workouts', ExerciseEquipment::MACHINE],
            ['Standard Push-ups', 'Chest Workouts', ExerciseEquipment::BODYWEIGHT],
            ['Burpees', 'Cardio, HIIT & Combat', ExerciseEquipment::BODYWEIGHT],
            ['Zumba', 'Dance, Rhythm & Group Fitness', ExerciseEquipment::OTHER],
            ['Jump Rope', 'Cardio, HIIT & Combat', ExerciseEquipment::OTHER],
            ['Clamshells', 'Legs, Glutes & Calves Workouts', null],
        ];
    }

    #[DataProvider('equipment')]
    public function test_equipment(string $name, string $category, ?ExerciseEquipment $expected): void
    {
        $this->assertSame($expected, ExerciseCatalogMapper::equipment($name, $category));
    }

    public function test_slugs_are_unique_and_stable(): void
    {
        $slugs = array_map(ExerciseCatalogMapper::slug(...), ExerciseCatalogMapper::categories());

        $this->assertCount(17, array_unique($slugs));
        $this->assertSame('chest-workouts', $slugs[0]);
    }
}
