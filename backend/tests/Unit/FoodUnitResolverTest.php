<?php

namespace Tests\Unit;

use App\Models\Food;
use App\Models\FoodPortion;
use App\Services\AI\FoodParse\FoodUnitResolver;
use Illuminate\Database\Eloquent\Collection;
use PHPUnit\Framework\TestCase;

/** Units map only to EXISTING portions by normalized name; nothing is ever invented. */
class FoodUnitResolverTest extends TestCase
{
    private function food(array $portions): Food
    {
        $food = new Food;
        $models = [];
        foreach ($portions as $i => [$en, $ar, $grams, $default]) {
            $portion = new FoodPortion;
            $portion->forceFill(['id' => $i + 1, 'name_en' => $en, 'name_ar' => $ar, 'grams' => $grams, 'is_default' => $default]);
            $models[] = $portion;
        }
        $food->setRelation('portions', new Collection($models));

        return $food;
    }

    public function test_units_match_english_and_arabic_portion_names(): void
    {
        $food = $this->food([
            ['1 loaf', 'رغيف', 120, false],
            ['1 plate', 'طبق', 300, true],
            ['1 cup', 'كوباية', 158, false],
            ['1 slice', 'شريحة', 30, false],
            ['1 sandwich', 'سندوتش', 150, false],
            ['1 tbsp', 'معلقة', 15, false],
        ]);
        $resolver = new FoodUnitResolver;

        $this->assertSame(1, $resolver->forUnit($food, 'loaf')->id);
        $this->assertSame(2, $resolver->forUnit($food, 'plate')->id);
        $this->assertSame(3, $resolver->forUnit($food, 'cup')->id);
        $this->assertSame(4, $resolver->forUnit($food, 'slice')->id);
        $this->assertSame(5, $resolver->forUnit($food, 'sandwich')->id);
        $this->assertSame(6, $resolver->forUnit($food, 'spoon')->id);
        $this->assertSame(6, $resolver->forUnit($food, 'tbsp')->id);
    }

    public function test_a_unit_without_a_matching_portion_is_null(): void
    {
        $food = $this->food([['1 cup', null, 158, true]]);
        $resolver = new FoodUnitResolver;

        $this->assertNull($resolver->forUnit($food, 'loaf'));
        $this->assertNull($resolver->forUnit($food, 'piece'));
        $this->assertNull($resolver->forUnit($food, 'unknown-unit'));
        $this->assertNull($resolver->forUnit($this->food([]), 'cup'));
    }

    public function test_default_portion_and_size_preference(): void
    {
        $food = $this->food([
            ['1 small egg', null, 38, false],
            ['1 large egg', null, 50, true],
        ]);
        $resolver = new FoodUnitResolver;

        $this->assertSame(2, $resolver->defaultPortion($food)->id);
        $this->assertSame(1, $resolver->defaultPortion($food, 'small')->id);
        $this->assertSame(2, $resolver->defaultPortion($food, 'medium')->id, 'no medium portion: the default is used');
        $this->assertNull($resolver->defaultPortion($this->food([['1 cup', null, 158, false]])), 'no default portion means none');
    }
}
