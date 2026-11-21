<?php

namespace Tests\Feature;

use App\Exceptions\AI\AiInvalidOutputException;
use App\Exceptions\AI\AiSafetyViolationException;
use App\Models\Food;
use App\Services\AI\FoodParse\FoodMatcher;
use App\Services\AI\FoodParse\FoodUnitResolver;
use App\Services\AI\Parsers\NutritionPlanParser;
use App\Services\AI\Parsers\Schemas;
use App\Services\AI\Plans\NutritionPlanResolver;
use App\Services\Nutrition\Food\NutritionEngine;
use Tests\Concerns\CreatesFoods;
use Tests\Concerns\FakesAi;

/** D29: AI nutrition plans carry catalog-computed values only; the model supplies foods and amounts. */
class NutritionPlanResolverTest extends FeatureTestCase
{
    use CreatesFoods;
    use FakesAi;

    private ?Food $baseFood = null;

    private function draft(array $items, ?string $name = 'Test plan'): array
    {
        return ['name' => $name, 'notes' => null, 'days' => [['day_of_week' => null, 'meals' => [['name' => 'All day', 'time' => null, 'items' => $items]]]]];
    }

    private function item(string $food, float $quantity, string $unit = 'g'): array
    {
        return ['food' => $food, 'quantity' => $quantity, 'unit' => $unit];
    }

    /** A big resolvable item so the energy floor is not what a test exercises. */
    private function base(): array
    {
        $this->baseFood ??= $this->makeFood(['name_en' => 'Base oats', 'kcal' => 400, 'protein_g' => 12, 'carbs_g' => 70, 'fat_g' => 7]);

        return $this->item('Base oats', 400);
    }

    private function resolve(array $draft): array
    {
        return app(NutritionPlanResolver::class)->resolve($draft);
    }

    public function test_a_confident_match_gets_exactly_the_nutrition_engine_values(): void
    {
        $chicken = $this->makeFood(['name_en' => 'Chicken breast', 'kcal' => 165, 'protein_g' => 31, 'carbs_g' => 0, 'fat_g' => 3.6, 'data_quality' => 'estimate']);
        $plan = $this->resolve($this->draft([$this->base(), $this->item('chicken breast', 250)]));

        $item = $plan['days'][0]['meals'][0]['items'][1];
        $expected = app(NutritionEngine::class)->forGrams($chicken->per100g(), 250);
        $this->assertSame($expected['kcal'], $item['kcal']);
        $this->assertSame($expected['protein_g'], $item['protein_g']);
        $this->assertSame($expected['carbs_g'], $item['carbs_g']);
        $this->assertSame($expected['fat_g'], $item['fat_g']);
        $this->assertSame('Chicken breast', $item['food']);
        $this->assertSame($chicken->id, $item['food_id']);
        $this->assertEquals(250, $item['grams']);
        $this->assertSame('estimate', $item['data_quality']);
        $this->assertSame('food_database', $item['nutrition_source']);
        $this->assertSame('food_database', $plan['nutrition_source']);
        $this->assertSame([], $plan['unmatched_items']);
        $this->assertSame(1600 + 413, $plan['daily_kcal']);
    }

    public function test_totals_are_the_average_over_days_of_the_summed_items(): void
    {
        $this->makeFood(['name_en' => 'Big meal', 'kcal' => 100, 'protein_g' => 10, 'carbs_g' => 10, 'fat_g' => 1]);
        $day = fn (?int $dow, float $grams) => ['day_of_week' => $dow, 'meals' => [['name' => 'M', 'time' => null, 'items' => [$this->item('Big meal', $grams)]]]];
        $plan = $this->resolve(['name' => 'Two days', 'notes' => null, 'days' => [$day(1, 1500), $day(2, 2500)]]);

        $this->assertSame(2000, $plan['daily_kcal']);
        $this->assertEquals(200, $plan['protein_g']);
    }

