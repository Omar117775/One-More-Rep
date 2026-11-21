<?php

namespace Tests\Unit;

use App\Support\Text\FoodTextNormalizer;
use PHPUnit\Framework\TestCase;

class FoodTextNormalizerTest extends TestCase
{
    public function test_arabic_diacritics_and_tatweel_are_stripped(): void
    {
        $this->assertSame('محمد', FoodTextNormalizer::normalize('مُحَمَّد'));
        $this->assertSame('خبز', FoodTextNormalizer::normalize('خـــبـــز'));
    }

    public function test_alef_ya_and_ta_marbuta_forms_are_unified(): void
    {
        $this->assertSame('ارز', FoodTextNormalizer::normalize('أرز'));
        $this->assertSame('ارز', FoodTextNormalizer::normalize('إرز'));
        $this->assertSame('ارز', FoodTextNormalizer::normalize('آرز'));
        $this->assertSame('دجاجه', FoodTextNormalizer::normalize('دجاجة'));
        $this->assertSame(FoodTextNormalizer::normalize('علي'), FoodTextNormalizer::normalize('على'));
        $this->assertSame('فول مدمس', FoodTextNormalizer::normalize('فول مدمس'));
    }

    public function test_latin_is_lowercased_and_whitespace_and_punctuation_collapse(): void
    {
        $this->assertSame('chicken breast raw', FoodTextNormalizer::normalize('  Chicken,   BREAST -- Raw '));
        $this->assertSame('', FoodTextNormalizer::normalize('  ...  '));
        $this->assertSame('', FoodTextNormalizer::normalize(null));
    }

    public function test_arabic_indic_digits_become_ascii_and_zero_width_marks_vanish(): void
    {
        $this->assertSame('100 جرام', FoodTextNormalizer::normalize('١٠٠ جرام'));
        $this->assertSame('خبز', FoodTextNormalizer::normalize("خ\u{200B}بز"));
    }

    public function test_normalization_is_idempotent(): void
    {
        $once = FoodTextNormalizer::normalize('أُرْزٌ بِاللَّبَن، Rice Pudding');
        $this->assertSame($once, FoodTextNormalizer::normalize($once));
    }
}
