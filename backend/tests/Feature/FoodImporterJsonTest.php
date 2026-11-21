<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Food;
use App\Models\FoodPortion;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\Concerns\CreatesFoods;

/**
 * foods:import-usda against a SYNTHETIC Foundation Foods JSON export (official structure, invented test numbers;
 * no real data, no network). Covers the JSON reader, sugars / saturated fat mapping, release metadata, NULL handling,
 * duplicate ids, unit guard and idempotency.
 */
class FoodImporterJsonTest extends FeatureTestCase
{
    use CreatesFoods;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = storage_path('framework/testing/usda-json-'.uniqid());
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

    /** @param  list<array<string, mixed>>  $foods */
    private function writeExport(array $foods, string $date = '2026-10-29'): string
    {
        $file = $this->dir."/FoodData_Central_foundation_food_json_{$date}.json";
        File::put($file, json_encode(['FoundationFoods' => $foods]));

        return $file;
    }

    private function food(int $fdc, string $description, array $nutrients, array $portions = []): array
    {
        return ['dataType' => 'Foundation', 'fdcId' => $fdc, 'description' => $description, 'foodCategory' => ['description' => 'Test Category'],
            'foodNutrients' => $nutrients, 'foodPortions' => $portions, 'publicationDate' => '4/1/2019'];
    }

    private function standardExport(): string
    {
        return $this->writeExport([
            // Energy 1008, macros, fiber, sugars via 2000 AND 1063 (2000 must win), sat fat, sodium; a cup and a RACC portion.
            $this->food(9001, 'Test lentils, cooked', [
                $this->nutrient(1008, 'kcal', 116), $this->nutrient(1003, 'g', 9.02), $this->nutrient(1005, 'g', 20.1), $this->nutrient(1004, 'g', 0.38),
                $this->nutrient(1079, 'g', 7.9), $this->nutrient(2000, 'g', 1.8), $this->nutrient(1063, 'g', 1.5), $this->nutrient(1258, 'g', 0.05), $this->nutrient(1093, 'mg', 2),
            ], [
                ['id' => 501, 'value' => 1, 'amount' => 1, 'measureUnit' => ['name' => 'cup', 'abbreviation' => 'cup'], 'modifier' => '', 'gramWeight' => 198, 'sequenceNumber' => 1],
                ['id' => 502, 'value' => 1, 'amount' => 1, 'measureUnit' => ['name' => 'RACC', 'abbreviation' => 'RACC'], 'modifier' => null, 'gramWeight' => 130, 'sequenceNumber' => 2],
            ]),
            // Atwater-specific energy only, sugars only via 1063, no fiber / sat fat / sodium: those stay NULL.
            $this->food(9002, 'Test apple, raw', [
                $this->nutrient(2048, 'kcal', 61), $this->nutrient(1003, 'g', 0.15), $this->nutrient(1005, 'g', 14.8), $this->nutrient(1004, 'g', 0.16),
                $this->nutrient(1063, 'g', 10.4),
            ]),
            // No energy at all: skipped, never filled.
            $this->food(9003, 'Test oil blend', [$this->nutrient(1003, 'g', 0), $this->nutrient(1005, 'g', 0), $this->nutrient(1004, 'g', 100)]),
            // Duplicate id: counted, first entry kept.
            $this->food(9001, 'Test lentils duplicate', [$this->nutrient(1008, 'kcal', 999), $this->nutrient(1003, 'g', 1), $this->nutrient(1005, 'g', 1), $this->nutrient(1004, 'g', 1)]),
        ]);
    }

    private function import(string $path, array $args = []): string
    {
        $code = Artisan::call('foods:import-usda', ['path' => $path] + $args);
        $output = Artisan::output();
        $this->assertSame(0, $code, $output);

        return $output;
    }

