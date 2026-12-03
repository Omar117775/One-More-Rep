<?php

namespace Tests\Unit;

use App\Services\Nutrition\Food\AtwaterEnergyGate;
use PHPUnit\Framework\TestCase;

class AtwaterEnergyGateTest extends TestCase
{
    public function test_consistent_values_pass(): void
    {
        // Cooked white rice (USDA): 130 kcal, 2.7 P, 28 C, 0.3 F -> 4*2.7+4*28+9*0.3 = 125.5
        $this->assertTrue(AtwaterEnergyGate::check(130, 2.7, 28, 0.3)['ok']);
    }

    public function test_inconsistent_values_fail_with_the_estimate(): void
    {
        $result = AtwaterEnergyGate::check(400, 2.7, 28, 0.3);

        $this->assertFalse($result['ok']);
        $this->assertSame(125.5, $result['expected_kcal']);
        $this->assertSame(274.5, $result['deviation_kcal']);
    }

    public function test_low_energy_foods_use_the_absolute_floor(): void
    {
        // Lettuce-like: 15 kcal stated, 4*1.4+4*2.9+9*0.2 = 19 kcal (21 % off, but only 4 kcal).
        $this->assertTrue(AtwaterEnergyGate::check(15, 1.4, 2.9, 0.2)['ok']);
    }

    public function test_fibre_at_two_kcal_per_gram_is_accepted_as_the_second_estimate(): void
    {
        // 4*10+4*60+9*5 = 325; with 30 g fibre at 2 kcal/g: 265. Stated 265 fails the general estimate (18 %) but passes the second.
        $this->assertTrue(AtwaterEnergyGate::check(265, 10, 60, 5, 30)['ok']);
        $this->assertFalse(AtwaterEnergyGate::check(265, 10, 60, 5)['ok']);
    }

    public function test_tolerance_boundary(): void
    {
        // Estimate 200: tolerance 30 kcal.
        $this->assertTrue(AtwaterEnergyGate::check(230, 0, 50, 0)['ok']);
        $this->assertFalse(AtwaterEnergyGate::check(230.2, 0, 50, 0)['ok']);
    }
}
