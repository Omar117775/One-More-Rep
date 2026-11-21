<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Food;
use App\Models\FoodPortion;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\Concerns\CreatesFoods;

/** foods:import-usda against the tiny fixture under tests/fixtures/usda (no network, no real data). */
class FoodImporterTest extends FeatureTestCase
{
    use CreatesFoods;

    private function fixture(): string
    {
        return base_path('tests/fixtures/usda');
    }

    /** @return array<string, int> metric => count parsed from the command output */
    private function runImport(array $args = []): array
    {
        $code = Artisan::call('foods:import-usda', ['path' => $this->fixture()] + $args);
        $output = Artisan::output();
        $this->assertSame(0, $code, $output);

        $metrics = [];
        foreach (explode("\n", $output) as $line) {
            if (preg_match('/([a-z][a-z ]*[a-z])\s*\S\s*(\d+)\s*\S?\s*$/u', $line, $m)) {
                $metrics[$m[1]] = (int) $m[2];
            }
        }

        return $metrics;
    }

    public function test_dry_run_reports_but_writes_nothing(): void
    {
        $stats = $this->runImport();

        $this->assertSame(0, Food::query()->count());
        $this->assertSame(0, FoodPortion::query()->count());
        $this->assertSame(0, AuditLog::query()->where('action', 'food_catalog.imported')->count());
        $this->assertSame(3, $stats['foods read']);
        $this->assertSame(2, $stats['foods created']);
        $this->assertSame(1, $stats['skipped incomplete']);
        $this->assertSame(3, $stats['portions created']);
    }

    public function test_apply_imports_measured_cc0_foods_with_mapped_nutrients_and_portions(): void
    {
        $stats = $this->runImport(['--apply' => true]);

        $this->assertSame(2, $stats['foods created']);
        $this->assertSame(1, $stats['atwater energy']);
        $this->assertSame(2, Food::query()->count());

        $chicken = Food::query()->where('source_ref', '171705')->firstOrFail();
        $this->assertSame('Chicken, breast, raw', $chicken->name_en);
        $this->assertSame('chicken breast raw', $chicken->name_en_normalized);
        $this->assertSame('ingredient', $chicken->kind->value);
        $this->assertSame('measured', $chicken->data_quality->value);
        $this->assertSame('usda_fdc', $chicken->source->value);
        $this->assertSame('CC0 1.0 (USDA FoodData Central)', $chicken->source_license);
        $this->assertSame('Poultry Products', $chicken->category);
        $this->assertEquals(120.0, $chicken->kcal);
        $this->assertEquals(22.5, $chicken->protein_g);
        $this->assertEquals(0.0, $chicken->carbs_g);
        $this->assertNull($chicken->fiber_g, 'a missing nutrient is never filled');
        $this->assertEquals(45.0, $chicken->sodium_mg);
        $this->assertNull($chicken->reviewed_at);
        $this->assertTrue($chicken->is_active);

        $bread = Food::query()->where('source_ref', '170000')->firstOrFail();
        $this->assertEquals(266.0, $bread->kcal, 'Atwater general energy (2047) is used when 1008 is absent');
        $this->assertEquals(2.7, $bread->fiber_g);

        $this->assertNull(Food::query()->where('source_ref', '170001')->first(), 'a food without carbs is skipped, not invented');
        $this->assertNull(Food::query()->where('source_ref', '170002')->first(), 'non Foundation/SR data types are ignored');

        $portions = FoodPortion::query()->where('food_id', $bread->id)->orderBy('grams')->get();
        $this->assertSame(['1 slice', '1 cup, crumbs'], $portions->pluck('name_en')->all());
        $this->assertSame([28.0, 60.0], $portions->pluck('grams')->all());
        $this->assertSame([true, false], $portions->pluck('is_default')->all());
        $this->assertSame('1 cup (chopped)', FoodPortion::query()->where('food_id', $chicken->id)->value('name_en'));

        $this->assertSame(1, AuditLog::query()->where('action', 'food_catalog.imported')->count());
    }

    public function test_import_is_idempotent_by_source_ref(): void
    {
        $this->runImport(['--apply' => true]);
        $stats = $this->runImport(['--apply' => true]);

        $this->assertSame(0, $stats['foods created']);
        $this->assertSame(2, $stats['foods unchanged']);
        $this->assertSame(0, $stats['portions created']);
        $this->assertSame(2, Food::query()->count());
        $this->assertSame(3, FoodPortion::query()->count());
    }

    public function test_rerun_refreshes_unreviewed_foods_but_never_touches_reviewed_or_deleted_ones(): void
    {
        $this->runImport(['--apply' => true]);
        $chicken = Food::query()->where('source_ref', '171705')->firstOrFail();
        $bread = Food::query()->where('source_ref', '170000')->firstOrFail();

        $chicken->forceFill(['kcal' => 999])->save();
        $bread->forceFill(['kcal' => 1, 'reviewed_at' => now(), 'reviewed_by' => $this->createSuperAdminId()])->save();

        $stats = $this->runImport(['--apply' => true]);
        $this->assertSame(1, $stats['foods updated']);
        $this->assertSame(1, $stats['skipped reviewed']);
        $this->assertEquals(120.0, $chicken->fresh()->kcal);
        $this->assertEquals(1.0, $bread->fresh()->kcal);

        $chicken->delete();
        $stats = $this->runImport(['--apply' => true]);
        $this->assertSame(1, $stats['skipped deleted']);
        $this->assertSame(0, $stats['foods created']);
    }

    public function test_limit_restricts_the_number_of_foods(): void
    {
        $stats = $this->runImport(['--apply' => true, '--limit' => 1]);

        $this->assertSame(1, $stats['foods read']);
        $this->assertSame(1, Food::query()->count());
    }

    public function test_a_unit_mismatch_in_nutrient_csv_aborts_the_import(): void
    {
        $dir = sys_get_temp_dir().'/usda-bad-'.uniqid();
        File::copyDirectory($this->fixture(), $dir);
        File::put($dir.'/nutrient.csv', str_replace('1008,Energy,KCAL', '1008,Energy,kJ', File::get($dir.'/nutrient.csv')));

        try {
            $code = Artisan::call('foods:import-usda', ['path' => $dir, '--apply' => true]);
            $this->assertSame(1, $code);
            $this->assertStringContainsString('expected KCAL', Artisan::output());
            $this->assertSame(0, Food::query()->count());
        } finally {
            File::deleteDirectory($dir);
        }
    }

    public function test_a_missing_path_fails_cleanly(): void
    {
        $this->assertSame(1, Artisan::call('foods:import-usda', ['path' => base_path('tests/fixtures/does-not-exist')]));
    }

    private function createSuperAdminId(): int
    {
        return User::factory()->create()->id;
    }
}
