<?php

namespace Tests\Integration;

use App\Models\Food;
use App\Services\AI\FoodParse\FoodMatcher;
use App\Services\Nutrition\Food\FoodSearch;
use Tests\Concerns\CreatesFoods;

/** PostgreSQL-only: pg_trgm word_similarity typo tolerance and the full ranking on a USDA-style catalog. */
class FoodSearchPgTest extends IntegrationTestCase
{
    use CreatesFoods;

    /** @var array<string, Food> */
    private array $f = [];

    protected function setUp(): void
    {
        parent::setUp();

        $catalog = [
            'chicken_raw' => ['Chicken, breast, boneless, skinless, raw', 'Poultry Products'],
            'chicken_cooked' => ['Chicken, broiler or fryers, breast, skinless, boneless, meat only, cooked, braised', 'Poultry Products'],
            'lunchmeat' => ['Lunchmeat, chicken breast, sliced', 'Sausages and Luncheon Meats'],
            'rice_raw' => ['Rice, white, long grain, unenriched, raw', 'Cereal Grains and Pasta'],
            'rice_puffed' => ['Rice, white, puffed', 'Cereal Grains and Pasta'],
            'rice_flour' => ['Flour, rice, white, unenriched', 'Cereal Grains and Pasta'],
            'egg_fresh' => ['Egg, whole, raw, fresh', 'Dairy and Egg Products'],
            'egg_dried' => ['Egg, yolk, dried', 'Dairy and Egg Products'],
            'eggplant' => ['Eggplant, raw', 'Vegetables and Vegetable Products'],
            'tuna_canned' => ['Fish, tuna, light, canned in water, drained solids', 'Finfish and Shellfish Products'],
            'tuna_frozen' => ['Tuna, ahi or yellowfin, frozen, wild caught', 'Finfish and Shellfish Products'],
            'tomato_puree' => ['Tomato, puree, canned', 'Vegetables and Vegetable Products'],
            'beef' => ['Beef, ground, raw', 'Beef Products'],
        ];
        foreach ($catalog as $key => [$name, $category]) {
            $this->f[$key] = $this->makeFood(['name_en' => $name, 'category' => $category]);
        }
    }

    /** @return list<int> */
    private function ids(string $q, ?string $locale = null): array
    {
        return app(FoodSearch::class)->query(['q' => $q, 'locale' => $locale])->pluck('foods.id')->all();
    }

    public function test_a_typo_in_both_words_finds_chicken_breast_foods(): void
    {
        foreach ([null, 'en', 'ar'] as $locale) {
            $ids = $this->ids('chiken brest', $locale);

            $this->assertContains($this->f['chicken_raw']->id, $ids);
            $this->assertContains($this->f['chicken_cooked']->id, $ids);
            $this->assertNotContains($this->f['beef']->id, $ids);
            $this->assertNotContains($this->f['rice_raw']->id, $ids);
        }
    }

    public function test_english_results_are_identical_for_every_locale(): void
    {
        foreach (['chicken breast cooked', 'tuna canned', 'eggs', 'white rice', 'chiken brest'] as $q) {
            $this->assertSame($this->ids($q, 'en'), $this->ids($q, 'ar'), $q);
            $this->assertSame($this->ids($q), $this->ids($q, 'ar-EG'), $q);
        }
    }

    public function test_tuna_canned_prefers_canned_tuna_and_never_surfaces_tomato(): void
    {
        $ids = $this->ids('tuna canned');

        $this->assertSame($this->f['tuna_canned']->id, $ids[0]);
        $this->assertNotContains($this->f['tomato_puree']->id, $ids);
    }

    public function test_cooked_and_raw_chicken_breast_ranking(): void
    {
        $cooked = $this->ids('Chicken breast cooked');
        $this->assertSame($this->f['chicken_cooked']->id, $cooked[0]);
        $this->assertLessThan(array_search($this->f['chicken_raw']->id, $cooked, true), array_search($this->f['lunchmeat']->id, $cooked, true));

        $this->assertSame($this->f['chicken_raw']->id, $this->ids('Chicken breast raw')[0]);
    }

    public function test_eggs_and_white_rice_ranking(): void
    {
        $eggs = $this->ids('eggs');
        $this->assertSame($this->f['egg_fresh']->id, $eggs[0]);
        $this->assertGreaterThan(0, array_search($this->f['eggplant']->id, $eggs, true));
        $this->assertGreaterThan(0, array_search($this->f['egg_dried']->id, $eggs, true));

        $rice = $this->ids('White rice');
        $this->assertSame($this->f['rice_raw']->id, $rice[0]);
        $this->assertGreaterThan(0, array_search($this->f['rice_puffed']->id, $rice, true));
        $this->assertGreaterThan(0, array_search($this->f['rice_flour']->id, $rice, true));
    }

