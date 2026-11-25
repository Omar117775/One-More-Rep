<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Food;
use App\Models\FoodLogEntry;
use App\Models\Subscription;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesFoods;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;

/** Food log: manual add, idempotency, immutable snapshots, isolation, gating and daily summary targets. */
class FoodLogTest extends FeatureTestCase
{
    use CreatesFoods;
    use CreatesTrainingData;
    use CreatesUsers;

    private User $trainee;

    private Food $rice;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-11-04 12:00:00', 'UTC')); // a Wednesday
        $this->trainee = $this->createTrainee();
        $this->rice = $this->makeFood([
            'name_en' => 'Rice, white, cooked', 'kcal' => 130, 'protein_g' => 2.7, 'carbs_g' => 28, 'fat_g' => 0.3, 'fiber_g' => 0.4, 'sodium_mg' => null,
        ]);
    }

    private function add(array $overrides = [], ?User $as = null)
    {
        Sanctum::actingAs($as ?? $this->trainee);

        // A null override removes the key (the field is simply not sent).
        return $this->postJson('/api/v1/trainee/food-log', array_filter(array_merge([
            'food_id' => $this->rice->id, 'grams' => 150, 'meal' => 'lunch',
        ], $overrides), fn ($value) => $value !== null));
    }

    // ------------------------------------------------------------------ add

    public function test_manual_add_by_grams_computes_the_snapshot_server_side(): void
    {
        $this->add()->assertCreated()
            ->assertJsonPath('data.food_name', 'Rice, white, cooked')
            ->assertJsonPath('data.unit', 'g')
            ->assertJsonPath('data.grams', 150)
            ->assertJsonPath('data.nutrients.kcal', 195)
            ->assertJsonPath('data.nutrients.protein_g', 4.1)
            ->assertJsonPath('data.nutrients.carbs_g', 42)
            ->assertJsonPath('data.nutrients.fat_g', 0.5)
            ->assertJsonPath('data.nutrients.fiber_g', 0.6)
            ->assertJsonPath('data.nutrients.sodium_mg', null)
            ->assertJsonPath('data.data_quality', 'measured')
            ->assertJsonPath('data.confidence', 'high')
            ->assertJsonPath('data.source', 'manual')
            ->assertJsonPath('data.logged_on', '2026-11-04');

        $this->assertSame(1, AuditLog::query()->where('action', 'food_log.created')->count());
    }

    public function test_manual_add_by_portion_and_count(): void
    {
        $cup = $this->makePortion($this->rice, '1 cup', 158, true);

        $this->add(['grams' => null, 'portion_id' => $cup->id, 'count' => 1.5])->assertCreated()
            ->assertJsonPath('data.unit', 'portion')
            ->assertJsonPath('data.portion_name', '1 cup')
            ->assertJsonPath('data.quantity', 1.5)
            ->assertJsonPath('data.grams', 237)
            ->assertJsonPath('data.nutrients.kcal', 308);
    }

    public function test_entries_carry_display_only_arabic_names_next_to_the_english_snapshots(): void
    {
        $this->rice->forceFill(['name_ar' => 'أرز أبيض، مطبوخ'])->save();
        $cup = $this->makePortion($this->rice, '1 cup', 158, true);
        $cup->forceFill(['name_ar' => '1 كوب'])->save();
        $plain = $this->makeFood(['name_en' => 'Plain food without Arabic']);

        $this->add(['grams' => null, 'portion_id' => $cup->id, 'count' => 1])->assertCreated()
            ->assertJsonPath('data.food_name', 'Rice, white, cooked')
            ->assertJsonPath('data.food_name_ar', 'أرز أبيض، مطبوخ')
            ->assertJsonPath('data.portion_name', '1 cup')
            ->assertJsonPath('data.portion_name_ar', '1 كوب');
        $this->add(['food_id' => $plain->id])->assertCreated()
            ->assertJsonPath('data.food_name_ar', null)
            ->assertJsonPath('data.portion_name_ar', null);

        $entries = collect($this->getJson('/api/v1/trainee/food-log?date=2026-11-04')->assertOk()->json('data.entries'));
        $this->assertSame(['أرز أبيض، مطبوخ', null], $entries->pluck('food_name_ar')->all());
        $this->assertSame(['Rice, white, cooked', 'Plain food without Arabic'], $entries->pluck('food_name')->all(), 'the English snapshot stays the record');

        // Intended: after the catalogue food/portion is deactivated or soft deleted, the trainee's OWN past entry keeps
        // showing the Arabic name of the food they logged (same item as the English snapshot; no other user's data).
        $this->rice->forceFill(['is_active' => false])->save();
        $this->rice->delete();
        $cup->delete();
        $entries = collect($this->getJson('/api/v1/trainee/food-log?date=2026-11-04')->assertOk()->json('data.entries'));
        $this->assertSame('أرز أبيض، مطبوخ', $entries->first()['food_name_ar']);
        $this->assertSame('1 كوب', $entries->first()['portion_name_ar']);
    }

    public function test_estimate_foods_give_medium_confidence(): void
    {
        $estimate = $this->makeFood(['data_quality' => 'estimate']);

        $this->add(['food_id' => $estimate->id])->assertCreated()
            ->assertJsonPath('data.data_quality', 'estimate')
            ->assertJsonPath('data.confidence', 'medium');
    }

    public function test_a_repeated_client_entry_id_returns_the_existing_entry_with_200(): void
    {
        $uuid = (string) Str::uuid();

        $first = $this->add(['client_entry_id' => $uuid])->assertCreated()->json('data.id');
        $second = $this->add(['client_entry_id' => $uuid, 'grams' => 999])->assertOk()->json('data');

        $this->assertSame($first, $second['id']);
        $this->assertEquals(150, $second['grams']);
        $this->assertSame(1, FoodLogEntry::query()->count());
    }

    public function test_the_same_client_entry_id_of_another_user_is_independent(): void
    {
        $uuid = (string) Str::uuid();
        $other = $this->createTrainee();

        $this->add(['client_entry_id' => $uuid])->assertCreated();
        $this->add(['client_entry_id' => $uuid], $other)->assertCreated();

        $this->assertSame(2, FoodLogEntry::query()->count());
    }

    public function test_validation_rejects_bad_amounts_and_client_supplied_numbers(): void
    {
        $cup = $this->makePortion($this->rice, '1 cup', 158);
        $otherFoodPortion = $this->makePortion($this->makeFood(), 'bowl', 100);

        $this->add(['grams' => 0])->assertUnprocessable()->assertJsonValidationErrors('grams');
        $this->add(['grams' => 25000])->assertUnprocessable()->assertJsonValidationErrors('grams');
        $this->add(['grams' => null])->assertUnprocessable();
        $this->add(['portion_id' => $cup->id, 'count' => 1])->assertUnprocessable()->assertJsonValidationErrors('grams');
        $this->add(['grams' => null, 'portion_id' => $cup->id])->assertUnprocessable()->assertJsonValidationErrors('count');
        $this->add(['grams' => null, 'portion_id' => $otherFoodPortion->id, 'count' => 1])->assertUnprocessable()->assertJsonValidationErrors('portion_id');
        $this->add(['meal' => 'brunch'])->assertUnprocessable()->assertJsonValidationErrors('meal');
        $this->add(['food_id' => 999999])->assertUnprocessable()->assertJsonValidationErrors('food_id');
        $this->add(['client_entry_id' => 'not-a-uuid'])->assertUnprocessable()->assertJsonValidationErrors('client_entry_id');

        foreach (['kcal' => 1, 'protein_g' => 1, 'source' => 'ai_parsed', 'confidence' => 'high', 'user_id' => 1, 'data_quality' => 'measured'] as $field => $value) {
            $this->add([$field => $value])->assertUnprocessable()->assertJsonValidationErrors($field);
        }

        $this->assertSame(0, FoodLogEntry::query()->count());
    }

    public function test_inactive_and_deleted_foods_cannot_be_logged(): void
    {
        $inactive = $this->makeFood(['is_active' => false]);
        $deleted = $this->makeFood();
        $deleted->delete();

        $this->add(['food_id' => $inactive->id])->assertUnprocessable()->assertJsonValidationErrors('food_id');
        $this->add(['food_id' => $deleted->id])->assertUnprocessable()->assertJsonValidationErrors('food_id');
    }

    public function test_dates_are_bounded_and_default_to_today_in_the_trainee_timezone(): void
    {
        $this->add(['date' => '2026-11-06'])->assertUnprocessable()->assertJsonValidationErrors('date');
        $this->add(['date' => '2025-10-01'])->assertUnprocessable()->assertJsonValidationErrors('date');
        $this->add(['date' => '2026-11-05'])->assertCreated();

        // 12:00 UTC on 4 November is already 5 November in Auckland.
        $nz = $this->createTrainee();
        $nz->traineeProfile->forceFill(['timezone' => 'Pacific/Auckland'])->save();
        $this->add([], $nz->fresh())->assertCreated()->assertJsonPath('data.logged_on', '2026-11-05');
    }

    // ------------------------------------------------------------------ snapshots

    public function test_snapshots_never_change_when_the_food_is_edited_and_edits_recompute_from_the_snapshot(): void
    {
        $id = $this->add()->assertCreated()->json('data.id');

        $this->rice->forceFill(['kcal' => 500, 'protein_g' => 50, 'name_en' => 'Renamed'])->save();

        Sanctum::actingAs($this->trainee);
        $this->getJson('/api/v1/trainee/food-log?date=2026-11-04')
            ->assertOk()
            ->assertJsonPath('data.entries.0.food_name', 'Rice, white, cooked')
            ->assertJsonPath('data.entries.0.nutrients.kcal', 195)
            ->assertJsonPath('data.totals.kcal', 195);

        // Doubling the amount uses the 130 kcal/100 g captured at log time, not the edited 500.
        $this->patchJson("/api/v1/trainee/food-log/{$id}", ['grams' => 300])->assertOk()
            ->assertJsonPath('data.nutrients.kcal', 390)
            ->assertJsonPath('data.nutrients.protein_g', 8.1);

        $this->rice->delete();
        $this->getJson('/api/v1/trainee/food-log?date=2026-11-04')->assertOk()->assertJsonPath('data.entries.0.nutrients.kcal', 390);
    }

    public function test_patch_changes_meal_date_and_portion_count(): void
    {
        $cup = $this->makePortion($this->rice, '1 cup', 100);
        $id = $this->add(['grams' => null, 'portion_id' => $cup->id, 'count' => 1])->assertCreated()->json('data.id');

        Sanctum::actingAs($this->trainee);
        $this->patchJson("/api/v1/trainee/food-log/{$id}", ['meal' => 'dinner', 'date' => '2026-11-03', 'count' => 2])->assertOk()
            ->assertJsonPath('data.meal', 'dinner')
            ->assertJsonPath('data.logged_on', '2026-11-03')
            ->assertJsonPath('data.grams', 200)
            ->assertJsonPath('data.nutrients.kcal', 260);

        // count alone is meaningless for a gram entry
        $gramEntry = $this->add()->json('data.id');
        $this->patchJson("/api/v1/trainee/food-log/{$gramEntry}", ['count' => 2])->assertUnprocessable()->assertJsonValidationErrors('count');
        $this->patchJson("/api/v1/trainee/food-log/{$id}", ['food_id' => 1])->assertUnprocessable();
        $this->patchJson("/api/v1/trainee/food-log/{$id}", ['kcal' => 1])->assertUnprocessable();
        $this->patchJson("/api/v1/trainee/food-log/{$id}", ['grams' => 100, 'count' => 1])->assertUnprocessable();
        // a portion without a count is a validation error, never a server error
        $this->patchJson("/api/v1/trainee/food-log/{$id}", ['portion_id' => $cup->id])->assertUnprocessable()->assertJsonValidationErrors('count');
    }

    public function test_delete_soft_deletes_and_is_audited(): void
    {
        $id = $this->add()->assertCreated()->json('data.id');

        Sanctum::actingAs($this->trainee);
        $this->deleteJson("/api/v1/trainee/food-log/{$id}")->assertNoContent();

        $this->assertSoftDeleted('food_log_entries', ['id' => $id]);
        $this->assertSame(1, AuditLog::query()->where('action', 'food_log.deleted')->count());
        $this->getJson('/api/v1/trainee/food-log?date=2026-11-04')->assertJsonPath('data.entries', []);
    }

    // ------------------------------------------------------------------ totals

    public function test_daily_totals_sum_snapshots_and_mark_unknown_nutrients(): void
    {
        $noFiber = $this->makeFood(['kcal' => 50, 'protein_g' => 1, 'carbs_g' => 10, 'fat_g' => 0, 'fiber_g' => null, 'sodium_mg' => 100]);
        $this->add()->assertCreated();
        $this->add(['food_id' => $noFiber->id, 'grams' => 200, 'meal' => 'snack'])->assertCreated();

        Sanctum::actingAs($this->trainee);
        $this->getJson('/api/v1/trainee/food-log?date=2026-11-04')->assertOk()
            ->assertJsonPath('data.totals.kcal', 295)
            ->assertJsonPath('data.totals.protein_g', 6.1)
            ->assertJsonPath('data.totals.fiber_g', 0.6)
            ->assertJsonPath('data.totals.sodium_mg', 200)
            ->assertJsonPath('data.totals.unknown', ['fiber_g', 'sodium_mg']);

        $this->getJson('/api/v1/trainee/food-log?date=2026-11-03')->assertOk()
            ->assertJsonPath('data.totals.kcal', 0)
            ->assertJsonPath('data.totals.unknown', []);
        $this->getJson('/api/v1/trainee/food-log?date=nope')->assertUnprocessable();
    }

    // ------------------------------------------------------------------ isolation and roles

    public function test_other_trainees_entries_are_invisible_and_untouchable(): void
    {
        $id = $this->add()->assertCreated()->json('data.id');
        $other = $this->createTrainee();

        Sanctum::actingAs($other);
        $this->getJson('/api/v1/trainee/food-log?date=2026-11-04')->assertOk()->assertJsonPath('data.entries', []);
        $this->patchJson("/api/v1/trainee/food-log/{$id}", ['grams' => 1])->assertNotFound();
        $this->deleteJson("/api/v1/trainee/food-log/{$id}")->assertNotFound();
        $this->assertNull(FoodLogEntry::query()->find($id)->deleted_at);
        $this->assertEquals(150, FoodLogEntry::query()->find($id)->grams);
    }

    public function test_coaches_and_admins_cannot_use_the_trainee_food_log(): void
    {
        $this->add()->assertCreated();

        foreach ([$this->createCoach(), $this->createSuperAdmin()] as $user) {
            Sanctum::actingAs($user);
            $this->getJson('/api/v1/trainee/food-log')->assertForbidden();
            $this->getJson('/api/v1/trainee/food-log/summary')->assertForbidden();
            $this->postJson('/api/v1/trainee/food-log', ['food_id' => $this->rice->id, 'grams' => 10, 'meal' => 'lunch'])->assertForbidden();
        }

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/trainee/food-log')->assertUnauthorized();
    }

    // ------------------------------------------------------------------ gating

    public function test_a_workout_only_plan_cannot_write_the_food_log_but_can_read_and_delete(): void
    {
        $id = $this->add()->assertCreated()->json('data.id');
        Subscription::query()->where('user_id', $this->trainee->id)->update(['features_nutrition' => false]);

        $this->add(['grams' => 10])->assertForbidden()
            ->assertJsonPath('code', 'subscription_feature_required')
            ->assertJsonPath('feature', 'nutrition');
        $this->patchJson("/api/v1/trainee/food-log/{$id}", ['grams' => 10])->assertForbidden()
            ->assertJsonPath('code', 'subscription_feature_required');

        $this->getJson('/api/v1/trainee/food-log?date=2026-11-04')->assertOk()->assertJsonCount(1, 'data.entries');
        $this->getJson('/api/v1/trainee/food-log/summary?date=2026-11-04')->assertOk();
        $this->deleteJson("/api/v1/trainee/food-log/{$id}")->assertNoContent();
    }

    public function test_an_expired_subscription_cannot_write_but_can_read(): void
    {
        $id = $this->add()->assertCreated()->json('data.id');
        $this->expireSubscriptions($this->trainee);

        $this->add(['grams' => 10])->assertForbidden();
        $this->patchJson("/api/v1/trainee/food-log/{$id}", ['grams' => 10])->assertForbidden();
        $this->getJson('/api/v1/trainee/food-log?date=2026-11-04')->assertOk();
    }

    public function test_write_rate_limit_is_registered(): void
    {
        $route = app('router')->getRoutes()->match(app('request')->create('/api/v1/trainee/food-log', 'POST'));
        $this->assertContains('throttle:food-log-writes', $route->gatherMiddleware());
    }

    // ------------------------------------------------------------------ summary targets

    /** @return array<string, mixed> */
    private function planPayload(string $title, float $kcal, float $protein, ?int $dayOfWeek = null): array
    {
        return [
            'title' => $title,
            'days' => [[
                'day_of_week' => $dayOfWeek,
                'meals' => [['name' => 'All day', 'sort_order' => 0, 'items' => [
                    ['food_name' => 'Target', 'quantity' => 1, 'unit' => 'serving', 'kcal' => $kcal, 'protein_g' => $protein, 'carbs_g' => 200, 'fat_g' => 60],
                ]]],
            ]],
        ];
    }

    public function test_summary_without_a_plan_has_null_targets_and_never_invents_any(): void
    {
        $this->add()->assertCreated();

        Sanctum::actingAs($this->trainee);
        $this->getJson('/api/v1/trainee/food-log/summary?date=2026-11-04')->assertOk()
            ->assertJsonPath('data.date', '2026-11-04')
            ->assertJsonPath('data.entry_count', 1)
            ->assertJsonPath('data.totals.kcal', 195)
            ->assertJsonPath('data.plan', null)
            ->assertJsonPath('data.targets', null)
            ->assertJsonPath('data.remaining', null);
    }

    public function test_summary_uses_the_own_active_plan_and_reports_remaining(): void
    {
        Sanctum::actingAs($this->trainee);
        $this->postJson('/api/v1/trainee/nutrition-plans', $this->planPayload('Mine', 2000, 150))->assertCreated();
        $this->add()->assertCreated();

        Sanctum::actingAs($this->trainee);
        $this->getJson('/api/v1/trainee/food-log/summary?date=2026-11-04')->assertOk()
            ->assertJsonPath('data.plan.source', 'trainee')
            ->assertJsonPath('data.targets.kcal', 2000)
            ->assertJsonPath('data.targets.protein_g', 150)
            ->assertJsonPath('data.remaining.kcal', 1805)
            ->assertJsonPath('data.remaining.protein_g', 145.9)
            ->assertJsonPath('data.remaining.carbs_g', 158);
    }

    public function test_a_coach_plan_has_priority_over_the_trainee_plan_while_live(): void
    {
        $coach = $this->createCoach();
        $relationship = $this->linkCoach($coach, $this->trainee);

        Sanctum::actingAs($this->trainee);
        $this->postJson('/api/v1/trainee/nutrition-plans', $this->planPayload('Mine', 1800, 120))->assertCreated();
        Sanctum::actingAs($coach);
        $coachPlan = $this->postJson("/api/v1/coach/trainees/{$this->trainee->id}/nutrition-plans", $this->planPayload('Coach', 2500, 180))->assertCreated()->json('data.id');

        Sanctum::actingAs($this->trainee);
        $this->getJson('/api/v1/trainee/food-log/summary?date=2026-11-04')->assertOk()
            ->assertJsonPath('data.plan.source', 'coach')
            ->assertJsonPath('data.plan.id', $coachPlan)
            ->assertJsonPath('data.targets.kcal', 2500);

        // The coach deactivates the plan: the trainee plan applies.
        Sanctum::actingAs($coach);
        $this->postJson("/api/v1/coach/trainees/{$this->trainee->id}/nutrition-plans/{$coachPlan}/deactivate")->assertOk();
        Sanctum::actingAs($this->trainee);
        $this->getJson('/api/v1/trainee/food-log/summary?date=2026-11-04')->assertJsonPath('data.plan.source', 'trainee')->assertJsonPath('data.targets.kcal', 1800);

        // Re-activated, then the relationship ends: a lapsed coach plan is history, not a target.
        Sanctum::actingAs($coach);
        $this->postJson("/api/v1/coach/trainees/{$this->trainee->id}/nutrition-plans/{$coachPlan}/activate")->assertOk();
        $relationship->forceFill(['status' => 'ended', 'ended_at' => now()])->save();
        Sanctum::actingAs($this->trainee);
        $this->getJson('/api/v1/trainee/food-log/summary?date=2026-11-04')->assertJsonPath('data.plan.source', 'trainee');
    }

    public function test_a_coach_plan_without_a_live_nutrition_entitlement_is_ignored(): void
    {
        $coach = $this->createCoach();
        $this->linkCoach($coach, $this->trainee);
        Sanctum::actingAs($coach);
        $this->postJson("/api/v1/coach/trainees/{$this->trainee->id}/nutrition-plans", $this->planPayload('Coach', 2500, 180))->assertCreated();

        DB::table('relationship_services')->update(['revoked_at' => now()]);

        Sanctum::actingAs($this->trainee);
        $this->getJson('/api/v1/trainee/food-log/summary?date=2026-11-04')->assertOk()->assertJsonPath('data.targets', null);
    }

    public function test_weekday_plans_give_targets_only_for_their_day(): void
    {
        Sanctum::actingAs($this->trainee);
        $this->postJson('/api/v1/trainee/nutrition-plans', $this->planPayload('Wednesdays', 2200, 160, 3))->assertCreated();

        $this->getJson('/api/v1/trainee/food-log/summary?date=2026-11-04')->assertJsonPath('data.targets.kcal', 2200); // Wednesday
        $this->getJson('/api/v1/trainee/food-log/summary?date=2026-11-05')->assertJsonPath('data.targets', null);      // Thursday
    }

    public function test_other_trainees_plans_never_leak_into_the_summary(): void
    {
        $other = $this->createTrainee();
        Sanctum::actingAs($other);
        $this->postJson('/api/v1/trainee/nutrition-plans', $this->planPayload('Other', 3000, 200))->assertCreated();

        Sanctum::actingAs($this->trainee);
        $this->getJson('/api/v1/trainee/food-log/summary?date=2026-11-04')->assertJsonPath('data.targets', null);
    }

    public function test_calculated_survey_dishes_give_medium_confidence_but_recipes_stay_high(): void
    {
        $dish = $this->makeFood(['kind' => 'dish', 'data_quality' => 'calculated', 'source' => 'usda_fdc', 'source_ref' => '2341236']);

        $this->add(['food_id' => $dish->id])->assertCreated()
            ->assertJsonPath('data.data_quality', 'calculated')
            ->assertJsonPath('data.confidence', 'medium');

        $recipe = $this->makeFood(['kind' => 'recipe', 'data_quality' => 'calculated', 'source' => 'recipe', 'source_note' => null]);
        $this->add(['food_id' => $recipe->id])->assertCreated()
            ->assertJsonPath('data.data_quality', 'calculated')
            ->assertJsonPath('data.confidence', 'high');
    }
}
