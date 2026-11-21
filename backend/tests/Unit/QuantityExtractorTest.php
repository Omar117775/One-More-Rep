<?php

namespace Tests\Unit;

use App\Support\Text\QuantityExtractor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The quantity guard behind AI food parsing: numbers the user actually wrote, in English and Egyptian Arabic. */
class QuantityExtractorTest extends TestCase
{
    /** @return array<string, array{0: string, 1: float, 2: string|null, 3: string|null}> */
    public static function cases(): array
    {
        return [
            'western digits' => ['ate 3 eggs', 3.0, null, null],
            'arabic-indic digits' => ['اكلت ٣ بيضات', 3.0, null, null],
            'decimal dot' => ['1.5 cups of rice', 1.5, null, null],
            'arabic decimal separator' => ['١٫٥ كوب رز', 1.5, null, null],
            'decimal comma' => ['2,5 piece', 2.5, null, null],
            'fraction' => ['1/2 loaf', 0.5, null, null],
            'grams arabic' => ['200 جرام فراخ', 200.0, 'g', null],
            'grams short english' => ['200g chicken', 200.0, 'g', null],
            'grams gm' => ['200 gm chicken', 200.0, 'g', null],
            'grams arabic indic short' => ['٢٠٠ جم فراخ', 200.0, 'g', null],
            'kilos' => ['2 kg rice', 2.0, 'kg', null],
            'half kilo' => ['نص كيلو رز', 0.5, 'kg', null],
            'quarter kilo' => ['ربع كيلو جبنة', 0.25, 'kg', null],
            'english word' => ['two bananas', 2.0, null, null],
            'egyptian word' => ['اتنين رغيف', 2.0, null, null],
            'egyptian three' => ['اكلت تلاتة بيض', 3.0, null, null],
            'half word' => ['half a pizza', 0.5, null, null],
            'arabic half' => ['اكلت نص رغيف', 0.5, null, null],
            'arabic quarter' => ['ربع فرخة', 0.25, null, null],
            'one and a half' => ['one and a half sandwiches', 1.5, null, null],
            'arabic and a half' => ['واحد ونص سندوتش', 1.5, null, null],
            'dual sandwich' => ['اكلت سندوتشين فلافل', 2.0, null, 'sandwich'],
            'dual loaf' => ['رغيفين عيش', 2.0, null, 'loaf'],
            'dual egg' => ['بيضتين مسلوقين', 2.0, null, 'piece'],
            'implicit loaf' => ['اكلت رغيف عيش', 1.0, null, 'loaf'],
            'implicit cup' => ['a cup of rice', 1.0, null, 'cup'],
            'implicit with conjunction' => ['فول وطبق كشري', 1.0, null, 'plate'],
            'dual plate' => ['طبقين كشري', 2.0, null, 'plate'],
        ];
    }

    #[DataProvider('cases')]
    public function test_it_extracts_the_number_with_its_measure_or_unit_hint(string $text, float $value, ?string $unit, ?string $hint): void
    {
        $mentions = QuantityExtractor::extract($text);

        $this->assertCount(1, $mentions, $text);
        $this->assertEqualsWithDelta($value, $mentions[0]['value'], 0.0001);
        $this->assertSame($unit, $mentions[0]['unit']);
        $this->assertSame($hint, $mentions[0]['hint']);
    }

    public function test_text_without_a_number_has_no_mentions(): void
    {
        $this->assertSame([], QuantityExtractor::extract('اكلت فراخ'));
        $this->assertSame([], QuantityExtractor::extract('had some chicken'));
    }

    public function test_several_amounts_are_returned_in_text_order(): void
    {
        $mentions = QuantityExtractor::extract('اكلت 200 جرام فراخ و 2 بيض و نص كيلو رز');

        $this->assertSame([200.0, 2.0, 0.5], array_column($mentions, 'value'));
        $this->assertSame(['g', null, 'kg'], array_column($mentions, 'unit'));
    }

    public function test_a_quantity_is_supported_only_when_the_text_contains_it(): void
    {
        $mentions = QuantityExtractor::extract('ate 150 g rice and 2 eggs');

        $this->assertNotNull(QuantityExtractor::supporting($mentions, 150));
        $this->assertNotNull(QuantityExtractor::supporting($mentions, 2));
        $this->assertNull(QuantityExtractor::supporting($mentions, 200));
        $this->assertNull(QuantityExtractor::supporting([], 1));
        // 0.5 kg in the text supports the same amount expressed in grams.
        $this->assertNotNull(QuantityExtractor::supporting(QuantityExtractor::extract('نص كيلو رز'), 500));
    }

    public function test_canonical_units(): void
    {
        $this->assertSame('g', QuantityExtractor::canonicalUnit('جرام'));
        $this->assertSame('kg', QuantityExtractor::canonicalUnit('KG'));
        $this->assertSame('loaf', QuantityExtractor::canonicalUnit('رغيف'));
        $this->assertSame('plate', QuantityExtractor::canonicalUnit('طبق'));
        $this->assertSame('cup', QuantityExtractor::canonicalUnit('كوباية'));
        $this->assertSame('slice', QuantityExtractor::canonicalUnit('شريحة'));
        $this->assertSame('spoon', QuantityExtractor::canonicalUnit('معلقة'));
        $this->assertNull(QuantityExtractor::canonicalUnit('handful'));
        $this->assertNull(QuantityExtractor::canonicalUnit(null));
    }

    public function test_units_mentioned_in_the_text(): void
    {
        $units = QuantityExtractor::unitsIn('اكلت 200جم فراخ وسندوتشين وطبق كشري');

        $this->assertEqualsCanonicalizing(['g', 'sandwich', 'plate'], $units);
        $this->assertSame([], QuantityExtractor::unitsIn('ate chicken'));
    }
}
