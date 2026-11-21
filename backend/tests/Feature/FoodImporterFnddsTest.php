<?php

namespace Tests\Feature;

use App\Models\Food;
use App\Models\FoodPortion;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\Concerns\CreatesFoods;

/** foods:import-usda against a SYNTHETIC FNDDS (Survey) JSON export: owner-approval gate, calculated dishes, portion filter. */
class FoodImporterFnddsTest extends FeatureTestCase
{
    use CreatesFoods;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = storage_path('framework/testing/fndds-'.uniqid());
        File::ensureDirectoryExists($this->dir);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function nutrient(int $id, string $unit, float $amount): array
    {
        return ['type' => 'FoodNutrient', 'id' => random_int(1, 999999), 'amount' => $amount, 'nutrient' => ['id' => $id, 'number' => '0', 'name' => 'n'.$id, 'rank' => 1, 'unitName' => $unit]];
    }

    private function portion(int $id, string $description, float $grams, string $modifier = ''): array
    {
        return ['id' => $id, 'gramWeight' => $grams, 'measureUnit' => ['id' => 9999, 'name' => 'undetermined', 'abbreviation' => 'undetermined'],
            'modifier' => $modifier, 'portionDescription' => $description, 'sequenceNumber' => $id % 10];
    }

    private function exportFile(string $name = 'FoodData_Central_survey_food_json_2024-10-31.json'): string
    {
        $food = fn (int $fdc, string $desc, array $nutrients, array $portions = []) => [
            'dataType' => 'Survey (FNDDS)', 'description' => $desc, 'fdcId' => $fdc, 'foodCode' => '1', 'foodNutrients' => $nutrients, 'foodPortions' => $portions,
            'wweiaFoodCategory' => ['wweiaFoodCategoryDescription' => 'Rice', 'wweiaFoodCategoryCode' => 4202],
        ];
        $full = [$this->nutrient(1008, 'kcal', 130), $this->nutrient(1003, 'g', 2.7), $this->nutrient(1005, 'g', 28), $this->nutrient(1004, 'g', 0.3),
            $this->nutrient(1079, 'g', 0.4), $this->nutrient(2000, 'g', 0.1), $this->nutrient(1258, 'g', 0.08), $this->nutrient(1093, 'mg', 1)];

        $file = $this->dir.'/'.$name;
        File::put($file, json_encode(['SurveyFoods' => [
            $food(7001, 'Rice, white, cooked', $full, [
                $this->portion(1, '1 cup', 158),
                $this->portion(2, 'Guideline amount per cup of cooked rice', 158),
                $this->portion(3, 'Quantity not specified', 100),
                $this->portion(4, '1 tablespoon', 10, '63480'),
                $this->portion(5, '1 bowl', 0),
                $this->portion(6, '1 scoop', 50, 'heaping'),
            ]),
            // Optional nutrients absent: NULL, never 0.
            $food(7002, 'Tea, brewed', [$this->nutrient(1008, 'kcal', 1), $this->nutrient(1003, 'g', 0), $this->nutrient(1005, 'g', 0.2), $this->nutrient(1004, 'g', 0)]),
            $food(7003, 'No energy food', [$this->nutrient(1003, 'g', 1), $this->nutrient(1005, 'g', 1), $this->nutrient(1004, 'g', 1)]),
        ]]));

        return $file;
    }

    private function runImport(string $path, array $args = []): array
    {
        $code = Artisan::call('foods:import-usda', ['path' => $path] + $args);

        return [$code, Artisan::output()];
    }

    public function test_apply_without_owner_approval_is_refused_and_writes_nothing(): void
    {
        [$code, $output] = $this->runImport($this->exportFile(), ['--apply' => true]);

        $this->assertSame(1, $code);
        $this->assertStringContainsString('FNDDS import requires owner approval; see docs/architecture/FOOD_DATABASE.md', $output);
        $this->assertSame(0, Food::query()->count());

        [$code] = $this->runImport($this->exportFile(), ['--apply' => true, '--approved-dataset' => 'foundation']);
        $this->assertSame(1, $code);
        $this->assertSame(0, Food::query()->count());
    }

