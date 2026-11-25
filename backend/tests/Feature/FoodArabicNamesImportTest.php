<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Food;
use App\Models\FoodPortion;
use App\Support\Catalog\FoodCategoryNames;
use App\Support\Text\FoodTextNormalizer;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesFoods;
use Tests\Concerns\CreatesUsers;

/**
 * foods:import-arabic-names and foods:export-names (2026-11-22, Arabic food library): names only, never nutrition;
 * English-name guard; admin-typed names kept; formula-injection and Arabic-script validation; integrity snapshot;
 * search by Arabic and English names; shipped data files complete and valid.
 */
class FoodArabicNamesImportTest extends FeatureTestCase
{
    use CreatesFoods;
    use CreatesUsers;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = storage_path('framework/testing/arabic-names-'.uniqid());
        File::ensureDirectoryExists($this->dir);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function usdaFood(string $ref, string $nameEn, array $attributes = []): Food
    {
        return $this->makeFood($attributes + ['name_en' => $nameEn, 'source' => 'usda_fdc', 'source_ref' => $ref, 'source_note' => 'USDA FoodData Central foundation_food '.$ref,
            'category' => 'Fruits and Fruit Juices', 'kcal' => 52.13, 'protein_g' => 0.26, 'carbs_g' => 13.81, 'fat_g' => 0.17, 'fiber_g' => 2.4, 'sodium_mg' => 1]);
    }

    /** @param  list<list<string>>  $rows */
    private function foodsFile(array $rows, string $name = 'foods.csv'): string
    {
        $lines = ["# comment line\n", "source,source_ref,name_en,name_ar,confidence,note\n"];
        foreach ($rows as $row) {
            $lines[] = implode(',', array_map(fn ($c) => '"'.str_replace('"', '""', $c).'"', $row))."\n";
        }
        File::put($this->dir.'/'.$name, implode('', $lines));

        return $this->dir.'/'.$name;
    }

    /** @param  list<list<string>>  $rows */
    private function portionsFile(array $rows): string
    {
        $lines = ["name_en,name_ar,confidence,note\n"];
        foreach ($rows as $row) {
            $lines[] = implode(',', array_map(fn ($c) => '"'.str_replace('"', '""', $c).'"', $row))."\n";
        }
        File::put($this->dir.'/portions.csv', implode('', $lines));

        return $this->dir.'/portions.csv';
    }

    /** @return array{0: int, 1: array<string, int>, 2: string} exit code, metrics, output */
    private function import(string $foods, ?string $portions = null, array $options = []): array
    {
        $code = Artisan::call('foods:import-arabic-names', ['foods' => $foods, '--portions' => $portions ?? 'none'] + $options);
        $output = Artisan::output();
        $metrics = [];
        foreach (explode("\n", $output) as $line) {
            if (preg_match('/^\|\s*([a-z][a-z ]*[a-z])\s*\|\s*(\d+)\s*\|\s*$/', $line, $m)) {
                $metrics[$m[1]] = (int) $m[2];
            }
        }

        return [$code, $metrics, $output];
    }

    /** @return array<string, mixed> every column except the Arabic names and timestamps */
    private function protectedColumns(Food $food): array
    {
        $row = (array) DB::table('foods')->where('id', $food->id)->first();
        unset($row['name_ar'], $row['name_ar_normalized'], $row['updated_at']);

        return $row;
    }

    public function test_dry_run_reports_but_writes_nothing(): void
    {
        $apple = $this->usdaFood('1750340', 'Apples, fuji, with skin, raw');
        $file = $this->foodsFile([['usda_fdc', '1750340', 'Apples, fuji, with skin, raw', 'تفاح فوجي، بالقشر، طازج', 'high', '']]);

        [$code, $metrics, $output] = $this->import($file);

        $this->assertSame(0, $code, $output);
        $this->assertSame(1, $metrics['foods to update']);
        $this->assertSame(0, $metrics['foods updated']);
        $this->assertNull($apple->fresh()->name_ar);
        $this->assertSame(0, AuditLog::query()->where('action', 'foods.arabic_names_imported')->count());
        $this->assertStringContainsString('Dry run', $output);
    }