    public function test_an_ambiguous_food_uses_the_closest_catalog_food_and_unknown_foods_are_left_out(): void
    {
        $this->makeFood(['name_en' => 'White rice']);
        $this->makeFood(['name_en' => 'Brown rice']);
        $plan = $this->resolve($this->draft([$this->base(), $this->item('rice', 100), $this->item('dragon fruit smoothie', 2, 'cup')]));

        $items = $plan['days'][0]['meals'][0]['items'];
        $this->assertCount(2, $items);
        $this->assertSame('exact', $items[0]['match_quality']);
        $this->assertSame('closest', $items[1]['match_quality']);
        $this->assertContains($items[1]['food'], ['White rice', 'Brown rice']);
        $this->assertSame([['food' => 'dragon fruit smoothie', 'quantity' => 2.0, 'unit' => 'cup']], $plan['unmatched_items']);
    }

    public function test_closest_match_never_takes_a_different_food_that_merely_contains_the_words(): void
    {
        // D28 guard: "olive oil" must not become anchovies canned in olive oil (head word differs).
        $this->makeFood(['name_en' => 'Anchovies, canned in olive oil']);
        $plan = $this->resolve($this->draft([$this->base(), $this->item('olive oil', 10)]));

        $this->assertCount(1, $plan['days'][0]['meals'][0]['items']);
        $this->assertSame([['food' => 'olive oil', 'quantity' => 10.0, 'unit' => 'g']], $plan['unmatched_items']);
    }

    public function test_closest_match_respects_the_cooking_state(): void
    {
        $fish = ['category' => 'Finfish and Shellfish Products'];
        $this->makeFood(['name_en' => 'Salmon, roasted'] + $fish);
        $plan = $this->resolve($this->draft([$this->base(), $this->item('salmon raw', 150)]));
        $this->assertSame([['food' => 'salmon raw', 'quantity' => 150.0, 'unit' => 'g']], $plan['unmatched_items'], '"raw" requested: never a roasted food');

        $raw = $this->makeFood(['name_en' => 'Salmon, Atlantic, raw'] + $fish);
        $this->makeFood(['name_en' => 'Salmon, sockeye, raw'] + $fish);
        $plan = $this->resolve($this->draft([$this->base(), $this->item('salmon raw', 150)]));
        $item = $plan['days'][0]['meals'][0]['items'][1];
        $this->assertStringContainsString('raw', strtolower($item['food']));
        $this->assertSame('closest', $item['match_quality']);
        $this->assertSame([], $plan['unmatched_items']);
        $this->assertNotNull($raw->id);
    }

    public function test_closest_match_prefers_the_plain_food_over_a_product_of_it(): void
    {
        // Search may rank "Almond butter" first for "almonds"; the plain nut is the right food.
        $this->makeFood(['name_en' => 'Almond butter, creamy']);
        $this->makeFood(['name_en' => 'Nuts, almonds, whole, raw']);
        $plan = $this->resolve($this->draft([$this->base(), $this->item('almonds', 30)]));

        $this->assertSame('Nuts, almonds, whole, raw', $plan['days'][0]['meals'][0]['items'][1]['food']);
    }

    public function test_a_class_head_food_still_matches(): void
    {
        // "Fish, tuna, ..." has the class head "Fish": the head check must not block it.
        $this->makeFood(['name_en' => 'Fish, tuna, light, canned in water, drained solids']);
        $plan = $this->resolve($this->draft([$this->base(), $this->item('tuna', 100)]));

        $this->assertSame([], $plan['unmatched_items']);
        $this->assertStringStartsWith('Fish, tuna', $plan['days'][0]['meals'][0]['items'][1]['food']);
    }

    public function test_units_without_a_known_gram_weight_are_unmatched(): void
    {
        $this->makeFood(['name_en' => 'Plain yogurt']);
        $apple = $this->makeFood(['name_en' => 'Green apple']);
        $this->makePortion($apple, 'medium apple', 180, true);
        $plan = $this->resolve($this->draft([
            $this->base(),
            $this->item('plain yogurt', 1, 'cup'),    // no cup portion
            $this->item('plain yogurt', 200, 'ml'),   // no density stored
            $this->item('plain yogurt', 1, 'piece'),  // no default portion
            $this->item('green apple', 1, 'tbsp'),    // portion exists but not a spoon
            $this->item('green apple', 99999, 'kg'),  // absurd weight
        ]));

        $this->assertCount(5, $plan['unmatched_items']);
        $this->assertCount(1, $plan['days'][0]['meals'][0]['items']);

        $ok = $this->resolve($this->draft([$this->base(), $this->item('green apple', 2, 'piece'), $this->item('green apple', 1, 'serving')]));
        $this->assertEquals(360, $ok['days'][0]['meals'][0]['items'][1]['grams']);
        $this->assertEquals(180, $ok['days'][0]['meals'][0]['items'][2]['grams']);
        $this->assertSame([], $ok['unmatched_items']);
    }

