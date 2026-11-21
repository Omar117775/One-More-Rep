<?php

namespace Tests\Feature;

use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesFoods;
use Tests\Concerns\CreatesUsers;

/**
 * QA D15 (2026-11-11): searching "بيض" (eggs) returned "Beans, cannellini" because its alias "فاصوليا بيضاء" (white
 * beans) contains the word "بيضاء" (white), which starts with the root "بيض". Arabic words of 3+ letters now match
 * whole words with an inflection ending only; English word prefixes and short Arabic fragments are unchanged.
 */
class FoodSearchArabicTokenTest extends FeatureTestCase
{
    use CreatesFoods;
    use CreatesUsers;

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs($this->createTrainee());
    }

    /** @return list<string> */
    private function names(string $q, string $locale = 'ar'): array
    {
        return collect($this->getJson('/api/v1/foods?q='.urlencode($q).'&locale='.$locale)->assertOk()->json('data'))
            ->pluck('name_en')->all();
    }

    public function test_eggs_in_arabic_never_return_white_beans(): void
    {
        $egg = $this->makeFood(['name_en' => 'Eggs, Grade A, Large, egg whole', 'category' => 'Dairy and Egg Products']);
        $beans = $this->makeFood(['name_en' => 'Beans, cannellini, dry', 'category' => 'Legumes and Legume Products']);
        $this->makeAlias($egg, 'بيض', 'ar');
        $this->makeAlias($egg, 'بيضة', 'ar');
        $this->makeAlias($beans, 'فاصوليا بيضاء', 'ar');

        $eggs = $this->names('بيض');
        $this->assertContains('Eggs, Grade A, Large, egg whole', $eggs);
        $this->assertNotContains('Beans, cannellini, dry', $eggs);

        // The singular "an egg" (بيضة = root + ة) still finds eggs, and the beans are still found by their own name.
        $this->assertContains('Eggs, Grade A, Large, egg whole', $this->names('بيضة'));
        $this->assertContains('Beans, cannellini, dry', $this->names('فاصوليا'));
        $this->assertContains('Beans, cannellini, dry', $this->names('فاصوليا بيضاء'));
    }

    public function test_white_rice_is_not_returned_for_eggs_and_definite_article_still_works(): void
    {
        $egg = $this->makeFood(['name_en' => 'Egg, whole, raw, fresh', 'category' => 'Dairy and Egg Products']);
        $rice = $this->makeFood(['name_en' => 'Rice, white, long grain, unenriched, raw', 'category' => 'Cereal Grains and Pasta']);
        $this->makeAlias($egg, 'بيض', 'ar');
        $this->makeAlias($rice, 'رز أبيض', 'ar-EG');

        $this->assertSame(['Egg, whole, raw, fresh'], $this->names('بيض'));
        // Light prefix strip (ال) keeps working with whole-word matching.
        $this->assertContains('Egg, whole, raw, fresh', $this->names('البيض'));
        $this->assertContains('Rice, white, long grain, unenriched, raw', $this->names('رز'));
    }

    public function test_short_arabic_fragments_and_english_prefixes_still_match_while_typing(): void
    {
        $chicken = $this->makeFood(['name_en' => 'Chicken, breast, boneless, skinless, raw', 'category' => 'Poultry Products']);
        $this->makeAlias($chicken, 'صدور فراخ', 'ar-EG');

        // English word prefix ("chick" → "chicken") is unchanged.
        $this->assertContains('Chicken, breast, boneless, skinless, raw', $this->names('chick', 'en'));
        // A 2-letter Arabic fragment typed so far still finds candidates.
        $this->assertContains('Chicken, breast, boneless, skinless, raw', $this->names('صد'));
        // Full Arabic words match.
        $this->assertContains('Chicken, breast, boneless, skinless, raw', $this->names('صدور فراخ'));
    }
}
