<?php

namespace Tests\Integration;

use App\Models\Food;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;

/** PostgreSQL-only: a synthetic FNDDS import passes the foods CHECK constraints (dish + calculated + usda_fdc). */
class FnddsImportPgTest extends IntegrationTestCase
{
    public function test_gated_fndds_import_satisfies_the_database_constraints(): void
    {
        $dir = storage_path('framework/testing/fndds-pg-'.uniqid());
        File::ensureDirectoryExists($dir);
        $file = $dir.'/FoodData_Central_survey_food_json_2024-10-31.json';
        $nutrient = fn (int $id, string $unit, float $amount) => ['amount' => $amount, 'nutrient' => ['id' => $id, 'unitName' => $unit]];
        File::put($file, json_encode(['SurveyFoods' => [[
            'dataType' => 'Survey (FNDDS)', 'description' => 'Hummus, plain', 'fdcId' => 9100001,
            'foodNutrients' => [$nutrient(1008, 'kcal', 229), $nutrient(1003, 'g', 7.4), $nutrient(1005, 'g', 14.9), $nutrient(1004, 'g', 17.1)],
            'foodPortions' => [['id' => 9100002, 'gramWeight' => 30, 'portionDescription' => '2 tablespoons', 'modifier' => '12345', 'sequenceNumber' => 1]],
            'wweiaFoodCategory' => ['wweiaFoodCategoryDescription' => 'Dips and spreads', 'wweiaFoodCategoryCode' => 1],
        ]]]));

        try {
            $refused = Artisan::call('foods:import-usda', ['path' => $file, '--apply' => true]);
            $this->assertSame(1, $refused);
            $this->assertSame(0, Food::query()->where('source_ref', '9100001')->count());

            $code = Artisan::call('foods:import-usda', ['path' => $file, '--apply' => true, '--approved-dataset' => 'fndds']);
            $this->assertSame(0, $code, Artisan::output());

            $food = Food::query()->where('source_ref', '9100001')->firstOrFail();
            $this->assertSame('dish', $food->kind->value);
            $this->assertSame('calculated', $food->data_quality->value);
            $this->assertSame('Dips and spreads', $food->category);
            $this->assertSame(['2 tablespoons'], $food->portions()->pluck('name_en')->all());
        } finally {
            File::deleteDirectory($dir);
        }
    }
}
