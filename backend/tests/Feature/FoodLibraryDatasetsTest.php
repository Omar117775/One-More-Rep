<?php

namespace Tests\Feature;

use App\Models\Food;
use App\Services\Nutrition\Food\FoodAliasImporter;
use App\Services\Nutrition\Food\FoodArabicNameImporter;
use App\Services\Nutrition\Food\RecipeDishImporter;
use Illuminate\Support\Facades\Artisan;
use Tests\Concerns\CreatesFoods;

/**
 * The 2026-12-07 food library datasets: recipe files (Arab savory, sweets, Western, diet, coffee, other drinks), the SR Legacy
 * Arabic names, portion labels and Egyptian aliases, and the importer extensions they need (multiple portions, yield factor,
 * sugars and saturated fat, Atwater gate, backfill).
 */
class FoodLibraryDatasetsTest extends FeatureTestCase
{
    use CreatesFoods;

    private const RECIPE_FILES = ['arab' => 49, 'sweets' => 38, 'western' => 49, 'diet' => 37, 'coffee' => 120, 'drinks' => 57];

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

    /** @return array<string, mixed> */
    private function dish(array $overrides = []): array
    {
        return array_merge([
            'slug' => 'test-rice-bake', 'name_en' => 'Test rice bake', 'name_ar' => 'أرز مخبوز تجريبي', 'category' => 'Baked products',
            'aliases_en' => ['rice bake'], 'aliases_ar' => ['رز مخبوز'],
            'portions' => [['name_en' => 'medium', 'name_ar' => 'وسط', 'grams' => 200], ['name_en' => 'small', 'name_ar' => 'صغير', 'grams' => 120]],
            'recipe_note' => 'test recipe',
            'ingredients' => [['fdc_id' => 2001, 'grams' => 100], ['fdc_id' => 2002, 'grams' => 100]],
        ], $overrides);
    }

    private function seedIngredients(): void
    {
        // Energy-consistent fixtures (4/4/9), with sugars and saturated fat.
        $this->usda('2001', ['kcal' => 130, 'protein_g' => 2.7, 'carbs_g' => 28, 'fat_g' => 0.3, 'fiber_g' => 0.4, 'sodium_mg' => 1, 'sugars_g' => 0.1, 'sat_fat_g' => 0.1]);
        $this->usda('2002', ['kcal' => 200, 'protein_g' => 10, 'carbs_g' => 30, 'fat_g' => 4.4, 'fiber_g' => 2, 'sodium_mg' => 100, 'sugars_g' => 10, 'sat_fat_g' => 2]);
    }

    public function test_yield_factor_multiple_portions_sugars_and_saturated_fat_are_calculated(): void
    {
        $this->seedIngredients();
        // Listed 200 g, finished weight 160 g: every value is scaled by 200 / 160 = 1.25.
        $file = $this->file([$this->dish(['yield_g' => 160])]);

        $this->artisan('foods:import-recipes', ['--file' => $file, '--apply' => true])->assertSuccessful();

        $dish = Food::query()->where('name_en', 'Test rice bake')->firstOrFail();
        $this->assertEqualsWithDelta(165 * 1.25, (float) $dish->kcal, 0.01);
        $this->assertEqualsWithDelta(6.35 * 1.25, (float) $dish->protein_g, 0.01);
        $this->assertEqualsWithDelta(5.05 * 1.25, (float) $dish->sugars_g, 0.01);
        $this->assertEqualsWithDelta(1.05 * 1.25, (float) $dish->sat_fat_g, 0.01);
        $this->assertSame(['medium' => true, 'small' => false], $dish->portions()->orderBy('id')->get()->mapWithKeys(fn ($p) => [$p->name_en => (bool) $p->is_default])->all());
        $this->assertSame(1, $dish->portions()->where('is_default', true)->count());

        $this->artisan('foods:import-recipes', ['--file' => $file, '--apply' => true])->assertSuccessful();
        $this->assertSame(1, Food::query()->where('name_en', 'Test rice bake')->count());
    }

    public function test_an_unknown_ingredient_value_leaves_sugars_null_rather_than_zero(): void
    {
        $this->seedIngredients();
        Food::query()->where('source_ref', '2002')->update(['sugars_g' => null]);

        $this->artisan('foods:import-recipes', ['--file' => $this->file([$this->dish()]), '--apply' => true])->assertSuccessful();

        $dish = Food::query()->where('name_en', 'Test rice bake')->firstOrFail();
        $this->assertNull($dish->sugars_g);
        $this->assertNotNull($dish->sat_fat_g);
    }

    public function test_a_recipe_failing_the_atwater_gate_is_rejected_and_listed(): void
    {
        $this->usda('2003', ['kcal' => 500, 'protein_g' => 1, 'carbs_g' => 1, 'fat_g' => 1, 'fiber_g' => 0, 'sodium_mg' => 1]);
        $file = $this->file([$this->dish(['slug' => 'impossible-energy', 'name_en' => 'Impossible energy', 'ingredients' => [['fdc_id' => 2003, 'grams' => 100]]])]);

        $this->artisan('foods:import-recipes', ['--file' => $file, '--apply' => true])
            ->expectsOutputToContain('is not consistent with its macros')
            ->assertSuccessful();

        $this->assertSame(0, Food::query()->where('kind', 'recipe')->count());
    }

