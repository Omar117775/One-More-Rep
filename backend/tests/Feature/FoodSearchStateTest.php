<?php

namespace Tests\Feature;

use App\Models\Food;
use App\Services\AI\FoodParse\FoodMatcher;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesFoods;
use Tests\Concerns\CreatesUsers;

/**
 * Phase A/B food search over a synthetic USDA-style catalog: word-level matching, locale as preference only,
 * processed-form penalty and cooking-state safety. Arabic FOOD words match only through reviewed alias fixtures
 * (no Arabic food translation exists in code); Arabic state words are state vocabulary and always work.
 */
class FoodSearchStateTest extends FeatureTestCase
{
    use CreatesFoods;
    use CreatesUsers;

    /** @var array<string, Food> */
    private array $f = [];

    protected function setUp(): void
    {
        parent::setUp();

        $poultry = 'Poultry Products';
        $grains = 'Cereal Grains and Pasta';
        $dairyEgg = 'Dairy and Egg Products';
        $fish = 'Finfish and Shellfish Products';

        $catalog = [
            'chicken_raw' => ['Chicken, breast, boneless, skinless, raw', $poultry],
            'chicken_cooked' => ['Chicken, broiler or fryers, breast, skinless, boneless, meat only, cooked, braised', $poultry],
            'lunchmeat' => ['Lunchmeat, chicken breast, sliced', 'Sausages and Luncheon Meats'],
            'rice_raw' => ['Rice, white, long grain, unenriched, raw', $grains],
            'rice_puffed' => ['Rice, white, puffed', $grains],
            'rice_pregel' => ['White rice, flour, pre-gelatinized', $grains],
            'rice_flour' => ['Flour, rice, white, unenriched', $grains],
            'egg_fresh' => ['Egg, whole, raw, fresh', $dairyEgg],
            'egg_grade_a' => ['Eggs, Grade A, Large, egg whole', $dairyEgg],
            'egg_whole_dried' => ['Egg, whole, dried', $dairyEgg],
            'egg_yolk_dried' => ['Egg, yolk, dried', $dairyEgg],
            'eggplant' => ['Eggplant, raw', 'Vegetables and Vegetable Products'],
            'tuna_canned' => ['Fish, tuna, light, canned in water, drained solids', $fish],
            'tuna_frozen' => ['Tuna, ahi or yellowfin, frozen, wild caught', $fish],
            'tomato_puree' => ['Tomato, puree, canned', 'Vegetables and Vegetable Products'],
        ];
        foreach ($catalog as $key => [$name, $category]) {
            $this->f[$key] = $this->makeFood(['name_en' => $name, 'category' => $category]);
        }

        Sanctum::actingAs($this->createTrainee());
    }

    /** @return list<string> */
    private function names(string $q, string $locale): array
    {
        return collect($this->getJson('/api/v1/foods?q='.urlencode($q).'&locale='.$locale)->assertOk()->json('data'))->pluck('name_en')->all();
    }

    /** @return list<int> */
    private function ids(string $q, string $locale = 'en'): array
    {
        return collect($this->getJson('/api/v1/foods?q='.urlencode($q).'&locale='.$locale)->assertOk()->json('data'))->pluck('id')->all();
    }

    private function fname(string $key): string
    {
        return $this->f[$key]->name_en;
    }

    private function position(array $names, string $key): int|false
    {
        return array_search($this->fname($key), $names, true);
    }

    public function test_english_results_are_identical_for_locale_en_and_ar(): void
    {
        foreach (['Chicken breast raw', 'Chicken breast cooked', 'Rice raw', 'Rice cooked', 'Boiled egg', 'Tuna canned', 'eggs', 'White rice', 'grilled chicken'] as $query) {
            $this->assertSame($this->names($query, 'en'), $this->names($query, 'ar'), $query);
            $this->assertSame($this->names($query, 'en'), $this->names($query, 'ar-EG'), $query);
        }
        $this->assertNotEmpty($this->names('Tuna canned', 'ar'), 'the Arabic UI regression: English queries must not return nothing');
    }

    public function test_arabic_food_words_return_nothing_without_reviewed_aliases_for_both_locales(): void
    {
        foreach (['صدور فراخ', 'صدور فراخ مشوية', 'رز أبيض', 'رز مطبوخ', 'بيض مسلوق', 'تونة معلبة', 'فراخ', 'رز', 'بيض', 'تونة'] as $query) {
            $this->assertSame([], $this->names($query, 'en'), $query);
            $this->assertSame([], $this->names($query, 'ar'), $query);
        }
    }