    public function test_json_dry_run_reports_coverage_release_and_problems_and_writes_nothing(): void
    {
        $output = $this->import($this->standardExport());

        $this->assertSame(0, Food::query()->count());
        $this->assertSame(0, FoodPortion::query()->count());
        $this->assertMatchesRegularExpression('/foods read\s*\S\s*3\b/', $output);
        $this->assertMatchesRegularExpression('/duplicate source ids\s*\S\s*1\b/', $output);
        $this->assertMatchesRegularExpression('/foods created\s*\S\s*2\b/', $output);
        $this->assertMatchesRegularExpression('/skipped incomplete\s*\S\s*1\b/', $output);
        $this->assertMatchesRegularExpression('/with sugars\s*\S\s*2\b/', $output);
        $this->assertMatchesRegularExpression('/with sat fat\s*\S\s*1\b/', $output);
        $this->assertMatchesRegularExpression('/sugars from 1063\s*\S\s*1\b/', $output);
        $this->assertMatchesRegularExpression('/foods without portions\s*\S\s*1\b/', $output);
        $this->assertStringContainsString('FDC Foundation Foods 2026-10-29', $output);
        $this->assertStringContainsString('FDC 9003: missing energy in the source', $output);
        $this->assertStringContainsString('Dry run: no changes were made', $output);
    }

    public function test_apply_maps_sugars_sat_fat_release_and_keeps_missing_values_null(): void
    {
        $this->import($this->standardExport(), ['--apply' => true]);

        $lentils = Food::query()->where('source_ref', '9001')->firstOrFail();
        $this->assertSame('Test lentils, cooked', $lentils->name_en); // first entry of the duplicate id
        $this->assertSame(116.0, $lentils->kcal);
        $this->assertSame(1.8, $lentils->sugars_g); // 2000 "Total Sugars" preferred over 1063
        $this->assertSame(0.05, $lentils->sat_fat_g);
        $this->assertSame(7.9, $lentils->fiber_g);
        $this->assertSame(2.0, $lentils->sodium_mg);
        $this->assertSame('FDC Foundation Foods 2026-10-29', $lentils->source_release);
        $this->assertSame('CC0 1.0 (USDA FoodData Central)', $lentils->source_license);
        $this->assertSame('measured', $lentils->data_quality->value);
        $this->assertNull($lentils->reviewed_at);

        $apple = Food::query()->where('source_ref', '9002')->firstOrFail();
        $this->assertSame(61.0, $apple->kcal); // Atwater specific energy
        $this->assertSame(10.4, $apple->sugars_g); // 1063 "Sugars, Total" fallback
        $this->assertNull($apple->fiber_g);
        $this->assertNull($apple->sat_fat_g);
        $this->assertNull($apple->sodium_mg);

        $this->assertNull(Food::query()->where('source_ref', '9003')->first());

        $portions = FoodPortion::query()->where('food_id', $lentils->id)->orderBy('id')->get();
        $this->assertSame(['1 cup', '1 serving (RACC)'], $portions->pluck('name_en')->all());
        $this->assertSame([true, false], $portions->pluck('is_default')->all());
        $this->assertSame([198.0, 130.0], $portions->map(fn ($p) => (float) $p->grams)->all());
    }

    public function test_rerun_is_idempotent_and_never_duplicates_foods_or_portions(): void
    {
        $file = $this->standardExport();
        $this->import($file, ['--apply' => true]);
        $output = $this->import($file, ['--apply' => true]);

        $this->assertSame(2, Food::query()->count());
        $this->assertSame(2, FoodPortion::query()->count());
        $this->assertMatchesRegularExpression('/foods unchanged\s*\S\s*2\b/', $output);
        $this->assertMatchesRegularExpression('/portions created\s*\S\s*0\b/', $output);
    }

    public function test_a_unit_mismatch_in_the_json_aborts_without_writing(): void
    {
        $file = $this->writeExport([$this->food(9101, 'Test food', [
            $this->nutrient(1008, 'kcal', 100), $this->nutrient(1003, 'g', 1), $this->nutrient(1005, 'g', 1), $this->nutrient(1004, 'g', 1),
            $this->nutrient(1093, 'g', 0.5), // sodium must be mg
        ])]);

        $code = Artisan::call('foods:import-usda', ['path' => $file, '--apply' => true]);

        $this->assertSame(1, $code);
        $this->assertStringContainsString('Nutrient 1093 has unit G', Artisan::output());
        $this->assertSame(0, Food::query()->count());
    }

