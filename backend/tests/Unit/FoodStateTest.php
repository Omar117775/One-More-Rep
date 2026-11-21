<?php

namespace Tests\Unit;

use App\Support\Text\FoodQuery;
use App\Support\Text\FoodState;
use Tests\TestCase;

/** Cooking-state vocabulary (EN + AR query words, USDA food-name words) and compatibility rules. */
class FoodStateTest extends TestCase
{
    private function requested(string $text): ?string
    {
        return FoodQuery::parse($text)->state;
    }

    public function test_english_query_states_including_participles_and_synonyms(): void
    {
        foreach ([
            'chicken raw' => 'raw', 'uncooked rice' => 'raw', 'rice cooked' => 'cooked', 'boiled egg' => 'boiled', 'hard-boiled egg' => 'boiled',
            'grilled chicken' => 'grilled', 'roasted beef' => 'roasted', 'fried egg' => 'fried', 'baked potato' => 'baked', 'braised beef' => 'braised',
            'steamed fish' => 'steamed', 'stewed beef' => 'stewed', 'broiled fish' => 'broiled', 'dried figs' => 'dried', 'dehydrated egg' => 'dried',
            'tuna canned' => 'canned', 'tinned tuna' => 'canned', 'frozen peas' => 'frozen',
        ] as $text => $state) {
            $this->assertSame($state, $this->requested($text), $text);
        }
        $this->assertNull($this->requested('white rice'));
    }

    public function test_arabic_query_states_in_all_written_variants(): void
    {
        foreach ([
            'رز نيء' => 'raw', 'رز نيئ' => 'raw', 'رز ني' => 'raw', 'رز مطبوخ' => 'cooked', 'رز مطبوخة' => 'cooked', 'رز مطبوخه' => 'cooked',
            'بيض مسلوق' => 'boiled', 'بيض مسلوقة' => 'boiled', 'فراخ مشوي' => 'grilled', 'فراخ مشوية' => 'grilled', 'فراخ مشويه' => 'grilled',
            'بطاطس مقلي' => 'fried', 'بطاطس مقلية' => 'fried', 'بطاطس بالفرن' => 'baked', 'بطاطس فرن' => 'baked', 'تين مجفف' => 'dried',
            'تين مجففة' => 'dried', 'تين ناشف' => 'dried', 'تونة معلبة' => 'canned', 'تونة معلب' => 'canned', 'بسلة مجمدة' => 'frozen', 'بسلة فريزر' => 'frozen',
            'رز المطبوخ' => 'cooked',
        ] as $text => $state) {
            $this->assertSame($state, $this->requested($text), $text);
        }
    }

    public function test_state_words_are_removed_from_the_food_tokens(): void
    {
        $query = FoodQuery::parse('Hard-boiled eggs with salt');
        $this->assertSame('boiled', $query->state);
        $this->assertSame(['egg', 'salt'], array_map(fn (array $v) => $v[0], $query->tokens));

        $this->assertSame('رز', FoodQuery::parse('رز مطبوخ')->foodText());
        // A query made only of a state word searches for that word instead of nothing.
        $this->assertSame(['grilled'], array_map(fn (array $v) => $v[0], FoodQuery::parse('grilled')->tokens));
    }

    public function test_a_specific_method_wins_over_generic_cooked_and_override_applies_only_without_a_state(): void
    {
        $this->assertSame('grilled', $this->requested('cooked grilled chicken'));
        $this->assertSame('raw', FoodQuery::parse('rice', 'raw')->state);
        $this->assertSame('cooked', FoodQuery::parse('cooked rice', 'raw')->state);
        $this->assertNull(FoodQuery::parse('rice', 'bogus')->state);
    }

    public function test_food_name_states_use_usda_wording_and_whole_words_only(): void
    {
        $this->assertSame(['cooked', 'braised'], FoodState::ofFoodName('chicken broiler or fryers breast skinless boneless meat only cooked braised'));
        $this->assertSame(['canned'], FoodState::ofFoodName('fish tuna light canned in water drained solids'));
        $this->assertSame(['dried'], FoodState::ofFoodName('egg yolk dried'));
        $this->assertSame(['raw', 'frozen'], FoodState::ofFoodName('egg whole raw frozen'));
        $this->assertSame([], FoodState::ofFoodName('eggplant boneless fryers'));
    }

    public function test_compatibility_rules(): void
    {
        $this->assertTrue(FoodState::compatible(null, []));
        $this->assertTrue(FoodState::compatible('grilled', ['grilled']));
        $this->assertTrue(FoodState::compatible('cooked', ['braised']));
        $this->assertTrue(FoodState::compatible('cooked', ['cooked', 'braised']));
        $this->assertTrue(FoodState::compatible('cooked', ['boiled']));
        $this->assertFalse(FoodState::compatible('grilled', ['raw']));
        $this->assertFalse(FoodState::compatible('grilled', ['dried']));
        $this->assertFalse(FoodState::compatible('grilled', ['boiled']));
        $this->assertFalse(FoodState::compatible('grilled', ['cooked']));
        $this->assertFalse(FoodState::compatible('raw', ['cooked']));
        $this->assertFalse(FoodState::compatible('raw', ['dried']));
        $this->assertFalse(FoodState::compatible('dried', ['raw']));
        $this->assertFalse(FoodState::compatible('canned', ['raw']));
        $this->assertFalse(FoodState::compatible('cooked', ['raw', 'frozen']));
        $this->assertFalse(FoodState::compatible('cooked', ['canned']));
        $this->assertFalse(FoodState::compatible('boiled', []));
    }

    public function test_not_ready_to_eat_states(): void
    {
        $this->assertTrue(FoodState::notReadyToEat([]));
        $this->assertTrue(FoodState::notReadyToEat(['raw']));
        $this->assertTrue(FoodState::notReadyToEat(['dried']));
        $this->assertTrue(FoodState::notReadyToEat(['raw', 'frozen']));
        $this->assertFalse(FoodState::notReadyToEat(['cooked', 'braised']));
        $this->assertFalse(FoodState::notReadyToEat(['canned']));
    }

    public function test_states_in_free_text_see_through_arabic_prefixes(): void
    {
        $this->assertSame(['grilled'], FoodState::inText('اكلت فراخ مشوية'));
        $this->assertSame(['cooked'], FoodState::inText('اكلت الرز المطبوخ'));
        $this->assertSame([], FoodState::inText('اكلت فراخ'));
    }
}
