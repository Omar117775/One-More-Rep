<?php

namespace Tests\Unit;

use App\Services\Nutrition\Food\FoodHealthRating;
use PHPUnit\Framework\TestCase;

class FoodHealthRatingTest extends TestCase
{
    private function rate(?float $fat, ?float $sat, ?float $sugars, ?float $sodium, bool $drink = false): array
    {
        return FoodHealthRating::rate(['fat_g' => $fat, 'sat_fat_g' => $sat, 'sugars_g' => $sugars, 'sodium_mg' => $sodium], $drink);
    }

    public function test_all_low_is_healthy(): void
    {
        $r = $this->rate(0.3, 0.1, 0.1, 1);
        $this->assertSame('healthy', $r['rating']);
        $this->assertSame(['fat_g' => 'low', 'sat_fat_g' => 'low', 'sugars_g' => 'low', 'salt_g' => 'low'], $r['levels']);
        $this->assertSame(FoodHealthRating::RULE, $r['rule']);
    }

    public function test_one_high_makes_it_less_healthy_even_with_missing_values(): void
    {
        $this->assertSame('less_healthy', $this->rate(30, null, null, null)['rating']);
    }

    public function test_salt_is_sodium_times_two_and_a_half(): void
    {
        // 600 mg sodium = 1.5 g salt (still medium); 601 mg = high.
        $this->assertSame('medium', $this->rate(1, 1, 1, 600)['levels']['salt_g']);
        $this->assertSame('high', $this->rate(1, 1, 1, 601)['levels']['salt_g']);
    }

    public function test_two_mediums_is_moderate_and_missing_without_high_is_unknown(): void
    {
        $this->assertSame('moderate', $this->rate(10, 3, 1, 10)['rating']);
        $this->assertSame('healthy', $this->rate(10, 1, 1, 10)['rating']);
        $this->assertSame('unknown', $this->rate(1, 1, null, 10)['rating']);
    }

    public function test_drinks_use_the_per_100_ml_thresholds(): void
    {
        // 10.6 g sugars: medium for a food, still medium for a drink; 12 g: high only for a drink.
        $this->assertSame('medium', $this->rate(0, 0, 12, 5)['levels']['sugars_g']);
        $this->assertSame('high', $this->rate(0, 0, 12, 5, true)['levels']['sugars_g']);
        $this->assertTrue(FoodHealthRating::isDrinkCategory('Beverages'));
        $this->assertTrue(FoodHealthRating::isDrinkCategory('Fruits and Fruit Juices'));
        $this->assertFalse(FoodHealthRating::isDrinkCategory('Sweets'));
    }
}