    public function test_apply_writes_only_the_arabic_name_and_its_normalized_form(): void
    {
        $apple = $this->usdaFood('1750340', 'Apples, fuji, with skin, raw');
        $before = $this->protectedColumns($apple);
        $file = $this->foodsFile([['usda_fdc', '1750340', 'Apples, fuji, with skin, raw', 'تفّاح فوجي، بالقشر، طازج', 'high', '']]);

        [$code, $metrics, $output] = $this->import($file, null, ['--apply' => true]);

        $this->assertSame(0, $code, $output);
        $this->assertSame(1, $metrics['foods updated']);
        $apple->refresh();
        $this->assertSame('تفّاح فوجي، بالقشر، طازج', $apple->name_ar);
        $this->assertSame(FoodTextNormalizer::normalize('تفّاح فوجي، بالقشر، طازج'), $apple->name_ar_normalized);
        $this->assertSame('تفاح فوجي بالقشر طازج', $apple->name_ar_normalized, 'diacritics and punctuation are normalized away');
        $this->assertSame($before, $this->protectedColumns($apple), 'nutrition, English name, category and provenance are untouched');
        $this->assertStringContainsString('fingerprint foods_nutrition: IDENTICAL', $output);
        $this->assertSame(1, AuditLog::query()->where('action', 'foods.arabic_names_imported')->count());
    }

    public function test_a_changed_english_name_is_skipped_never_given_a_stale_translation(): void
    {
        $apple = $this->usdaFood('1750340', 'Apples, fuji, with skin, raw (revised)');
        $file = $this->foodsFile([['usda_fdc', '1750340', 'Apples, fuji, with skin, raw', 'تفاح فوجي، بالقشر، طازج', 'high', '']]);

        [, $metrics, $output] = $this->import($file, null, ['--apply' => true]);

        $this->assertSame(1, $metrics['foods english changed']);
        $this->assertSame(0, $metrics['foods updated']);
        $this->assertNull($apple->fresh()->name_ar);
        $this->assertStringContainsString('translate it again', $output);
    }

    public function test_an_existing_arabic_name_is_kept_unless_overwrite(): void
    {
        $apple = $this->usdaFood('1750340', 'Apples, fuji, with skin, raw', ['name_ar' => 'تفاح فوجي']);
        $file = $this->foodsFile([['usda_fdc', '1750340', 'Apples, fuji, with skin, raw', 'تفاح فوجي، بالقشر، طازج', 'high', '']]);

        [, $metrics] = $this->import($file, null, ['--apply' => true]);
        $this->assertSame(1, $metrics['foods kept existing']);
        $this->assertSame('تفاح فوجي', $apple->fresh()->name_ar);

        [, $metrics] = $this->import($file, null, ['--apply' => true, '--overwrite' => true]);
        $this->assertSame(1, $metrics['foods updated']);
        $this->assertSame('تفاح فوجي، بالقشر، طازج', $apple->fresh()->name_ar);
    }

    public function test_invalid_rows_are_rejected_and_reported(): void
    {
        $this->usdaFood('1', 'Food one');
        $this->usdaFood('2', 'Food two');
        $this->usdaFood('3', 'Food three');
        $file = $this->foodsFile([
            ['usda_fdc', '1', 'Food one', 'Apple', 'high', ''],                    // no Arabic letters
            ['usda_fdc', '2', 'Food two', '=HYPERLINK("x")تفاح', 'high', ''],     // formula injection
            ['nowhere', '3', 'Food three', 'تفاح', 'high', ''],                    // unknown source
            ['usda_fdc', '3', 'Food three', 'تفاح', 'medium', ''],                 // medium without a reason
            ['usda_fdc', '9', 'Not in catalogue', 'تفاح', 'high', ''],             // valid row, unknown food
        ]);

        [$code, $metrics, $output] = $this->import($file, null, ['--apply' => true]);

        $this->assertSame(0, $code, $output);
        $this->assertSame(5, $metrics['food rows read']);
        $this->assertSame(4, $metrics['food rows invalid']);
        $this->assertSame(1, $metrics['foods unknown']);
        $this->assertSame(0, $metrics['foods updated']);
        $this->assertSame(0, Food::query()->whereNotNull('name_ar')->count());
        $this->assertStringContainsString('contains no Arabic letters', $output);
        $this->assertStringContainsString('formula character', $output);
    }