    public function test_a_food_missing_an_energy_or_macro_value_is_unmatched_never_filled_in(): void
    {
        // The foods table forbids null energy/macros today; the resolver must still never fill one in if it ever happens.
        foreach (['kcal', 'protein_g', 'carbs_g', 'fat_g'] as $missing) {
            $food = new Food;
            $food->forceFill(['kcal' => 100, 'protein_g' => 10, 'carbs_g' => 10, 'fat_g' => 1, $missing => null, 'name_en' => 'Mystery bar']);
            $food->id = 999;
            $food->data_quality = 'measured';

            $matcher = $this->createMock(FoodMatcher::class);
            $matcher->method('matchPhrase')->willReturn(['match' => $food, 'candidates' => [], 'state' => ['requested' => null, 'reason' => null, 'available' => []]]);
            $resolver = new NutritionPlanResolver($matcher, new FoodUnitResolver, new NutritionEngine);

            try {
                $resolver->resolve($this->draft([$this->item('Mystery bar', 50)]));
                $this->fail("A food without {$missing} must not resolve.");
            } catch (AiInvalidOutputException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_meals_left_empty_are_dropped_and_an_empty_day_or_plan_is_invalid(): void
    {
        $meal = fn (string $name, array $items) => ['name' => $name, 'time' => null, 'items' => $items];
        $plan = $this->resolve(['name' => 'Plan', 'notes' => null, 'days' => [['day_of_week' => null, 'meals' => [
            $meal('Real', [$this->base()]),
            $meal('Unknown only', [$this->item('nothing like this', 100)]),
        ]]]]);
        $this->assertSame(['Real'], array_column($plan['days'][0]['meals'], 'name'));

        $this->expectException(AiInvalidOutputException::class);
        $this->resolve($this->draft([$this->item('nothing like this', 100)]));
    }

    public function test_a_day_with_no_resolved_meals_is_invalid(): void
    {
        $day = fn (int $dow, string $food) => ['day_of_week' => $dow, 'meals' => [['name' => 'M', 'time' => null, 'items' => [$this->item($food, 400)]]]];
        $this->makeFood(['name_en' => 'Real food']);

        $this->expectException(AiInvalidOutputException::class);
        $this->resolve(['name' => 'Plan', 'notes' => null, 'days' => [$day(1, 'Real food'), $day(2, 'No such thing')]]);
    }

    public function test_computed_totals_below_the_floor_are_a_safety_violation_when_nothing_was_dropped(): void
    {
        $this->makeFood(['name_en' => 'Light snack', 'kcal' => 100]);

        $this->expectException(AiSafetyViolationException::class);
        $this->resolve($this->draft([$this->item('Light snack', 100)]));
    }

    public function test_computed_totals_below_the_floor_because_of_dropped_items_are_invalid_output(): void
    {
        $this->makeFood(['name_en' => 'Light snack', 'kcal' => 100]);

        $this->expectException(AiInvalidOutputException::class);
        $this->resolve($this->draft([$this->item('Light snack', 100), $this->item('nothing like this', 900)]));
    }

    public function test_the_parser_never_copies_nutrient_fields_from_the_model(): void
    {
        $raw = $this->nutritionPlanData(['daily_kcal' => 9999, 'protein_g' => 1, 'carbs_g' => 1, 'fat_g' => 1]);
        $raw['days'][0]['meals'][0]['items'][0] += ['kcal' => 1, 'protein_g' => 1, 'carbs_g' => 1, 'fat_g' => 1];

        $draft = app(NutritionPlanParser::class)->parse($raw);

        $this->assertSame(['name', 'notes', 'days'], array_keys($draft));
        $this->assertSame(['food', 'quantity', 'unit'], array_keys($draft['days'][0]['meals'][0]['items'][0]));
    }

    public function test_the_model_schema_has_no_nutrient_or_total_fields(): void
    {
        $json = json_encode(Schemas::nutritionPlan());

        foreach (['kcal', 'protein_g', 'carbs_g', 'fat_g'] as $field) {
            $this->assertStringNotContainsString($field, $json);
        }
    }
}