    public function test_dry_run_works_without_approval_and_writes_nothing(): void
    {
        [$code, $output] = $this->runImport($this->exportFile());

        $this->assertSame(0, $code, $output);
        $this->assertSame(0, Food::query()->count());
        $this->assertMatchesRegularExpression('/foods read\s*\S\s*3\b/', $output);
        $this->assertMatchesRegularExpression('/foods created\s*\S\s*2\b/', $output);
        $this->assertMatchesRegularExpression('/skipped incomplete\s*\S\s*1\b/', $output);
        $this->assertMatchesRegularExpression('/portions created\s*\S\s*3\b/', $output);
        $this->assertStringContainsString('FDC FNDDS 2021-2023 (2024-10-31)', $output);
    }

    public function test_apply_with_approval_imports_calculated_dishes_and_filters_portions(): void
    {
        [$code, $output] = $this->runImport($this->exportFile(), ['--apply' => true, '--approved-dataset' => 'fndds']);
        $this->assertSame(0, $code, $output);

        $rice = Food::query()->where('source_ref', '7001')->firstOrFail();
        $this->assertSame('Rice, white, cooked', $rice->name_en);
        $this->assertSame('dish', $rice->kind->value);
        $this->assertSame('calculated', $rice->data_quality->value);
        $this->assertSame('usda_fdc', $rice->source->value);
        $this->assertSame('Rice', $rice->category);
        $this->assertSame('FDC FNDDS 2021-2023 (2024-10-31)', $rice->source_release);
        $this->assertStringContainsString('CC0', $rice->source_license);
        $this->assertSame(130.0, $rice->kcal);
        $this->assertSame(0.1, $rice->sugars_g);
        $this->assertSame(0.08, $rice->sat_fat_g);
        $this->assertSame(1.0, $rice->sodium_mg);

        // Guideline amount, Quantity not specified and zero grams dropped; numeric modifier ignored; text modifier kept.
        $this->assertEqualsCanonicalizing(['1 cup', '1 tablespoon', '1 scoop (heaping)'], $rice->portions()->pluck('name_en')->all());
        $this->assertSame(1, $rice->portions()->where('is_default', true)->count());

        $tea = Food::query()->where('source_ref', '7002')->firstOrFail();
        $this->assertNull($tea->fiber_g);
        $this->assertNull($tea->sugars_g);
        $this->assertNull($tea->sat_fat_g);
        $this->assertNull($tea->sodium_mg);
        $this->assertNull(Food::query()->where('source_ref', '7003')->first());
    }

    public function test_rerun_is_idempotent(): void
    {
        $args = ['--apply' => true, '--approved-dataset' => 'fndds'];
        $file = $this->exportFile();
        $this->runImport($file, $args);
        $foods = Food::query()->count();
        $portions = FoodPortion::query()->count();

        [$code, $output] = $this->runImport($file, $args);

        $this->assertSame(0, $code, $output);
        $this->assertSame($foods, Food::query()->count());
        $this->assertSame($portions, FoodPortion::query()->count());
        $this->assertMatchesRegularExpression('/foods created\s*\S\s*0\b/', $output);
        $this->assertMatchesRegularExpression('/portions created\s*\S\s*0\b/', $output);
    }

    public function test_renamed_official_file_is_recognised_by_its_top_key_and_needs_a_release_to_apply(): void
    {
        $file = $this->exportFile('surveyDownload.json');

        [$code, $output] = $this->runImport($file);
        $this->assertSame(0, $code, $output);
        $this->assertMatchesRegularExpression('/foods created\s*\S\s*2\b/', $output);

        [$code, $output] = $this->runImport($file, ['--apply' => true]);
        $this->assertSame(1, $code);
        $this->assertStringContainsString('requires owner approval', $output);

        [$code, $output] = $this->runImport($file, ['--apply' => true, '--approved-dataset' => 'fndds']);
        $this->assertSame(1, $code);
        $this->assertStringContainsString('--release', $output);
        $this->assertSame(0, Food::query()->count());

        [$code, $output] = $this->runImport($file, ['--apply' => true, '--approved-dataset' => 'fndds', '--release' => 'FDC FNDDS 2021-2023 (2024-10-31)']);
        $this->assertSame(0, $code, $output);
        $this->assertSame('FDC FNDDS 2021-2023 (2024-10-31)', Food::query()->where('source_ref', '7001')->value('source_release'));
    }
}
