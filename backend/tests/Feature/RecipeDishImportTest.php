<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Food;
use App\Models\RecipeIngredient;
use Tests\Concerns\CreatesFoods;

/** foods:import-recipes: dishes computed from USDA ingredients, never typed. */
class RecipeDishImportTest extends FeatureTestCase
{
    use CreatesFoods;

    private function usda(string $fdc, array $values): Food
    {
        return $this->makeFood(['name_en' => "USDA {$fdc}", 'source' => 'usda_fdc', 'source_ref' => $fdc, 'source_license' => 'CC0'] + $values);
    }

    private function file(array $dishes): string
    {
        $path = tempnam(sys_get_temp_dir(), 'omr_recipes_');
        file_put_contents($path, json_encode(['dishes' => $dishes], JSON_UNESCAPED_UNICODE));

        return $path;
    }

    private function dish(array $overrides = []): array
    {
        return array_merge([
            'slug' => 'test-rice-lentils',
            'name_en' => 'Test rice and lentils',
            'name_ar' => 'أرز وعدس تجريبي',
            'category' => 'Meals, entrees, and side dishes',
            'aliases_en' => ['rice lentils test'],
            'aliases_ar' => ['رز وعدس'],
            'portion' => ['name_en' => 'plate', 'name_ar' => 'طبق', 'grams' => 300],
            'recipe_note' => 'test recipe',
            'ingredients' => [['fdc_id' => 1001, 'grams' => 300], ['fdc_id' => 1002, 'grams' => 100]],
        ], $overrides);
    }

    protected function setUp(): void
    {
        parent::setUp();
        // Energy-consistent fixtures (4/4/9).
        $this->usda('1001', ['kcal' => 130, 'protein_g' => 2.7, 'carbs_g' => 28, 'fat_g' => 0.3, 'fiber_g' => 0.4, 'sodium_mg' => 1]);
        $this->usda('1002', ['kcal' => 116, 'protein_g' => 9, 'carbs_g' => 20, 'fat_g' => 0.4, 'fiber_g' => 8, 'sodium_mg' => 2]);
    }

    public function test_dry_run_writes_nothing_and_apply_computes_values_from_ingredients(): void
    {
        $file = $this->file([$this->dish()]);
        $before = Food::count();

        $this->artisan('foods:import-recipes', ['--file' => $file])->assertSuccessful();
        $this->assertSame($before, Food::count());

        $this->artisan('foods:import-recipes', ['--file' => $file, '--apply' => true])->assertSuccessful();
        $dish = Food::query()->where('name_en', 'Test rice and lentils')->firstOrFail();

        // (130*300 + 116*100) / 400 = 126.5 kcal per 100 g.
        $this->assertEqualsWithDelta(126.5, (float) $dish->kcal, 0.01);
        $this->assertEqualsWithDelta(4.28, (float) $dish->protein_g, 0.01);
        $this->assertSame('recipe', $dish->kind->value);
        $this->assertSame('calculated', $dish->data_quality->value);
        $this->assertSame('recipe', $dish->source->value);
        $this->assertNull($dish->reviewed_at);
        $this->assertSame(2, RecipeIngredient::query()->where('recipe_id', $dish->id)->count());
        $this->assertSame(['pending', 'pending'], $dish->aliases()->pluck('status')->map(fn ($s) => $s instanceof \BackedEnum ? $s->value : $s)->all());
        $this->assertSame(1, $dish->portions()->where('is_default', true)->count());
        // PostgreSQL CHECK food_portions_source_check allows usda_fdc/admin/owner_dataset only.
        $this->assertContains($dish->portions()->value('source'), ['usda_fdc', 'admin', 'owner_dataset']);
        $this->assertTrue(AuditLog::query()->where('action', 'foods.recipe_dataset_imported')->exists());

        // Idempotent.
        $this->artisan('foods:import-recipes', ['--file' => $file, '--apply' => true])->assertSuccessful();
        $this->assertSame(1, Food::query()->where('name_en', 'Test rice and lentils')->count());
    }

    public function test_missing_ingredients_and_taken_names_are_skipped_and_reported(): void
    {
        $this->makeFood(['name_en' => 'Already here']);
        $file = $this->file([
            $this->dish(['slug' => 'needs-missing', 'name_en' => 'Needs missing', 'ingredients' => [['fdc_id' => 999999, 'grams' => 100]]]),
            $this->dish(['slug' => 'name-taken', 'name_en' => 'Already here']),
        ]);

        $this->artisan('foods:import-recipes', ['--file' => $file, '--apply' => true])
            ->expectsOutputToContain('999999')
            ->expectsOutputToContain('another live food is already named')
            ->assertSuccessful();

        $this->assertSame(0, Food::query()->where('kind', 'recipe')->count());
    }

    public function test_inactive_or_non_usda_ingredients_do_not_count(): void
    {
        Food::query()->where('source_ref', '1002')->update(['is_active' => false]);
        $this->artisan('foods:import-recipes', ['--file' => $this->file([$this->dish()]), '--apply' => true])->assertSuccessful();

        $this->assertSame(0, Food::query()->where('kind', 'recipe')->count());
    }

    public function test_invalid_rows_fail_without_writing(): void
    {
        foreach ([
            $this->dish(['name_ar' => 'No arabic']),
            $this->dish(['ingredients' => [['fdc_id' => 1001, 'grams' => 100], ['fdc_id' => 1001, 'grams' => 50]]]),
            $this->dish(['name_en' => '=HYPERLINK("x")']),
            $this->dish(['aliases_en' => [' =HYPERLINK("x")']]),
            $this->dish(['recipe_note' => '@SUM(A1)']),
            $this->dish(['portion' => ['name_en' => '+cmd', 'name_ar' => 'طبق', 'grams' => 300]]),
            $this->dish(['category' => "\t=1+1"]),
            $this->dish(['ingredients' => [['fdc_id' => 1001, 'grams' => 0]]]),
        ] as $dish) {
            $this->artisan('foods:import-recipes', ['--file' => $this->file([$dish]), '--apply' => true])->assertFailed();
        }
        $this->assertSame(0, Food::query()->where('kind', 'recipe')->count());
    }

    public function test_shipped_dataset_is_valid_and_lists_only_sr_legacy_ingredients(): void
    {
        // On a catalogue without SR Legacy every dish is reported as missing ingredients, but none is invalid.
        $this->artisan('foods:import-recipes')->expectsOutputToContain('import SR Legacy first')->assertSuccessful();
    }
}
