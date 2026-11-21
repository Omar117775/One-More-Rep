<?php

namespace Tests\Unit;

use App\Services\Nutrition\Food\NutritionEngine;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class NutritionEngineTest extends TestCase
{
    private NutritionEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();
        $this->engine = new NutritionEngine;
    }

    /** @return array<string, float|null> */
    private function chicken(): array
    {
        return ['kcal' => 165.0, 'protein_g' => 31.0, 'carbs_g' => 0.0, 'fat_g' => 3.6, 'fiber_g' => null, 'sodium_mg' => 74.0];
    }

    public function test_for_grams_scales_and_applies_the_rounding_rules(): void
    {
        $out = $this->engine->forGrams(['kcal' => 52.0, 'protein_g' => 0.26, 'carbs_g' => 13.81, 'fat_g' => 0.17, 'fiber_g' => 2.4, 'sodium_mg' => 1.0], 182);

        $this->assertSame(95, $out['kcal']);
        $this->assertSame(0.5, $out['protein_g']);
        $this->assertSame(25.1, $out['carbs_g']);
        $this->assertSame(0.3, $out['fat_g']);
        $this->assertSame(4.4, $out['fiber_g']);
        $this->assertSame(2, $out['sodium_mg']);
    }

    public function test_a_null_nutrient_stays_null_and_is_never_filled(): void
    {
        $out = $this->engine->forGrams($this->chicken(), 200);

        $this->assertNull($out['fiber_g']);
        $this->assertSame(330, $out['kcal']);
        $this->assertSame(62.0, $out['protein_g']);
        $this->assertSame(0.0, $out['carbs_g']);
        $this->assertSame(148, $out['sodium_mg']);
    }

    public function test_for_portion_multiplies_portion_grams_by_count(): void
    {
        $out = $this->engine->forPortion(['kcal' => 266.0, 'protein_g' => 8.85, 'carbs_g' => 49.2, 'fat_g' => 3.59], 28, 2.5);

        $this->assertSame(186, $out['kcal']);
        $this->assertSame(6.2, $out['protein_g']);
        $this->assertNull($out['fiber_g']);
        $this->assertNull($out['sodium_mg']);
        $this->assertSame(70.0, $this->engine->gramsForPortion(28, 2.5));
    }

    public function test_non_positive_amounts_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->engine->forGrams($this->chicken(), 0);
    }

    public function test_recipe_aggregation_is_weight_based_per_100g(): void
    {
        $recipe = $this->engine->recipePer100g([
            ['per100g' => ['kcal' => 100.0, 'protein_g' => 10.0, 'carbs_g' => 0.0, 'fat_g' => 5.0, 'fiber_g' => 1.0, 'sodium_mg' => 100.0], 'grams' => 300],
            ['per100g' => ['kcal' => 200.0, 'protein_g' => 0.0, 'carbs_g' => 40.0, 'fat_g' => 0.0, 'fiber_g' => 3.0, 'sodium_mg' => 0.0], 'grams' => 100],
        ]);

        // 400 g total: kcal 500 -> 125; protein 30 -> 7.5; carbs 40 -> 10; fat 15 -> 3.75; fiber 6 -> 1.5; sodium 300 -> 75.
        $this->assertSame(['kcal' => 125.0, 'protein_g' => 7.5, 'carbs_g' => 10.0, 'fat_g' => 3.75, 'fiber_g' => 1.5, 'sodium_mg' => 75.0], $recipe);
    }

    public function test_a_recipe_nutrient_unknown_for_any_ingredient_is_unknown_not_a_partial_sum(): void
    {
        $recipe = $this->engine->recipePer100g([
            ['per100g' => $this->chicken(), 'grams' => 100],
            ['per100g' => ['kcal' => 50.0, 'protein_g' => 1.0, 'carbs_g' => 10.0, 'fat_g' => 0.0, 'fiber_g' => 2.0, 'sodium_mg' => 5.0], 'grams' => 100],
        ]);

        $this->assertNull($recipe['fiber_g']);
        $this->assertSame(39.5, $recipe['sodium_mg']);
        $this->assertSame(107.5, $recipe['kcal']);
    }

    public function test_an_empty_recipe_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->engine->recipePer100g([]);
    }

    public function test_sum_marks_unknown_nutrients_and_keeps_known_totals(): void
    {
        $a = $this->engine->forGrams($this->chicken(), 100);
        $b = $this->engine->forGrams(['kcal' => 50.0, 'protein_g' => 1.0, 'carbs_g' => 10.0, 'fat_g' => 0.0, 'fiber_g' => 2.0, 'sodium_mg' => null], 100);

        $total = $this->engine->sum([$a, $b]);

        $this->assertSame(215, $total['kcal']);
        $this->assertSame(32.0, $total['protein_g']);
        $this->assertSame(2.0, $total['fiber_g']);
        $this->assertSame(74, $total['sodium_mg']);
        $this->assertSame(['fiber_g', 'sodium_mg'], $total['unknown']);
    }

    public function test_sum_is_null_when_no_entry_knows_the_nutrient_and_zero_when_there_are_no_entries(): void
    {
        $only = $this->engine->sum([$this->engine->forGrams($this->chicken(), 100)]);
        $this->assertNull($only['fiber_g']);
        $this->assertSame(['fiber_g'], $only['unknown']);

        $none = $this->engine->sum([]);
        $this->assertSame(0, $none['kcal']);
        $this->assertSame(0.0, $none['fiber_g']);
        $this->assertSame([], $none['unknown']);
    }

    public function test_remaining_versus_target_never_invents_a_target(): void
    {
        $totals = ['kcal' => 1800, 'protein_g' => 120.4, 'carbs_g' => 200.0, 'fat_g' => 80.0];

        $remaining = $this->engine->remaining($totals, ['kcal' => 2200.0, 'protein_g' => 150.0, 'carbs_g' => null, 'fat_g' => 70.0]);

        $this->assertSame(400, $remaining['kcal']);
        $this->assertSame(29.6, $remaining['protein_g']);
        $this->assertNull($remaining['carbs_g']);
        $this->assertSame(-10.0, $remaining['fat_g']);
        $this->assertNull($this->engine->remaining(['kcal' => null], ['kcal' => 2000])['kcal']);
    }

    public function test_rounding_is_half_away_from_zero_and_immune_to_binary_noise(): void
    {
        $this->assertSame(3, $this->engine->round('kcal', 2.5));
        $this->assertSame(0.3, $this->engine->round('protein_g', 0.25));
        $this->assertSame(2.7, $this->engine->round('fat_g', 2.65));
        $this->assertSame(1, $this->engine->round('sodium_mg', 0.5));
    }
}