    public function test_portion_labels_apply_by_exact_english_name_and_never_change_grams(): void
    {
        $apple = $this->usdaFood('1750340', 'Apples, fuji, with skin, raw');
        $cup = $this->makePortion($apple, '1 cup (slices)', 109);
        $racc = $this->makePortion($apple, '1 serving (RACC)', 242, true);
        $other = $this->makePortion($apple, '1 apple, huge', 300);
        $foods = $this->foodsFile([['usda_fdc', '1750340', 'Apples, fuji, with skin, raw', 'تفاح فوجي، بالقشر، طازج', 'high', '']]);
        $portions = $this->portionsFile([
            ['1 cup (slices)', '1 كوب (شرائح)', 'high', ''],
            ['1 serving (RACC)', '1 حصة مرجعية (RACC)', 'high', 'acronym kept'],
            ['1 bunch', '1 حزمة', 'high', ''],
        ]);

        [$code, $metrics, $output] = $this->import($foods, $portions, ['--apply' => true]);

        $this->assertSame(0, $code, $output);
        $this->assertSame(2, $metrics['portions updated']);
        $this->assertSame(1, $metrics['catalogue portions without label']);
        $this->assertSame(1, $metrics['portion labels unused']);
        $this->assertSame('1 كوب (شرائح)', $cup->fresh()->name_ar);
        $this->assertSame('1 حصة مرجعية (RACC)', $racc->fresh()->name_ar);
        $this->assertNull($other->fresh()->name_ar);
        $this->assertEquals(109.0, $cup->fresh()->grams);
        $this->assertEquals(242.0, $racc->fresh()->grams);
        $this->assertTrue($racc->fresh()->is_default);
        $this->assertStringContainsString('fingerprint portions_protected_columns: IDENTICAL', $output);
    }

    public function test_a_second_run_is_idempotent(): void
    {
        $this->usdaFood('1750340', 'Apples, fuji, with skin, raw');
        $file = $this->foodsFile([['usda_fdc', '1750340', 'Apples, fuji, with skin, raw', 'تفاح فوجي، بالقشر، طازج', 'high', '']]);

        $this->import($file, null, ['--apply' => true]);
        [, $metrics] = $this->import($file, null, ['--apply' => true]);

        $this->assertSame(0, $metrics['foods updated']);
        $this->assertSame(1, $metrics['foods unchanged']);
        $this->assertSame(1, Food::query()->count(), 'no duplicate food is ever created');
    }

