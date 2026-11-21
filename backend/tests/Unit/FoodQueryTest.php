<?php

namespace Tests\Unit;

use App\Support\Text\FoodQuery;
use Tests\TestCase;

/** Word splitting, safe plural stems, Arabic light prefix strip, exact terms and the processed-form list. */
class FoodQueryTest extends TestCase
{
    /** @return list<string> primary variant of each food token */
    private function primary(string $text): array
    {
        return array_map(fn (array $v) => $v[0], FoodQuery::parse($text)->tokens);
    }

    public function test_safe_english_plural_stems(): void
    {
        $this->assertSame(['egg'], $this->primary('eggs'));
        $this->assertSame(['chicken', 'breast'], $this->primary('chicken breasts'));
        $this->assertSame(['tomato'], $this->primary('tomatoes'));
        $this->assertSame(['berry'], $this->primary('berries'));
        $this->assertSame(['peach'], $this->primary('peaches'));
        $this->assertSame(['chip'], $this->primary('chips'));
    }

    public function test_stems_never_shorten_short_tokens_or_ss_us_is_endings(): void
    {
        foreach (['gas', 'oas', 'bass', 'couscous', 'hummus', 'asparagus'] as $word) {
            $this->assertSame([$word], $this->primary($word), $word);
        }
        $this->assertSame(['analysis'], $this->primary('analysis'));
    }

    public function test_stems_keep_the_typed_word_as_a_variant(): void
    {
        $this->assertSame([['egg', 'eggs']], FoodQuery::parse('eggs')->tokens);
        $this->assertSame([['berry', 'berrie', 'berries']], FoodQuery::parse('berries')->tokens);
    }

    public function test_stop_words_are_dropped(): void
    {
        $this->assertSame(['rice', 'bean'], $this->primary('rice and beans'));
        $this->assertSame(['chicken', 'salt'], $this->primary('chicken with salt'));
        $this->assertSame(['رز', 'فراخ'], $this->primary('رز و فراخ'));
    }

    public function test_arabic_light_normalization_strips_listed_prefixes_only_when_two_letters_remain(): void
    {
        foreach ([
            'الرز' => 'رز', 'والرز' => 'رز', 'بالرز' => 'رز', 'للرز' => 'رز', 'ورز' => 'رز', 'وفراخ' => 'فراخ', 'الفراخ' => 'فراخ',
            'ال' => 'ال', 'الر' => 'الر', 'وز' => 'وز',
        ] as $typed => $primary) {
            $this->assertSame([$primary], $this->primary($typed), $typed);
        }
        // The typed word stays a variant so names that really start with the letters still match.
        $this->assertSame([['رز', 'الرز']], FoodQuery::parse('الرز')->tokens);
        // Letter folding still comes from the one normalizer (ta marbuta, alef forms).
        $this->assertSame(['صدور', 'فراخ'], $this->primary('صُدُور فِراخ'));
        $this->assertSame(['ارز'], $this->primary('أرز'));
    }

    public function test_exact_terms_include_food_words_only_when_the_query_has_no_state(): void
    {
        $this->assertSame(['eggs', 'egg'], FoodQuery::parse('eggs')->exactTerms());
        $this->assertSame(['rice cooked'], FoodQuery::parse('rice cooked')->exactTerms());
        $this->assertSame(['white rice'], FoodQuery::parse('white rice')->exactTerms());
    }

    public function test_processed_words_are_excluded_when_the_query_asks_for_them(): void
    {
        $this->assertContains('dried', FoodQuery::parse('egg')->processedWords());
        $this->assertContains('flour', FoodQuery::parse('white rice')->processedWords());
        $this->assertNotContains('dried', FoodQuery::parse('dried egg')->processedWords());
        $this->assertNotContains('dehydrated', FoodQuery::parse('dried egg')->processedWords());
        $this->assertNotContains('flour', FoodQuery::parse('rice flour')->processedWords());
        $this->assertNotContains('powder', FoodQuery::parse('egg powder')->processedWords());
        $this->assertTrue(FoodQuery::parse('egg')->isProcessed('egg whole dried'));
        $this->assertTrue(FoodQuery::parse('rice')->isProcessed('baby food rice cereal'));
        $this->assertFalse(FoodQuery::parse('egg')->isProcessed('eggplant raw'));
    }
}