    public function test_cooked_chicken_breast_ranks_above_raw_and_above_lunchmeat(): void
    {
        foreach (['en', 'ar'] as $locale) {
            $names = $this->names('Chicken breast cooked', $locale);

            $this->assertSame($this->fname('chicken_cooked'), $names[0]);
            $this->assertLessThan($this->position($names, 'chicken_raw'), $this->position($names, 'chicken_cooked'));
            $this->assertLessThan($this->position($names, 'chicken_raw'), $this->position($names, 'lunchmeat'), 'incompatible raw is listed last, never hidden');
            $this->assertNotFalse($this->position($names, 'chicken_raw'));
        }
    }

    public function test_raw_chicken_breast_ranks_raw_first(): void
    {
        foreach (['en', 'ar'] as $locale) {
            $names = $this->names('Chicken breast raw', $locale);

            $this->assertSame($this->fname('chicken_raw'), $names[0]);
            $this->assertSame($this->fname('chicken_cooked'), end($names), 'the cooked-state food is the least compatible');
        }
    }

    public function test_word_order_extra_words_plurals_and_stop_words_do_not_break_matching(): void
    {
        $this->assertSame($this->fname('tuna_canned'), $this->names('canned tuna', 'en')[0]);
        $this->assertSame($this->fname('tuna_canned'), $this->names('tuna in canned water', 'en')[0]);
        $this->assertContains($this->fname('chicken_raw'), $this->names('breasts chicken', 'en'));
        $this->assertContains($this->fname('rice_raw'), $this->names('rices', 'en'));
        $this->assertContains($this->fname('egg_fresh'), $this->names('Eggs with', 'en'));
    }

    public function test_canned_tuna_is_preferred_and_tomato_products_never_surface(): void
    {
        foreach (['en', 'ar'] as $locale) {
            $names = $this->names('Tuna canned', $locale);

            $this->assertSame($this->fname('tuna_canned'), $names[0]);
            $this->assertNotContains($this->fname('tomato_puree'), $names);
        }
    }

    public function test_eggs_rank_whole_egg_above_eggplant_and_dried_forms(): void
    {
        foreach (['en', 'ar'] as $locale) {
            $names = $this->names('eggs', $locale);

            $this->assertSame([$this->fname('egg_fresh'), $this->fname('egg_grade_a')], array_slice($names, 0, 2));
            foreach (['eggplant', 'egg_whole_dried', 'egg_yolk_dried'] as $later) {
                $this->assertGreaterThan(1, $this->position($names, $later), $later);
            }
        }
        // Asking for the processed form brings it back to the front.
        $this->assertContains($this->names('dried egg', 'en')[0], [$this->fname('egg_whole_dried'), $this->fname('egg_yolk_dried')]);
    }

    public function test_plain_white_rice_ranks_above_flour_and_puffed_forms(): void
    {
        foreach (['en', 'ar'] as $locale) {
            $names = $this->names('White rice', $locale);

            $this->assertSame($this->fname('rice_raw'), $names[0]);
            foreach (['rice_puffed', 'rice_pregel', 'rice_flour'] as $processed) {
                $this->assertGreaterThan(0, $this->position($names, $processed), $processed);
            }
        }
    }

    public function test_rice_cooked_lists_raw_rice_but_never_auto_selects_it(): void
    {
        foreach (['en', 'ar'] as $locale) {
            $this->assertContains($this->fname('rice_raw'), $this->names('Rice cooked', $locale), 'incompatible foods stay visible (the name shows the state)');
        }
        $result = app(FoodMatcher::class)->matchPhrase('Rice cooked');

        $this->assertNull($result['match']);
        $this->assertSame('state_unavailable', $result['state']['reason']);
        $this->assertSame('cooked', $result['state']['requested']);
        $this->assertContains($this->f['rice_raw']->id, array_map(fn (Food $f) => $f->id, $result['candidates']));
    }

    public function test_boiled_egg_never_auto_selects_dried_or_raw_egg(): void
    {
        $result = app(FoodMatcher::class)->matchPhrase('Boiled egg');

        $this->assertNull($result['match']);
        $this->assertSame('state_unavailable', $result['state']['reason']);
        $this->assertNotContains($this->f['egg_whole_dried']->id, [$result['match']?->id]);
    }

