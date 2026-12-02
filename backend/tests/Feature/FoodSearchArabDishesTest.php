<?php

namespace Tests\Feature;

use App\Support\Text\FoodTextNormalizer;
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesFoods;
use Tests\Concerns\CreatesUsers;

/** Bilingual search over the imported Arab dishes: Arabic normalization, spelling variants through aliases, prefixes, names and aliases. */
class FoodSearchArabDishesTest extends FeatureTestCase
{
    use CreatesFoods;
    use CreatesUsers;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('foods:import-arab-dishes', ['--apply' => true]);
        Sanctum::actingAs($this->createTrainee());
    }

    /** @return list<string> */
    private function names(string $q, string $locale = 'en'): array
    {
        return collect($this->getJson('/api/v1/foods?q='.urlencode($q).'&locale='.$locale)->assertOk()->json('data'))
            ->pluck('name_en')->all();
    }

    private function assertFinds(string $needle, string $q, string $locale = 'en'): void
    {
        $names = $this->names($q, $locale);
        $this->assertTrue(
            collect($names)->contains(fn (string $n) => str_starts_with($n, $needle)),
            "Searching '{$q}' did not find '{$needle}'; got: ".implode(' | ', array_slice($names, 0, 8)),
        );
    }

    public function test_arabic_spelling_and_diacritic_variants(): void
    {
        foreach (['كشري', 'كشرى', 'كُشَري', 'كشـــري', 'الكشري'] as $q) {
            $this->assertFinds('Koshari', $q, 'ar');
        }
        foreach (['طعمية', 'طعميه', 'الطعمية'] as $q) {
            $this->assertFinds('Taameya (', $q, 'ar');
        }
        foreach (['شاورما', 'شاورمه'] as $q) {
            $this->assertFinds('Chicken shawarma sandwich', $q, 'ar');
            $this->assertFinds('Beef shawarma sandwich', $q, 'ar');
        }
        foreach (['كنافة', 'كنافه'] as $q) {
            $this->assertFinds('Kunafa with cheese', $q, 'ar');
        }
        foreach (['فول', 'فول مدمس'] as $q) {
            $this->assertFinds('Ful medames', $q, 'ar');
        }
        $this->assertFinds('Om Ali', 'ام علي', 'ar');
        $this->assertFinds('Om Ali', 'أم علي', 'ar');
        $this->assertFinds('Mahshi vine leaves', 'ورق عنب', 'ar');
        $this->assertFinds('Molokhia', 'ملوخيه', 'ar');
    }

    public function test_arabic_indic_digits_are_folded(): void
    {
        $this->assertSame(FoodTextNormalizer::normalize('٣٠٠ جرام كشري'), FoodTextNormalizer::normalize('300 جرام كشري'));
    }

    public function test_english_spelling_variants_through_aliases_and_case(): void
    {
        $cases = [
            'Koshari' => ['koshari', 'KOSHARI', 'koshary', 'kushari', 'Kosheri'],
            'Taameya (' => ['taameya', 'tameya', "ta'meya", 'tamiya', 'Egyptian falafel'],
            'Ful medames' => ['foul', 'ful', 'Foul Medames'],
            'Chicken shawarma sandwich' => ['shawarma', 'shawerma', 'shawerma chicken'],
            'Kunafa with cheese' => ['kunafa', 'knafeh', 'kunafeh', 'konafa'],
            'Basbousa' => ['basbousa', 'basbosa', 'basbusa'],
            'Mahshi cabbage' => ['mahshi', 'kromb mahshi'],
            'Hummus (' => ['hummus', 'houmous', 'hommos'],
            'Falafel (' => ['falafel', 'felafel'],
            'Kibbeh' => ['kibbeh', 'kubba'],
            'Tabbouleh' => ['tabbouleh', 'tabouli'],
            'Beef burger' => ['hamburger', 'cheeseburger'],
        ];
        foreach ($cases as $needle => $queries) {
            foreach ($queries as $q) {
                $this->assertFinds($needle, $q);
            }
        }
    }

    public function test_prefix_and_partial_matches(): void
    {
        $this->assertFinds('Koshari', 'kosh');
        $this->assertFinds('Basbousa', 'basbo');
        $this->assertFinds('Kunafa with cheese', 'kuna');
        $this->assertFinds('Chicken kabsa', 'kabs');
        $this->assertFinds('Molokhia', 'molo');
        $this->assertFinds('Koshari', 'كش', 'ar');
    }

    public function test_arabic_alias_and_name_both_match(): void
    {
        // name_ar of the dish
        $this->assertFinds('Baklava', 'بقلاوة', 'ar');
        // Arabic alias only (colloquial)
        $this->assertFinds('Luqaimat', 'لقمة القاضي', 'ar');
        $this->assertFinds('Koshari', 'كشري مصري', 'ar');
        $this->assertFinds('Fried chicken pieces', 'بروستد', 'ar');
    }
}
