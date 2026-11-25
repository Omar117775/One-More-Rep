<?php

namespace Tests\Feature;

use App\Models\Food;
use App\Models\FoodPortion;
use App\Support\Text\FoodTextNormalizer;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;

/**
 * Import compatibility of the Arabic display names (QA 2026-11-23): a later `foods:import-usda` run (a new
 * FoodData Central release) updates English names, categories, nutrients and portion grams, but must never wipe or
 * change the reviewed Arabic names of foods and portions. SYNTHETIC export, invented test numbers, no network.
 */
class FoodReimportKeepsArabicNamesTest extends FeatureTestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = storage_path('framework/testing/usda-reimport-'.uniqid());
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

    private function export(string $date, string $description, float $kcal, float $racGrams): string
    {
        $file = $this->dir."/FoodData_Central_foundation_food_json_{$date}.json";
        File::put($file, json_encode(['FoundationFoods' => [[
            'dataType' => 'Foundation', 'fdcId' => 9101, 'description' => $description, 'foodCategory' => ['description' => 'Test Category'],
            'foodNutrients' => [
                $this->nutrient(1008, 'kcal', $kcal), $this->nutrient(1003, 'g', 0.3), $this->nutrient(1005, 'g', 13.8), $this->nutrient(1004, 'g', 0.2),
            ],
            'foodPortions' => [
                ['id' => 601, 'value' => 1, 'amount' => 1, 'measureUnit' => ['name' => 'RACC', 'abbreviation' => 'RACC'], 'modifier' => null, 'gramWeight' => $racGrams, 'sequenceNumber' => 1],
            ],
            'publicationDate' => '4/1/2019',
        ]]]));

        return $file;
    }

    private function import(string $path): void
    {
        $code = Artisan::call('foods:import-usda', ['path' => $path, '--apply' => true]);
        $this->assertSame(0, $code, Artisan::output());
    }

    public function test_a_new_usda_release_keeps_arabic_food_and_portion_names(): void
    {
        $this->import($this->export('2026-04-01', 'Test apples, raw, with skin', 52, 140));

        $food = Food::query()->where('source_ref', '9101')->firstOrFail();
        $portion = FoodPortion::query()->where('food_id', $food->id)->firstOrFail();
        $arabicFood = 'تفاح تجريبي، نيء، بالقشر';
        $food->forceFill(['name_ar' => $arabicFood, 'name_ar_normalized' => FoodTextNormalizer::normalize($arabicFood)])->save();
        $portion->forceFill(['name_ar' => 'حصة مرجعية واحدة'])->save();

        // Next release: different English wording, nutrients and portion grams, so the importer really updates both rows.
        $this->import($this->export('2026-10-29', 'Test apples, raw, with skin (updated)', 53, 142));

        $food->refresh();
        $portion->refresh();
        $this->assertSame('Test apples, raw, with skin (updated)', $food->name_en, 'the re-import did update the food');
        $this->assertSame(53.0, $food->kcal);
        $this->assertSame(142.0, $portion->grams, 'the re-import did update the portion');
        $this->assertSame($arabicFood, $food->name_ar);
        $this->assertSame(FoodTextNormalizer::normalize($arabicFood), $food->name_ar_normalized);
        $this->assertSame('حصة مرجعية واحدة', $portion->name_ar);
        $this->assertSame(1, Food::query()->count(), 'no duplicate food');
        $this->assertSame(1, FoodPortion::query()->count(), 'no duplicate portion');
    }
}