    public function test_matcher_auto_selects_only_one_state_compatible_plain_food(): void
    {
        $tuna = app(FoodMatcher::class)->matchPhrase('Tuna canned');
        $this->assertSame($this->f['tuna_canned']->id, $tuna['match']?->id);
        $this->assertNull($tuna['state']['reason']);

        $cooked = app(FoodMatcher::class)->matchPhrase('chicken breast cooked');
        $this->assertSame($this->f['chicken_cooked']->id, $cooked['match']?->id, 'raw and lunchmeat do not compete');

        $raw = app(FoodMatcher::class)->matchPhrase('chicken breast raw');
        $this->assertSame($this->f['chicken_raw']->id, $raw['match']?->id);

        $grilled = app(FoodMatcher::class)->matchPhrase('grilled chicken breast');
        $this->assertNull($grilled['match'], 'braised is not grilled');
        $this->assertSame('state_unavailable', $grilled['state']['reason']);
    }

    public function test_a_stateless_query_for_a_food_that_needs_cooking_is_ambiguous_not_auto_selected(): void
    {
        foreach (['White rice', 'rice', 'chicken breast boneless'] as $phrase) {
            $result = app(FoodMatcher::class)->matchPhrase($phrase);
            $this->assertNull($result['match'], $phrase);
        }
        $this->assertSame('state_ambiguous', app(FoodMatcher::class)->matchPhrase('White rice')['state']['reason']);
        $this->assertSame('state_ambiguous', app(FoodMatcher::class)->matchPhrase('Eggs, Grade A, Large, egg whole')['state']['reason'], 'even an exact name: eggs are not stateless');
    }

    public function test_a_requested_state_override_is_used_only_when_the_phrase_names_none(): void
    {
        $matcher = app(FoodMatcher::class);

        $this->assertSame('raw', $matcher->matchPhrase('rice', 'raw')['state']['requested']);
        $this->assertSame($this->f['rice_raw']->id, $matcher->matchPhrase('rice', 'raw')['match']?->id);
        $this->assertSame('cooked', $matcher->matchPhrase('cooked rice', 'raw')['state']['requested']);
    }

    public function test_reviewed_alias_fixtures_match_with_state_handling(): void
    {
        $this->makeAlias($this->f['chicken_raw'], 'صدور فراخ', 'ar-EG');
        $this->makeAlias($this->f['rice_raw'], 'رز أبيض', 'ar-EG');
        $this->makeAlias($this->f['rice_raw'], 'رز', 'ar-EG');
        $this->makeAlias($this->f['egg_fresh'], 'بيض', 'ar-EG');
        $this->makeAlias($this->f['tuna_canned'], 'تونة', 'ar-EG');
        $matcher = app(FoodMatcher::class);

        foreach (['en', 'ar'] as $locale) {
            $this->assertSame([$this->f['chicken_raw']->id], $this->ids('صدور فراخ', $locale));
            $this->assertSame($this->f['tuna_canned']->id, $this->ids('تونة معلبة', $locale)[0]);
            $this->assertNotContains($this->f['tomato_puree']->id, $this->ids('تونة معلبة', $locale));
            $this->assertContains($this->f['chicken_raw']->id, $this->ids('صدور فراخ مشوية', $locale), 'incompatible but still listed');
            $this->assertSame($this->f['rice_raw']->id, $this->ids('رز أبيض', $locale)[0]);
            $this->assertContains($this->f['rice_raw']->id, $this->ids('رز مطبوخ', $locale));
            $this->assertContains($this->f['egg_fresh']->id, $this->ids('بيض مسلوق', $locale));
        }

        $grilled = $matcher->matchPhrase('صدور فراخ مشوية');
        $this->assertNull($grilled['match'], 'raw chicken is never selected for grilled');
        $this->assertSame('state_unavailable', $grilled['state']['reason']);
        $this->assertSame('grilled', $grilled['state']['requested']);

        $this->assertNull($matcher->matchPhrase('صدور فراخ')['match'], 'no state: raw chicken needs clarification');
        $this->assertSame('state_ambiguous', $matcher->matchPhrase('صدور فراخ')['state']['reason']);
        $this->assertSame('state_unavailable', $matcher->matchPhrase('رز مطبوخ')['state']['reason']);
        $this->assertSame('state_unavailable', $matcher->matchPhrase('بيض مسلوق')['state']['reason']);
        $this->assertSame($this->f['tuna_canned']->id, $matcher->matchPhrase('تونة معلبة')['match']?->id);
        $this->assertSame($this->f['rice_raw']->id, $matcher->matchPhrase('رز نيء')['match']?->id, 'explicit raw is satisfied by raw rice');
    }

    public function test_arabic_light_prefixes_are_stripped_from_query_words(): void
    {
        $this->makeAlias($this->f['rice_raw'], 'رز', 'ar-EG');

        foreach (['الرز', 'والرز', 'بالرز', 'للرز', 'ورز'] as $query) {
            $this->assertContains($this->f['rice_raw']->id, $this->ids($query, 'ar'), $query);
        }
    }
}