    public function test_an_old_recipe_dish_without_sugars_is_backfilled_once_and_nothing_else_changes(): void
    {
        $this->seedIngredients();
        $file = $this->file([$this->dish()]);
        $this->artisan('foods:import-recipes', ['--file' => $file, '--apply' => true])->assertSuccessful();
        $dish = Food::query()->where('name_en', 'Test rice bake')->firstOrFail();
        $kcal = (float) $dish->kcal;
        $dish->forceFill(['sugars_g' => null, 'sat_fat_g' => null])->save();

        $this->artisan('foods:import-recipes', ['--file' => $file])->assertSuccessful();
        $this->assertNull($dish->fresh()->sugars_g, 'a dry run writes nothing');

        $this->artisan('foods:import-recipes', ['--file' => $file, '--apply' => true])->assertSuccessful();
        $fresh = $dish->fresh();
        $this->assertEqualsWithDelta(5.05, (float) $fresh->sugars_g, 0.01);
        $this->assertEqualsWithDelta($kcal, (float) $fresh->kcal, 0.001);

        // A reviewed dish is never touched.
        $fresh->forceFill(['sugars_g' => null, 'sat_fat_g' => null, 'reviewed_at' => now()])->save();
        $this->artisan('foods:import-recipes', ['--file' => $file, '--apply' => true])->assertSuccessful();
        $this->assertNull($fresh->fresh()->sugars_g);
    }

    public function test_duplicate_portion_names_and_bad_yield_are_invalid(): void
    {
        $this->seedIngredients();
        foreach ([
            $this->dish(['portions' => [['name_en' => 'cup', 'name_ar' => 'كوب', 'grams' => 100], ['name_en' => 'Cup', 'name_ar' => 'كوب كبير', 'grams' => 200]]]),
            $this->dish(['yield_g' => 0]),
            $this->dish(['portions' => [['name_en' => '=cmd', 'name_ar' => 'كوب', 'grams' => 100]]]),
        ] as $dish) {
            $this->artisan('foods:import-recipes', ['--file' => $this->file([$dish]), '--apply' => true])->assertFailed();
        }
        $this->assertSame(0, Food::query()->where('kind', 'recipe')->count());
    }

    public function test_the_shipped_recipe_files_are_valid_unique_and_well_formed(): void
    {
        $slugs = [];
        $names = [];
        foreach (self::RECIPE_FILES as $group => $count) {
            $path = database_path("data/recipe_dishes_{$group}.json");
            $dishes = app(RecipeDishImporter::class)->load($path);
            $this->assertCount($count, $dishes, $group);

            // On a catalogue without SR Legacy every dish is reported as missing ingredients, none as invalid.
            $this->artisan('foods:import-recipes', ['--file' => $path])->expectsOutputToContain('import SR Legacy first')->assertSuccessful();

            foreach ($dishes as $dish) {
                $this->assertArrayNotHasKey($dish['slug'], $slugs, "duplicate slug {$dish['slug']}");
                $slugs[$dish['slug']] = true;
                $key = mb_strtolower($dish['name_en']);
                $this->assertArrayNotHasKey($key, $names, "duplicate name {$dish['name_en']}");
                $names[$key] = true;
                $this->assertLessThanOrEqual(80, mb_strlen($dish['category']));
                $portions = $dish['portions'] ?? [$dish['portion']];
                $this->assertNotEmpty($portions);
                if ($group === 'coffee' && ! str_starts_with($dish['slug'], 'affogato')) {
                    $this->assertStringContainsString('Beverages', $dish['category']);
                    foreach ($portions as $portion) {
                        $this->assertMatchesRegularExpression('/\(\d+ ml\)$/', $portion['name_en'], "{$dish['slug']} portion carries its size in ml");
                        $this->assertMatchesRegularExpression('/مل\)$/u', $portion['name_ar']);
                    }
                }
                if ($group === 'drinks' && str_starts_with($dish['category'], 'Beverages')) {
                    $this->assertMatchesRegularExpression('/beverage/i', $dish['category']);
                }
            }
        }
        $this->assertCount(array_sum(self::RECIPE_FILES), $slugs);
    }

    public function test_the_shipped_sr_legacy_arabic_names_portion_labels_and_aliases_are_valid(): void
    {
        $names = app(FoodArabicNameImporter::class)->run(database_path('data/food_names_ar_sr_legacy.csv'), database_path('data/food_portion_names_ar_sr_legacy.csv'), false);
        $this->assertSame(0, $names['food_rows_invalid'], implode("\n", $names['problems']));
        $this->assertSame(0, $names['portion_rows_invalid'], implode("\n", $names['problems']));
        $this->assertGreaterThanOrEqual(500, $names['food_rows_read'], 'at least the 500 most useful SR Legacy staples');
        $this->assertCount($names['food_rows_read'] + $names['portion_rows_read'], $names['medium'], 'AI-drafted Arabic is marked medium confidence on every row');

        $aliases = app(FoodAliasImporter::class)->run(database_path('data/food_aliases_ar_sr_legacy.csv'), false);
        $this->assertSame(0, $aliases['invalid']);
        $this->assertGreaterThanOrEqual(400, $aliases['rows_read']);
        $this->assertSame($aliases['rows_read'], $aliases['unknown_fdc'], 'the test database has no catalogue');
    }

    public function test_the_foundation_names_and_aliases_files_are_still_valid(): void
    {
        $names = app(FoodArabicNameImporter::class)->run(database_path('data/food_names_ar.csv'), database_path('data/food_portion_names_ar.csv'), false);
        $this->assertSame(0, $names['food_rows_invalid']);
        $aliases = app(FoodAliasImporter::class)->run(database_path('data/food_aliases_ar.csv'), false);
        $this->assertSame(0, $aliases['invalid']);
        Artisan::call('foods:import-aliases', ['file' => database_path('data/food_aliases_ar_sr_legacy.csv')]);
        $this->assertStringContainsString('Dry run', Artisan::output());
    }
}