    public function test_a_directory_holding_the_json_export_is_detected_and_release_can_be_overridden(): void
    {
        $this->standardExport();

        $this->import($this->dir, ['--apply' => true, '--release' => 'Owner label 1']);

        $this->assertSame(['Owner label 1'], Food::query()->distinct()->pluck('source_release')->all());
    }

    public function test_a_json_file_that_is_not_a_foundation_export_is_refused(): void
    {
        $file = $this->dir.'/FoodData_Central_foundation_food_json_2026-10-29.json';
        File::put($file, json_encode(['SRLegacyFoods' => []]));

        $this->assertSame(1, Artisan::call('foods:import-usda', ['path' => $file]));
        $this->assertStringContainsString('is not a FoodData Central Foundation Foods JSON export', Artisan::output());
    }

    private function negativeCarbsExport(): string
    {
        return $this->writeExport([
            $this->food(9201, 'Test chicken, raw', [$this->nutrient(1008, 'kcal', 120), $this->nutrient(1003, 'g', 21), $this->nutrient(1005, 'g', -0.475), $this->nutrient(1004, 'g', 4)]),
            $this->food(9202, 'Test absurd food', [$this->nutrient(1008, 'kcal', 50), $this->nutrient(1003, 'g', 1), $this->nutrient(1005, 'g', -7), $this->nutrient(1004, 'g', 1)]),
            $this->food(9203, 'Test negative fat', [$this->nutrient(1008, 'kcal', 50), $this->nutrient(1003, 'g', 1), $this->nutrient(1005, 'g', -0.2), $this->nutrient(1004, 'g', -0.1)]),
        ]);
    }

    public function test_negative_carbohydrates_are_rejected_by_default(): void
    {
        $output = $this->import($this->negativeCarbsExport(), ['--apply' => true]);

        $this->assertSame(0, Food::query()->count());
        $this->assertMatchesRegularExpression('/skipped out of range\s*\S\s*3\b/', $output);
    }

    public function test_the_owner_option_stores_a_small_negative_carbohydrate_as_zero_and_records_the_original(): void
    {
        $output = $this->import($this->negativeCarbsExport(), ['--apply' => true, '--negative-carbs-as-zero' => true]);

        $chicken = Food::query()->where('source_ref', '9201')->firstOrFail();
        $this->assertSame(0.0, $chicken->carbs_g);
        $this->assertSame(120.0, $chicken->kcal); // no other nutrient changes
        $this->assertSame(21.0, $chicken->protein_g);
        $this->assertSame(4.0, $chicken->fat_g);
        $this->assertStringContainsString('reported by USDA as -0.475 g/100 g', $chicken->source_note);
        $this->assertStringContainsString('Adjusted FDC 9201 (Test chicken, raw): carbs_g -0.475 -> 0', $output);
        $this->assertMatchesRegularExpression('/carbs negative set to zero\s*\S\s*1\b/', $output);

        // Large negatives stay rejected, and no other negative nutrient is ever adjusted.
        $this->assertNull(Food::query()->where('source_ref', '9202')->first());
        $this->assertNull(Food::query()->where('source_ref', '9203')->first());

        $audit = AuditLog::query()->where('action', 'food_catalog.imported')->latest('id')->firstOrFail();
        $context = $audit->metadata;
        $this->assertSame('9201', $context['adjustments'][0]['fdc_id'] ?? null);
        $this->assertEquals(-0.475, $context['adjustments'][0]['original'] ?? null);
    }

    public function test_csv_directories_record_their_release_from_the_official_name(): void
    {
        $dir = $this->dir.'/FoodData_Central_foundation_food_csv_2026-04-30';
        File::copyDirectory(base_path('tests/fixtures/usda'), $dir);

        $this->import($dir, ['--apply' => true]);

        $this->assertSame(['FDC Foundation Foods 2026-04-30'], Food::query()->distinct()->pluck('source_release')->all());
    }
}