    public function test_foods_are_searchable_by_arabic_and_english_names_after_the_import(): void
    {
        Sanctum::actingAs($this->createTrainee());
        $milk = $this->usdaFood('2257045', 'Almond milk, unsweetened, plain, refrigerated', ['category' => 'Beverages']);
        $chicken = $this->usdaFood('2646170', 'Chicken, breast, boneless, skinless, raw', ['category' => 'Poultry Products']);
        $peach = $this->usdaFood('325430', 'Peaches, yellow, raw');
        $file = $this->foodsFile([
            ['usda_fdc', '2257045', 'Almond milk, unsweetened, plain, refrigerated', 'حليب لوز، غير محلّى، سادة، مبرد', 'high', ''],
            ['usda_fdc', '2646170', 'Chicken, breast, boneless, skinless, raw', 'صدر دجاج، منزوع العظم والجلد، نيء', 'high', ''],
            ['usda_fdc', '325430', 'Peaches, yellow, raw', 'خوخ أصفر (دراق)، طازج', 'medium', 'regional synonym added'],
        ]);
        $this->import($file, null, ['--apply' => true]);

        $ids = fn (string $q, string $locale = 'ar') => collect($this->getJson('/api/v1/foods?q='.urlencode($q).'&locale='.$locale)->assertOk()->json('data'))->pluck('id')->all();

        $this->assertContains($chicken->id, $ids('صدر دجاج'), 'Arabic name');
        $this->assertContains($chicken->id, $ids('صدر الدجاج'), 'definite article in the query');
        $this->assertContains($milk->id, $ids('حليب'), 'one word of a longer Arabic name');
        $this->assertContains($milk->id, $ids('الحليب'), 'definite article in the query');
        $this->assertContains($peach->id, $ids('دراق'), 'regional synonym inside the Arabic name');
        $this->assertContains($peach->id, $ids('خوخ'));
        $this->assertContains($peach->id, $ids('خوخ اصفر'), 'alef-hamza spelling variants are normalized');
        $this->assertContains($chicken->id, $ids('chicken breast', 'en'), 'English name');
        $this->assertContains($milk->id, $ids('almond', 'ar'), 'English names are searched in the Arabic UI too');
        $this->assertNotContains($milk->id, $ids('صدر دجاج'));

        $food = collect($this->getJson('/api/v1/foods?q='.urlencode('صدر دجاج').'&locale=ar')->json('data'))->firstWhere('id', $chicken->id);
        $this->assertSame('Chicken, breast, boneless, skinless, raw', $food['name_en']);
        $this->assertSame('صدر دجاج، منزوع العظم والجلد، نيء', $food['name_ar']);
        $this->assertSame('Poultry Products', $food['category']);
        $this->assertSame('منتجات الدواجن', $food['category_ar']);
    }

    public function test_a_usda_reimport_never_overwrites_arabic_names(): void
    {
        $this->assertSame(0, Artisan::call('foods:import-usda', ['path' => base_path('tests/fixtures/usda'), '--apply' => true]), Artisan::output());
        $chicken = Food::query()->where('source_ref', '171705')->firstOrFail();
        $chicken->forceFill(['name_ar' => 'صدر دجاج، نيء', 'name_ar_normalized' => FoodTextNormalizer::normalize('صدر دجاج، نيء')])->save();
        FoodPortion::query()->where('food_id', $chicken->id)->update(['name_ar' => '1 كوب (مقطّع)']);

        $this->assertSame(0, Artisan::call('foods:import-usda', ['path' => base_path('tests/fixtures/usda'), '--apply' => true]), Artisan::output());

        $chicken->refresh();
        $this->assertSame('صدر دجاج، نيء', $chicken->name_ar);
        $this->assertSame('صدر دجاج نيء', $chicken->name_ar_normalized);
        $this->assertSame(['1 كوب (مقطّع)'], FoodPortion::query()->where('food_id', $chicken->id)->pluck('name_ar')->unique()->values()->all());
    }

