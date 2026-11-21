<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CoachTraineeRelationship;
use App\Models\NutritionItem;
use App\Models\NutritionMeal;
use App\Models\NutritionPlan;
use App\Models\NutritionPlanDay;
use App\Models\ServiceEntitlement;
use App\Models\User;
use Carbon\CarbonImmutable;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;

/** M7 nutrition: isolation, service entitlements, expiry, totals, history and validation (docs/architecture/NUTRITION.md). */
class NutritionPlanTest extends FeatureTestCase
{
    use CreatesTrainingData;
    use CreatesUsers;

    private User $a;

    private User $b;

    private User $t;

    private CoachTraineeRelationship $relA;

    private CoachTraineeRelationship $relB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-11-04 12:00:00', 'UTC'));
        $this->a = $this->createCoach();
        $this->b = $this->createCoach();
        $this->t = $this->createTrainee();
        $this->relA = $this->linkCoach($this->a, $this->t);
        $this->relB = $this->linkCoach($this->b, $this->t);
    }

    /** @return array<string, mixed> */
    private function payload(array $overrides = []): array
    {
        return array_replace([
            'title' => 'Cutting plan',
            'notes' => 'Private note',
            'days' => [[
                'day_of_week' => null,
                'meals' => [
                    [
                        'name' => 'Breakfast', 'meal_time' => '08:00', 'sort_order' => 0,
                        'items' => [
                            ['food_name' => 'Oats', 'quantity' => 80.5, 'unit' => 'g', 'kcal' => 300.55, 'protein_g' => 10.25, 'carbs_g' => 50.5, 'fat_g' => 5.1],
                            ['food_name' => 'Milk', 'quantity' => 1, 'unit' => 'cup', 'kcal' => 120.45, 'protein_g' => 8.1, 'carbs_g' => 12.2, 'fat_g' => 4.35],
                        ],
                    ],
                    [
                        'name' => 'Lunch', 'meal_time' => '13:30', 'sort_order' => 1,
                        'items' => [
                            ['food_name' => 'Rice', 'quantity' => 150, 'unit' => 'g', 'kcal' => 200.1, 'protein_g' => 4.05, 'carbs_g' => 44.7, 'fat_g' => 0.45],
                        ],
                    ],
                ],
            ]],
        ], $overrides);
    }

    private function coachBase(?User $trainee = null): string
    {
        return '/api/v1/coach/trainees/'.($trainee ?? $this->t)->id.'/nutrition-plans';
    }

    private function coachPlan(User $coach, ?array $payload = null): int
    {
        Sanctum::actingAs($coach);

        return (int) $this->postJson($this->coachBase(), $payload ?? $this->payload())->assertCreated()->json('data.id');
    }

    private function ownPlan(?array $payload = null): int
    {
        Sanctum::actingAs($this->t);

        return (int) $this->postJson('/api/v1/trainee/nutrition-plans', $payload ?? $this->payload(['title' => 'My own plan']))->assertCreated()->json('data.id');
    }

    // ------------------------------------------------------------ coach create + totals

    public function test_coach_creates_a_plan_with_server_derived_ownership_and_exact_decimal_totals(): void
    {
        Sanctum::actingAs($this->a);

        $response = $this->postJson($this->coachBase(), $this->payload())->assertCreated()
            ->assertJsonPath('data.source', 'coach')
            ->assertJsonPath('data.coach_id', $this->a->id)
            ->assertJsonPath('data.trainee_id', $this->t->id)
            ->assertJsonPath('data.is_active', true);

        // Plan = 300.55 + 120.45 + 200.1 = 621.1; protein 22.4; carbs 107.4; fat 9.9.
        $this->assertEquals(621.1, $response->json('data.totals.kcal'));
        $this->assertEquals(22.4, $response->json('data.totals.protein_g'));
        $this->assertEquals(107.4, $response->json('data.totals.carbs_g'));
        $this->assertEquals(9.9, $response->json('data.totals.fat_g'));
        $this->assertSame(3, $response->json('data.totals.item_count'));
        $this->assertEquals(621.1, $response->json('data.days.0.totals.kcal'));
        $this->assertEquals(421.0, $response->json('data.days.0.meals.0.totals.kcal'));
        $this->assertEquals(200.1, $response->json('data.days.0.meals.1.totals.kcal'));
        $this->assertSame('08:00', $response->json('data.days.0.meals.0.meal_time'));

        $plan = NutritionPlan::query()->findOrFail($response->json('data.id'));
        $this->assertSame($this->relA->id, $plan->relationship_id);
        $this->assertSame(1, AuditLog::query()->where('action', 'nutrition_plan.created')->count());
    }

    public function test_specific_days_sum_into_the_plan_total(): void
    {
        $day = fn (int $dow, float $kcal) => ['day_of_week' => $dow, 'meals' => [['name' => 'Meal', 'items' => [
            ['food_name' => 'Food', 'quantity' => 1, 'unit' => 'serving', 'kcal' => $kcal],
        ]]]];
        Sanctum::actingAs($this->a);

        $response = $this->postJson($this->coachBase(), $this->payload(['days' => [$day(1, 100.25), $day(3, 200.5)]]))->assertCreated();

        $this->assertEquals(300.75, $response->json('data.totals.kcal'));
        $this->assertEquals(100.25, $response->json('data.days.0.totals.kcal'));
        $this->assertSame([1, 3], collect($response->json('data.days'))->pluck('day_of_week')->all());
        $this->assertEquals(0, $response->json('data.totals.protein_g'));
    }

    public function test_audit_rows_hold_ids_and_counts_only(): void
    {
        $id = $this->coachPlan($this->a);
        $this->patchJson($this->coachBase()."/$id", ['title' => 'Renamed secret', 'days' => $this->payload()['days']])->assertOk();

        $logs = AuditLog::query()->where('action', 'like', 'nutrition_plan.%')->get();
        $this->assertEqualsCanonicalizing(['nutrition_plan.created', 'nutrition_plan.updated', 'nutrition_plan.tree_replaced'], $logs->pluck('action')->all());

        $json = $logs->pluck('metadata')->toJson();
        foreach (['Cutting plan', 'Renamed secret', 'Oats', 'Private note'] as $secret) {
            $this->assertStringNotContainsString($secret, $json);
        }
    }

    // ------------------------------------------------------------ multi-coach isolation

    public function test_coach_a_cannot_see_or_change_coach_b_or_trainee_own_plans(): void
    {
        $planB = $this->coachPlan($this->b);
        $own = $this->ownPlan();
        $planA = $this->coachPlan($this->a);

        Sanctum::actingAs($this->a);
        $this->assertSame([$planA], collect($this->getJson($this->coachBase())->assertOk()->json('data'))->pluck('id')->all());

        foreach ([$planB, $own] as $foreign) {
            $this->getJson($this->coachBase()."/$foreign")->assertNotFound();
            $this->patchJson($this->coachBase()."/$foreign", ['title' => 'Hijack'])->assertNotFound();
            $this->deleteJson($this->coachBase()."/$foreign")->assertNotFound();
            $this->postJson($this->coachBase()."/$foreign/activate")->assertNotFound();
            $this->postJson($this->coachBase()."/$foreign/deactivate")->assertNotFound();
        }

        $this->assertSame('Cutting plan', NutritionPlan::query()->findOrFail($planB)->title);
        $this->assertNull(NutritionPlan::withTrashed()->findOrFail($own)->deleted_at);
    }

    public function test_a_coach_cannot_use_a_plan_through_another_trainees_path(): void
    {
        $other = $this->createTrainee();
        $relOther = $this->linkCoach($this->a, $other);
        $this->assertNotNull($relOther);
        $planA = $this->coachPlan($this->a);

        Sanctum::actingAs($this->a);
        $this->getJson($this->coachBase($other)."/$planA")->assertNotFound();
        $this->patchJson($this->coachBase($other)."/$planA", ['title' => 'Moved'])->assertNotFound();
    }

    public function test_ownership_fields_and_ai_source_are_rejected(): void
    {
        Sanctum::actingAs($this->a);

        foreach (['source' => 'ai', 'coach_id' => $this->b->id, 'trainee_id' => 999, 'relationship_id' => $this->relB->id] as $field => $value) {
            $this->postJson($this->coachBase(), $this->payload([$field => $value]))->assertUnprocessable()->assertJsonValidationErrors($field);
        }

        Sanctum::actingAs($this->t);
        $this->postJson('/api/v1/trainee/nutrition-plans', $this->payload(['source' => 'coach']))->assertUnprocessable()->assertJsonValidationErrors('source');
        $this->postJson('/api/v1/trainee/nutrition-plans', $this->payload(['source' => 'ai']))->assertUnprocessable()->assertJsonValidationErrors('source');
        $this->assertSame(0, NutritionPlan::query()->count());
    }

    // ------------------------------------------------------------ service isolation + expiry

    public function test_workout_only_coach_is_blocked_identically_to_an_unrelated_coach(): void
    {
        $workoutOnly = $this->createCoach();
        $this->linkCoach($workoutOnly, $this->t, services: ['workout']);
        $unrelated = $this->createCoach();
        $planId = $this->coachPlan($this->a);

        $statuses = [];
        foreach ([$workoutOnly, $unrelated] as $coach) {
            Sanctum::actingAs($coach);
            $responses = [
                $this->getJson($this->coachBase()),
                $this->postJson($this->coachBase(), $this->payload()),
                $this->getJson($this->coachBase()."/$planId"),
                $this->patchJson($this->coachBase()."/$planId", ['title' => 'x y']),
                $this->deleteJson($this->coachBase()."/$planId"),
                $this->postJson($this->coachBase()."/$planId/activate"),
            ];
            foreach ($responses as $response) {
                $response->assertForbidden();
            }
            $statuses[] = array_map(fn ($r) => [$r->status(), $r->json()], $responses);
        }

        $this->assertSame($statuses[0], $statuses[1]);
        $this->assertSame(1, NutritionPlan::query()->count());
    }

    public function test_a_nutrition_only_coach_cannot_reach_workout_data_but_can_manage_nutrition(): void
    {
        $nutritionOnly = $this->createCoach();
        $this->linkCoach($nutritionOnly, $this->t, services: ['nutrition']);

        Sanctum::actingAs($nutritionOnly);
        $this->getJson("/api/v1/coach/trainees/{$this->t->id}/workouts")->assertForbidden();
        $this->postJson($this->coachBase(), $this->payload())->assertCreated();
    }

    public function test_expired_and_revoked_entitlements_and_ended_relationships_block_the_coach_but_not_trainee_history(): void
    {
        $planId = $this->coachPlan($this->a);

        ServiceEntitlement::query()->where('relationship_id', $this->relA->id)->where('service', 'nutrition')
            ->update(['ends_at' => now()->subMinute(), 'starts_at' => now()->subDay()]);

        Sanctum::actingAs($this->a);
        $this->getJson($this->coachBase())->assertForbidden();
        $this->getJson($this->coachBase()."/$planId")->assertForbidden();
        $this->patchJson($this->coachBase()."/$planId", ['title' => 'Late edit'])->assertForbidden();
        $this->postJson($this->coachBase(), $this->payload())->assertForbidden();
        $this->postJson($this->coachBase()."/$planId/activate")->assertForbidden();

        // The trainee keeps read access to the historical coach plan, can not change it, and the workspace hides it.
        Sanctum::actingAs($this->t);
        $this->getJson("/api/v1/trainee/nutrition-plans/$planId")->assertOk()->assertJsonPath('data.coach_id', $this->a->id);
        $this->assertContains($planId, collect($this->getJson('/api/v1/trainee/nutrition-plans')->json('data'))->pluck('id')->all());
        $this->patchJson("/api/v1/trainee/nutrition-plans/$planId", ['title' => 'Mine now'])->assertNotFound();
        $this->deleteJson("/api/v1/trainee/nutrition-plans/$planId")->assertNotFound();
        $this->getJson("/api/v1/trainee/coaches/{$this->a->id}/workspace")->assertOk()
            ->assertJsonPath('data.nutrition.status', 'not_included')
            ->assertJsonPath('data.nutrition.plans', []);
        $this->assertSame('Cutting plan', NutritionPlan::query()->findOrFail($planId)->title);
    }

    public function test_an_ended_relationship_blocks_the_coach(): void
    {
        $planId = $this->coachPlan($this->a);
        $this->relA->forceFill(['status' => 'ended', 'ended_at' => now()])->save();

        Sanctum::actingAs($this->a);
        $this->getJson($this->coachBase()."/$planId")->assertForbidden();
        $this->postJson($this->coachBase(), $this->payload())->assertForbidden();
    }

    public function test_an_entitlement_on_one_relationship_never_grants_another(): void
    {
        $c = $this->createCoach();
        $this->linkCoach($c, $this->createTrainee()); // c has nutrition for a different trainee only

        Sanctum::actingAs($c);
        $this->getJson($this->coachBase())->assertForbidden();
    }

    // ------------------------------------------------------------ subscriptions

    public function test_expired_coach_subscription_allows_reads_but_not_writes(): void
    {
        $planId = $this->coachPlan($this->a);
        $this->expireSubscriptions($this->a);

        Sanctum::actingAs($this->a);
        $this->getJson($this->coachBase())->assertOk();
        $this->getJson($this->coachBase()."/$planId")->assertOk();

        $writes = [
            $this->postJson($this->coachBase(), $this->payload()),
            $this->patchJson($this->coachBase()."/$planId", ['title' => 'Late edit']),
            $this->deleteJson($this->coachBase()."/$planId"),
            $this->postJson($this->coachBase()."/$planId/deactivate"),
            $this->postJson($this->coachBase()."/$planId/activate"),
        ];
        foreach ($writes as $response) {
            $response->assertForbidden()->assertJsonPath('code', 'subscription_expired');
        }

        $this->assertTrue((bool) NutritionPlan::query()->findOrFail($planId)->is_active);
    }

    // ------------------------------------------------------------ trainee own plans

    public function test_trainee_creates_edits_and_soft_deletes_their_own_plan(): void
    {
        Sanctum::actingAs($this->t);

        $created = $this->postJson('/api/v1/trainee/nutrition-plans', $this->payload(['title' => 'My plan']))->assertCreated()
            ->assertJsonPath('data.source', 'trainee')
            ->assertJsonPath('data.coach_id', null);
        $id = $created->json('data.id');
        $this->assertNull(NutritionPlan::query()->findOrFail($id)->relationship_id);

        $this->patchJson("/api/v1/trainee/nutrition-plans/$id", ['title' => 'Edited', 'is_active' => false])->assertOk()
            ->assertJsonPath('data.title', 'Edited')->assertJsonPath('data.is_active', false);
        $this->assertTrue(AuditLog::query()->where('action', 'nutrition_plan.deactivated')->exists());

        $this->deleteJson("/api/v1/trainee/nutrition-plans/$id")->assertNoContent();
        $this->getJson("/api/v1/trainee/nutrition-plans/$id")->assertNotFound();
        $this->assertSame([], $this->getJson('/api/v1/trainee/nutrition-plans')->json('data'));

        $row = NutritionPlan::withTrashed()->findOrFail($id);
        $this->assertNotNull($row->deleted_at);
        $this->assertSame($this->t->id, (int) $row->deleted_by);
        $this->assertSame(0, NutritionPlanDay::query()->count());
        $this->assertSame(0, NutritionItem::query()->count());
        $this->assertSame(3, NutritionItem::onlyTrashed()->whereNotNull('deleted_by')->count());
    }

    public function test_trainee_cannot_read_or_change_other_trainees_plans(): void
    {
        $other = $this->createTrainee();
        Sanctum::actingAs($other);
        $otherId = (int) $this->postJson('/api/v1/trainee/nutrition-plans', $this->payload())->assertCreated()->json('data.id');

        Sanctum::actingAs($this->t);
        $this->getJson("/api/v1/trainee/nutrition-plans/$otherId")->assertNotFound();
        $this->patchJson("/api/v1/trainee/nutrition-plans/$otherId", ['title' => 'Hijack'])->assertNotFound();
        $this->deleteJson("/api/v1/trainee/nutrition-plans/$otherId")->assertNotFound();
        $this->assertSame([], $this->getJson('/api/v1/trainee/nutrition-plans')->json('data'));
    }

    public function test_expired_trainee_is_read_only_but_keeps_reads(): void
    {
        $own = $this->ownPlan();
        $coachPlan = $this->coachPlan($this->a);
        $this->expireSubscriptions($this->t);

        Sanctum::actingAs($this->t);
        $this->getJson('/api/v1/trainee/nutrition-plans')->assertOk();
        $this->getJson("/api/v1/trainee/nutrition-plans/$own")->assertOk();
        $this->getJson("/api/v1/trainee/nutrition-plans/$coachPlan")->assertOk();

        $this->postJson('/api/v1/trainee/nutrition-plans', $this->payload())->assertForbidden()->assertJsonPath('code', 'subscription_expired');
        $this->patchJson("/api/v1/trainee/nutrition-plans/$own", ['title' => 'Edited'])->assertForbidden()->assertJsonPath('code', 'subscription_expired');
        $this->assertSame('My own plan', NutritionPlan::query()->findOrFail($own)->title);
    }

    public function test_trainee_list_filters_by_source_and_coach_with_active_first(): void
    {
        $own = $this->ownPlan();
        $planA = $this->coachPlan($this->a);
        $planB = $this->coachPlan($this->b);

        Sanctum::actingAs($this->b);
        $this->postJson($this->coachBase()."/$planB/deactivate")->assertOk();

        Sanctum::actingAs($this->t);
        $ids = fn (string $query) => collect($this->getJson('/api/v1/trainee/nutrition-plans'.$query)->assertOk()->json('data'))->pluck('id')->all();

        $this->assertSame([$planA, $own, $planB], $ids(''));
        $this->assertSame([$own], $ids('?source=trainee'));
        $this->assertSame([$planA, $planB], $ids('?source=coach'));
        $this->assertSame([$planB], $ids('?coach_id='.$this->b->id));
        $this->getJson('/api/v1/trainee/nutrition-plans?source=robot')->assertUnprocessable();
    }

    public function test_coaches_and_trainees_cannot_cross_role_boundaries(): void
    {
        Sanctum::actingAs($this->a);
        $this->getJson('/api/v1/trainee/nutrition-plans')->assertForbidden();
        Sanctum::actingAs($this->t);
        $this->getJson($this->coachBase())->assertForbidden();
    }

    // ------------------------------------------------------------ workspace

    public function test_workspace_nutrition_lists_only_that_coachs_plans_while_the_entitlement_is_live(): void
    {
        $planA = $this->coachPlan($this->a);
        $this->coachPlan($this->b);
        $this->ownPlan();

        Sanctum::actingAs($this->t);
        $response = $this->getJson("/api/v1/trainee/coaches/{$this->a->id}/workspace")->assertOk()
            ->assertJsonPath('data.nutrition.status', 'available');
        $this->assertSame([$planA], collect($response->json('data.nutrition.plans'))->pluck('id')->all());
        $this->assertNotEmpty($response->json('data.nutrition.plans.0.days'));
        $this->assertEquals(621.1, $response->json('data.nutrition.plans.0.totals.kcal'));
    }

    public function test_workspace_hides_nutrition_for_a_workout_only_relationship(): void
    {
        $coach = $this->createCoach();
        $this->linkCoach($coach, $this->t, services: ['workout']);

        Sanctum::actingAs($this->t);
        $this->getJson("/api/v1/trainee/coaches/{$coach->id}/workspace")->assertOk()
            ->assertJsonPath('data.nutrition.status', 'not_included');
    }

    // ------------------------------------------------------------ history + shape

    public function test_replacing_the_tree_soft_deletes_old_rows_and_inserts_new_ones(): void
    {
        $id = $this->coachPlan($this->a);
        $oldDays = NutritionPlanDay::query()->pluck('id')->all();
        $oldMeals = NutritionMeal::query()->pluck('id')->all();
        $oldItems = NutritionItem::query()->pluck('id')->all();

        $new = ['days' => [['day_of_week' => 2, 'meals' => [['name' => 'Dinner', 'items' => [
            ['food_name' => 'Fish', 'quantity' => 200, 'unit' => 'g', 'kcal' => 250.5, 'protein_g' => 30, 'carbs_g' => 0, 'fat_g' => 12],
        ]]]]]];

        Sanctum::actingAs($this->a);
        $response = $this->patchJson($this->coachBase()."/$id", $new)->assertOk();

        $this->assertSame(1, count($response->json('data.days')));
        $this->assertSame('Dinner', $response->json('data.days.0.meals.0.name'));
        $this->assertEquals(250.5, $response->json('data.totals.kcal'));

        $this->assertSame(count($oldDays), NutritionPlanDay::onlyTrashed()->whereIn('id', $oldDays)->where('deleted_by', $this->a->id)->count());
        $this->assertSame(count($oldMeals), NutritionMeal::onlyTrashed()->whereIn('id', $oldMeals)->where('deleted_by', $this->a->id)->count());
        $this->assertSame(count($oldItems), NutritionItem::onlyTrashed()->whereIn('id', $oldItems)->where('deleted_by', $this->a->id)->count());
        $this->assertSame(1, NutritionPlanDay::query()->count());
        $this->assertSame(0, NutritionPlanDay::query()->whereIn('id', $oldDays)->count());

        $log = AuditLog::query()->where('action', 'nutrition_plan.tree_replaced')->firstOrFail();
        $this->assertSame(3, $log->metadata['replaced_items']);
        $this->assertSame(1, $log->metadata['items']);
    }

    public function test_header_only_update_keeps_the_tree_and_activation_is_audited(): void
    {
        $id = $this->coachPlan($this->a);
        $before = NutritionItem::query()->pluck('id')->all();

        Sanctum::actingAs($this->a);
        $this->patchJson($this->coachBase()."/$id", ['title' => 'New title', 'notes' => null])->assertOk()->assertJsonPath('data.title', 'New title');
        $this->postJson($this->coachBase()."/$id/deactivate")->assertOk()->assertJsonPath('data.is_active', false);
        $this->postJson($this->coachBase()."/$id/activate")->assertOk()->assertJsonPath('data.is_active', true);

        $this->assertSame($before, NutritionItem::query()->pluck('id')->all());
        $this->assertSame(0, NutritionItem::onlyTrashed()->count());
        foreach (['nutrition_plan.updated', 'nutrition_plan.deactivated', 'nutrition_plan.activated'] as $action) {
            $this->assertSame(1, AuditLog::query()->where('action', $action)->count(), $action);
        }
        $this->assertFalse(AuditLog::query()->where('action', 'nutrition_plan.tree_replaced')->exists());
    }

    public function test_deleting_a_coach_plan_hides_it_from_the_trainee_but_keeps_history(): void
    {
        $id = $this->coachPlan($this->a);

        Sanctum::actingAs($this->a);
        $this->deleteJson($this->coachBase()."/$id")->assertNoContent();
        $this->getJson($this->coachBase()."/$id")->assertNotFound();

        Sanctum::actingAs($this->t);
        $this->getJson("/api/v1/trainee/nutrition-plans/$id")->assertNotFound();
        $this->assertSame($this->a->id, (int) NutritionPlan::withTrashed()->findOrFail($id)->deleted_by);
        $this->assertTrue(AuditLog::query()->where('action', 'nutrition_plan.deleted')->exists());
    }

    // ------------------------------------------------------------ validation

    public function test_validation_rejects_bad_values(): void
    {
        Sanctum::actingAs($this->a);
        $item = fn (array $o) => $this->payload(['days' => [['day_of_week' => null, 'meals' => [['name' => 'M', 'items' => [array_replace(
            ['food_name' => 'Food', 'quantity' => 1, 'unit' => 'g', 'kcal' => 10, 'protein_g' => 1, 'carbs_g' => 1, 'fat_g' => 1], $o
        )]]]]]]);

        $cases = [
            ['quantity', -1], ['kcal', -0.01], ['protein_g', -1], ['carbs_g', -1], ['fat_g', -1],
            ['unit', 'pound'], ['unit', null], ['food_name', ''], ['kcal', 'abc'], ['kcal', null],
        ];
        foreach ($cases as [$field, $value]) {
            $this->postJson($this->coachBase(), $item([$field => $value]))->assertUnprocessable()
                ->assertJsonValidationErrors("days.0.meals.0.items.0.$field");
        }

        foreach (['g', 'kg', 'ml', 'l', 'piece', 'cup', 'tbsp', 'tsp', 'serving'] as $unit) {
            $this->postJson($this->coachBase(), $item(['unit' => $unit]))->assertCreated();
        }

        $this->postJson($this->coachBase(), $this->payload(['title' => '']))->assertUnprocessable()->assertJsonValidationErrors('title');
        $this->postJson($this->coachBase(), $this->payload(['days' => []]))->assertUnprocessable()->assertJsonValidationErrors('days');
        $this->postJson($this->coachBase(), $this->payload(['starts_on' => '2026-12-10', 'ends_on' => '2026-12-01']))->assertUnprocessable()->assertJsonValidationErrors('ends_on');

        $meal = ['name' => 'M', 'meal_time' => '25:99', 'items' => [['food_name' => 'F', 'quantity' => 1, 'unit' => 'g', 'kcal' => 1]]];
        $this->postJson($this->coachBase(), $this->payload(['days' => [['day_of_week' => null, 'meals' => [$meal]]]]))
            ->assertUnprocessable()->assertJsonValidationErrors('days.0.meals.0.meal_time');
    }

    public function test_day_shape_is_one_every_day_row_or_distinct_specific_days(): void
    {
        Sanctum::actingAs($this->a);
        $meals = [['name' => 'M', 'items' => [['food_name' => 'F', 'quantity' => 1, 'unit' => 'g', 'kcal' => 1]]]];

        $bad = [
            [['day_of_week' => null, 'meals' => $meals], ['day_of_week' => 1, 'meals' => $meals]],
            [['day_of_week' => null, 'meals' => $meals], ['day_of_week' => null, 'meals' => $meals]],
            [['day_of_week' => 2, 'meals' => $meals], ['day_of_week' => 2, 'meals' => $meals]],
            [['day_of_week' => 8, 'meals' => $meals]],
            [['day_of_week' => 0, 'meals' => $meals]],
        ];
        foreach ($bad as $days) {
            $this->postJson($this->coachBase(), $this->payload(['days' => $days]))->assertUnprocessable();
        }

        $this->postJson($this->coachBase(), $this->payload(['days' => [['day_of_week' => 1, 'meals' => $meals], ['day_of_week' => 7, 'meals' => $meals]]]))->assertCreated();
        $this->assertSame(1, NutritionPlan::query()->count());
    }

    public function test_update_requires_at_least_one_editable_field(): void
    {
        $id = $this->coachPlan($this->a);

        $this->patchJson($this->coachBase()."/$id", [])->assertUnprocessable()->assertJsonValidationErrors('plan');
    }

    public function test_unauthenticated_requests_are_rejected(): void
    {
        $this->getJson($this->coachBase())->assertUnauthorized();
        $this->getJson('/api/v1/trainee/nutrition-plans')->assertUnauthorized();
    }
}