    public function test_arabic_food_words_match_nothing_without_reviewed_aliases(): void
    {
        foreach (['صدور فراخ', 'رز مطبوخ', 'بيض مسلوق', 'تونة معلبة'] as $q) {
            $this->assertSame([], $this->ids($q, 'ar'), $q);
        }
        $this->makeAlias($this->f['tuna_canned'], 'تونة', 'ar-EG');
        $this->assertSame($this->f['tuna_canned']->id, $this->ids('تونة معلبة', 'ar')[0]);
    }

    public function test_matcher_state_safety_on_postgres(): void
    {
        $matcher = app(FoodMatcher::class);

        $this->assertNull($matcher->matchPhrase('Rice cooked')['match']);
        $this->assertSame('state_unavailable', $matcher->matchPhrase('Rice cooked')['state']['reason']);
        $this->assertSame('state_unavailable', $matcher->matchPhrase('Boiled egg')['state']['reason']);
        $this->assertSame($this->f['tuna_canned']->id, $matcher->matchPhrase('Tuna canned')['match']?->id);
        $this->assertSame($this->f['chicken_cooked']->id, $matcher->matchPhrase('Chicken breast cooked')['match']?->id);
        $this->assertSame('state_ambiguous', $matcher->matchPhrase('White rice')['state']['reason']);
        $this->assertNull($matcher->matchPhrase('chiken brest')['match'], 'a typo is never a confident match');
    }

    // Regressions found on the real Foundation catalog (2026-11-10).
    public function test_generic_cooked_never_auto_selects_a_fried_restaurant_dish(): void
    {
        $friedRice = $this->makeFood(['name_en' => 'Restaurant, Chinese, fried rice, without meat', 'category' => 'Restaurant Foods']);

        $result = app(FoodMatcher::class)->matchPhrase('Rice cooked');

        $this->assertNull($result['match']);
        $this->assertSame('state_unavailable', $result['state']['reason']);
        $this->assertContains($friedRice->id, array_map(fn ($f) => $f->id, $result['candidates']), 'still offered for an explicit choice');
    }

    public function test_fuzzy_matches_are_only_a_fallback_when_nothing_matches_the_words(): void
    {
        $turnips = $this->makeFood(['name_en' => 'Turnips, raw', 'category' => 'Vegetables and Vegetable Products']);

        $this->assertNotContains($turnips->id, $this->ids('Tuna canned'), 'tuna ~ turnips is noise when real tuna matches');
        $this->assertNotEmpty($this->ids('chiken brest'), 'typos still match when nothing matches the words');
    }

    public function test_food_parts_rank_below_the_whole_food(): void
    {
        $yolk = $this->makeFood(['name_en' => 'Eggs, Grade A, Large, egg yolk', 'category' => 'Dairy and Egg Products']);
        $white = $this->makeFood(['name_en' => 'Eggs, Grade A, Large, egg white', 'category' => 'Dairy and Egg Products']);
        $whole = $this->makeFood(['name_en' => 'Eggs, Grade A, Large, egg whole', 'category' => 'Dairy and Egg Products']);

        $ids = $this->ids('eggs');
        $this->assertLessThan(array_search($yolk->id, $ids, true), array_search($whole->id, $ids, true));
        $this->assertLessThan(array_search($white->id, $ids, true), array_search($whole->id, $ids, true));
        $this->assertContains($white->id, array_slice($this->ids('egg white'), 0, 2), 'asking for the part finds it near the top');
    }

    /** QA D15 (2026-11-11): with pg_trgm, "بيض" (eggs) must not return white beans ("فاصوليا بيضاء"). */
    public function test_arabic_eggs_do_not_match_white_beans_with_trigrams(): void
    {
        $beans = $this->makeFood(['name_en' => 'Beans, cannellini, dry', 'category' => 'Legumes and Legume Products']);
        $this->makeAlias($this->f['egg_fresh'], 'بيض', 'ar');
        $this->makeAlias($beans, 'فاصوليا بيضاء', 'ar');

        $ids = $this->ids('بيض', 'ar');
        $this->assertContains($this->f['egg_fresh']->id, $ids);
        $this->assertNotContains($beans->id, $ids);
        $this->assertContains($beans->id, $this->ids('فاصوليا', 'ar'));
    }
}
