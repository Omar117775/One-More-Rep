<?php

namespace Tests\Integration;

use App\Models\Food;
use App\Services\Nutrition\Food\FoodArabicNameImporter;
use App\Services\Nutrition\Food\FoodSearch;
use Tests\Concerns\CreatesFoods;

/**
 * PostgreSQL-only: the shipped Arabic names (database/data/food_names_ar.csv) applied through the real importer on a
 * USDA-style catalogue, then searched with pg_trgm: Arabic names, unfinished words, definite article, spelling variants,
 * English names in both locales. Also proves the integrity snapshot is stable on PostgreSQL decimals.
 */
class FoodArabicSearchPgTest extends IntegrationTestCase
{
    use CreatesFoods;

    /** @var array<string, Food> */
    private array $f = [];

    protected function setUp(): void
    {
        parent::setUp();

        $catalog = [
            'oats' => ['2346396', 'Oats, whole grain, rolled, old fashioned', 'Cereal Grains and Pasta'],
            'chicken' => ['2646170', 'Chicken, breast, boneless, skinless, raw', 'Poultry Products'],
            'almond_milk' => ['2257045', 'Almond milk, unsweetened, plain, refrigerated', 'Beverages'],
            'apple' => ['1750340', 'Apples, fuji, with skin, raw', 'Fruits and Fruit Juices'],
            'strawberries' => ['2346409', 'Strawberries, raw', 'Fruits and Fruit Juices'],
            'tuna' => ['334194', 'Fish, tuna, light, canned in water, drained solids', 'Finfish and Shellfish Products'],
            'peach' => ['325430', 'Peaches, yellow, raw', 'Fruits and Fruit Juices'],
            'lentils' => ['2644283', 'Lentils, dry', 'Legumes and Legume Products'],
            'rice' => ['2512381', 'Rice, white, long grain, unenriched, raw', 'Cereal Grains and Pasta'],
        ];
        foreach ($catalog as $key => [$ref, $name, $category]) {
            $this->f[$key] = $this->makeFood(['name_en' => $name, 'category' => $category, 'source' => 'usda_fdc', 'source_ref' => $ref,
                'source_note' => 'USDA FoodData Central foundation_food '.$ref, 'kcal' => 123.45, 'protein_g' => 6.78, 'carbs_g' => 9.1, 'fat_g' => 2.34]);
        }

        $stats = app(FoodArabicNameImporter::class)->run(database_path('data/food_names_ar.csv'), null, true);
        $this->assertSame(count($catalog), $stats['foods_updated']);
        $this->assertSame(0, $stats['food_rows_invalid']);
        $this->assertSame($stats['integrity']['before']['fingerprints'], $stats['integrity']['after']['fingerprints']);
    }

    /** @return list<int> */
    private function ids(string $q, ?string $locale = 'ar'): array
    {
        return app(FoodSearch::class)->query(['q' => $q, 'locale' => $locale])->pluck('foods.id')->all();
    }

    public function test_the_shipped_arabic_names_are_stored_with_normalized_forms_and_unchanged_nutrition(): void
    {
        $oats = $this->f['oats']->fresh();

        $this->assertSame('شوفان، حبوب كاملة، رقائق تقليدية', $oats->name_ar);
        $this->assertSame('شوفان حبوب كامله رقايق تقليديه', $oats->name_ar_normalized, 'ة→ه and ئ→ي, punctuation removed');
        $this->assertSame('Oats, whole grain, rolled, old fashioned', $oats->name_en);
        $this->assertEquals(123.45, $oats->kcal);
        $this->assertEquals(6.78, $oats->protein_g);
    }

    public function test_arabic_names_are_found_whole_partial_with_article_and_spelling_variants(): void
    {
        $this->assertContains($this->f['oats']->id, $this->ids('شوفان'));
        $this->assertContains($this->f['oats']->id, $this->ids('شوفا'), 'unfinished word (pg_trgm)');
        $this->assertContains($this->f['strawberries']->id, $this->ids('فراوله'), 'taa marbuta typed as haa');
        $this->assertContains($this->f['strawberries']->id, $this->ids('الفراولة'), 'definite article');
        $this->assertContains($this->f['chicken']->id, $this->ids('صدر دجاج'));
        $this->assertContains($this->f['chicken']->id, $this->ids('صدر الدجاج'), 'definite article on the second word');
        $this->assertContains($this->f['almond_milk']->id, $this->ids('حليب لوز'));
        $this->assertContains($this->f['tuna']->id, $this->ids('تونه'), 'taa marbuta typed as haa');
        $this->assertContains($this->f['peach']->id, $this->ids('دراق'), 'regional synonym in the Arabic name');
        $this->assertContains($this->f['lentils']->id, $this->ids('عدس'));
        $this->assertContains($this->f['rice']->id, $this->ids('ارز ابيض'), 'hamza-less spelling');
        $this->assertContains($this->f['apple']->id, $this->ids('تفاح فوجي'));

        $this->assertNotContains($this->f['chicken']->id, $this->ids('شوفان'));
        $this->assertNotContains($this->f['oats']->id, $this->ids('تفاح'));
    }

    public function test_english_names_still_work_in_both_locales(): void
    {
        foreach (['ar', 'en', null] as $locale) {
            $this->assertContains($this->f['oats']->id, $this->ids('rolled oats', $locale));
            $this->assertContains($this->f['chicken']->id, $this->ids('chicken breast', $locale));
            $this->assertContains($this->f['strawberries']->id, $this->ids('strawbery', $locale), 'English typo (pg_trgm)');
        }
    }
}