    public function test_the_shipped_data_files_are_complete_valid_and_unique(): void
    {
        [$code, $metrics, $output] = $this->import(database_path('data/food_names_ar.csv'), database_path('data/food_portion_names_ar.csv'));

        $this->assertSame(0, $code, $output);
        $this->assertSame(374, $metrics['food rows read'], 'one row per catalogue food (Foundation Foods 2026-10-29)');
        $this->assertSame(0, $metrics['food rows invalid'], $output);
        $this->assertSame(76, $metrics['portion rows read'], 'one label per distinct USDA portion description');
        $this->assertSame(0, $metrics['portion rows invalid'], $output);
        $this->assertSame(374, $metrics['foods unknown'], 'the test database has no catalogue, so every valid row is reported unknown');

        $rows = array_map('str_getcsv', array_values(array_filter(
            file(database_path('data/food_names_ar.csv'), FILE_IGNORE_NEW_LINES),
            fn ($l) => $l !== '' && ! str_starts_with($l, '#')
        )));
        array_shift($rows);
        $this->assertCount(374, array_unique(array_column($rows, 1)), 'no duplicate FDC ids');
        foreach ($rows as $row) {
            $this->assertMatchesRegularExpression('/\p{Arabic}/u', $row[3], "row {$row[1]} has an Arabic name");
            $this->assertDoesNotMatchRegularExpression('/^\s|\s$/u', $row[3], "row {$row[1]} is trimmed");
        }

        // The 19 categories of the current catalogue (export 2026-11-22) all have an Arabic label.
        foreach (['Baked Products', 'Beef Products', 'Beverages', 'Cereal Grains and Pasta', 'Dairy and Egg Products', 'Fats and Oils',
            'Finfish and Shellfish Products', 'Fruits and Fruit Juices', 'Lamb, Veal, and Game Products', 'Legumes and Legume Products',
            'Nut and Seed Products', 'Pork Products', 'Poultry Products', 'Restaurant Foods', 'Sausages and Luncheon Meats',
            'Soups, Sauces, and Gravies', 'Spices and Herbs', 'Sweets', 'Vegetables and Vegetable Products'] as $category) {
            $this->assertNotNull(FoodCategoryNames::arabic($category), $category);
        }
    }

    public function test_export_writes_csv_and_integrity_files_and_changes_nothing(): void
    {
        $apple = $this->usdaFood('1750340', 'Apples, fuji, with skin, raw');
        $this->makePortion($apple, '1 cup (slices)', 109);
        $before = $this->protectedColumns($apple);
        $dir = $this->dir.'/export';

        $code = Artisan::call('foods:export-names', ['--dir' => $dir]);

        $this->assertSame(0, $code, Artisan::output());
        $foods = array_map('str_getcsv', file($dir.'/foods.csv', FILE_IGNORE_NEW_LINES));
        $this->assertSame("\u{FEFF}id", $foods[0][0]);
        $this->assertSame('Apples, fuji, with skin, raw', $foods[1][7]);
        $this->assertCount(2, file($dir.'/portions.csv', FILE_IGNORE_NEW_LINES));
        $integrity = json_decode((string) file_get_contents($dir.'/integrity.json'), true);
        $this->assertSame(1, $integrity['counts']['foods_total']);
        $this->assertSame(1, $integrity['counts']['foods_missing_name_ar']);
        $this->assertSame(64, strlen($integrity['fingerprints']['foods_nutrition']));
        $this->assertSame($before, $this->protectedColumns($apple));
        $this->assertNull($apple->fresh()->name_ar);

        $this->assertSame(1, Artisan::call('foods:export-names', ['--dir' => $dir]), 'an existing directory is never overwritten');
    }

    public function test_category_labels_and_localized_names_follow_the_locale(): void
    {
        $food = $this->usdaFood('1750340', 'Apples, fuji, with skin, raw', ['name_ar' => 'تفاح فوجي، بالقشر، طازج']);
        $plain = $this->usdaFood('1', 'Mystery food', ['category' => 'Something new']);

        $this->assertSame('الفواكه وعصائرها', FoodCategoryNames::label('Fruits and Fruit Juices', 'ar'));
        $this->assertSame('الفواكه وعصائرها', FoodCategoryNames::label('  fruits and fruit juices ', 'ar'));
        $this->assertSame('Fruits and Fruit Juices', FoodCategoryNames::label('Fruits and Fruit Juices', 'en'));
        $this->assertSame('Something new', FoodCategoryNames::label('Something new', 'ar'), 'unknown categories fall back to the stored text');
        $this->assertNull(FoodCategoryNames::arabic('Something new'));

        $this->assertSame('تفاح فوجي، بالقشر، طازج', $food->localizedName('ar'));
        $this->assertSame('Apples, fuji, with skin, raw', $food->localizedName('en'));
        $this->assertSame('Mystery food', $plain->localizedName('ar'), 'no Arabic name: English is shown');
        app()->setLocale('ar');
        $this->assertSame('الفواكه وعصائرها', $food->localizedCategory());
    }
}
