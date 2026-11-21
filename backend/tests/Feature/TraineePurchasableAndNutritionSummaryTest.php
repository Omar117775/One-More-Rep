<?php

namespace Tests\Feature;

use App\Enums\Enums\CoachService;
use App\Models\NutritionPlan;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesSubscriptions;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;

/** Additive response fields: purchasable_services (relationships/workspace) and nutrition day summary. */
class TraineePurchasableAndNutritionSummaryTest extends FeatureTestCase
{
    use CreatesSubscriptions;
    use CreatesTrainingData;
    use CreatesUsers;

    private function servicePlan(string $service, bool $active = true): void
    {
        $admin = $this->createSuperAdmin();
        $plan = $this->makePlan('trainee', ['created_by' => $admin->id, 'is_active' => $active]);
        $plan->service = CoachService::from($service);
        $plan->save();
    }

    public function test_no_service_plans_gives_empty_list(): void
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $this->linkCoach($coach, $trainee);

        Sanctum::actingAs($trainee);
        $this->getJson('/api/v1/trainee/relationships')->assertOk()->assertJsonPath('data.0.purchasable_services', []);
        $this->getJson("/api/v1/trainee/coaches/{$coach->id}/workspace")->assertOk()->assertJsonPath('data.purchasable_services', []);
    }

    public function test_only_active_service_plans_count_and_prices_are_not_exposed(): void
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $rel = $this->linkCoach($coach, $trainee);
        $this->servicePlan('workout');
        $this->servicePlan('nutrition', false);

        Sanctum::actingAs($trainee);
        $this->getJson('/api/v1/trainee/relationships')->assertOk()
            ->assertJsonPath('data.0.purchasable_services', ['workout'])
            ->assertJsonMissingPath('data.0.price_minor');
        $this->getJson("/api/v1/trainee/relationships/{$rel->id}")->assertOk()->assertJsonPath('data.purchasable_services', ['workout']);
        $this->getJson("/api/v1/trainee/coaches/{$coach->id}/workspace")->assertOk()->assertJsonPath('data.purchasable_services', ['workout']);

        $this->servicePlan('nutrition');
        $this->getJson('/api/v1/trainee/relationships')->assertJsonPath('data.0.purchasable_services', ['workout', 'nutrition']);
    }

    public function test_ended_relationship_gets_empty_list(): void
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $this->linkCoach($coach, $trainee, 'ended');
        $this->servicePlan('workout');

        Sanctum::actingAs($trainee);
        $this->getJson('/api/v1/trainee/relationships')->assertOk()->assertJsonPath('data.0.purchasable_services', []);
    }

    public function test_coach_and_admin_views_do_not_include_the_field(): void
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $rel = $this->linkCoach($coach, $trainee);
        $this->servicePlan('workout');

        Sanctum::actingAs($coach);
        $this->getJson('/api/v1/coach/relationships')->assertOk()->assertJsonMissingPath('data.0.purchasable_services');

        Sanctum::actingAs($this->createSuperAdmin());
        $this->getJson('/api/v1/admin/relationships')->assertOk()->assertJsonMissingPath('data.0.purchasable_services');
    }

    // ------------------------------------------------------------ nutrition summary

    /** @param list<array{day_of_week: int|null, kcal: float|int}> $days */
    private function plan(User $coach, User $trainee, array $days): int
    {
        $payloadDays = array_map(fn ($d) => [
            'day_of_week' => $d['day_of_week'],
            'meals' => [['name' => 'M', 'meal_time' => '08:00', 'sort_order' => 0, 'items' => [
                ['food_name' => 'F', 'quantity' => 1, 'unit' => 'g', 'kcal' => $d['kcal'], 'protein_g' => 10, 'carbs_g' => 1.11, 'fat_g' => 0.5],
            ]]],
        ], $days);

        Sanctum::actingAs($coach);

        return (int) $this->postJson("/api/v1/coach/trainees/{$trainee->id}/nutrition-plans", ['title' => 'Plan', 'days' => $payloadDays])->assertCreated()->json('data.id');
    }

    public function test_every_day_plan_uses_that_days_totals(): void
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $this->linkCoach($coach, $trainee);
        $this->plan($coach, $trainee, [['day_of_week' => null, 'kcal' => 2000.55]]);

        Sanctum::actingAs($trainee);
        $this->getJson('/api/v1/trainee/nutrition-plans')->assertOk()
            ->assertJsonPath('data.0.day_count', 1)
            ->assertJsonPath('data.0.every_day', true)
            ->assertJsonPath('data.0.per_day_totals.kcal', 2000.55)
            ->assertJsonPath('data.0.per_day_totals.carbs_g', 1.11);
    }

    public function test_specific_days_average_with_two_decimal_rounding(): void
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $this->linkCoach($coach, $trainee);
        $this->plan($coach, $trainee, [
            ['day_of_week' => 1, 'kcal' => 100],
            ['day_of_week' => 2, 'kcal' => 100],
            ['day_of_week' => 3, 'kcal' => 101],
        ]);

        Sanctum::actingAs($trainee);
        $this->getJson('/api/v1/trainee/nutrition-plans')->assertOk()
            ->assertJsonPath('data.0.day_count', 3)
            ->assertJsonPath('data.0.every_day', false)
            ->assertJsonPath('data.0.per_day_totals.kcal', 100.33)
            ->assertJsonPath('data.0.per_day_totals.carbs_g', 1.11)
            ->assertJsonPath('data.0.per_day_totals.fat_g', 0.5);
    }

    public function test_single_specific_day_is_not_every_day_and_no_days_gives_null(): void
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $this->linkCoach($coach, $trainee);
        $this->plan($coach, $trainee, [['day_of_week' => 2, 'kcal' => 1800]]);

        $empty = new NutritionPlan;
        $empty->forceFill(['trainee_id' => $trainee->id, 'source' => 'trainee', 'title' => 'Empty', 'is_active' => false])->save();

        Sanctum::actingAs($trainee);
        $data = collect($this->getJson('/api/v1/trainee/nutrition-plans')->assertOk()->json('data'));
        $single = $data->firstWhere('title', 'Plan');
        $none = $data->firstWhere('title', 'Empty');

        $this->assertSame(1, $single['day_count']);
        $this->assertFalse($single['every_day']);
        $this->assertSame(1800.0, (float) $single['per_day_totals']['kcal']);
        $this->assertSame(0, $none['day_count']);
        $this->assertFalse($none['every_day']);
        $this->assertNull($none['per_day_totals']);
    }

    public function test_workspace_plans_carry_the_summary(): void
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $this->linkCoach($coach, $trainee);
        $this->plan($coach, $trainee, [['day_of_week' => 1, 'kcal' => 100], ['day_of_week' => 2, 'kcal' => 201]]);

        Sanctum::actingAs($trainee);
        $this->getJson("/api/v1/trainee/coaches/{$coach->id}/workspace")->assertOk()
            ->assertJsonPath('data.nutrition.plans.0.day_count', 2)
            ->assertJsonPath('data.nutrition.plans.0.every_day', false)
            ->assertJsonPath('data.nutrition.plans.0.per_day_totals.kcal', 150.5);
    }
}
