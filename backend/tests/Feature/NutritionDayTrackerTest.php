<?php

namespace Tests\Feature;

use App\Models\Food;
use App\Models\FoodLogEntry;
use App\Models\NutritionMealLog;
use App\Models\Subscription;
use App\Models\User;
use App\Models\WaterEntry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesFoods;
use Tests\Concerns\CreatesSubscriptions;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;

/** Nutrition day tracker: meal checklist (eaten/skipped, undo) and water. */
class NutritionDayTrackerTest extends FeatureTestCase
{
    use CreatesFoods;
    use CreatesSubscriptions;
    use CreatesTrainingData;
    use CreatesUsers;

    private User $trainee;

    private Food $rice;

    /** @var array<string, int> */
    private array $plan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-11-04 12:00:00', 'Africa/Cairo')); // a Wednesday
        $this->trainee = $this->createTrainee();
        $this->rice = $this->makeFood(['name_en' => 'Rice', 'kcal' => 130, 'protein_g' => 2.7, 'carbs_g' => 28, 'fat_g' => 0.3]);
        $this->plan = $this->makeNutritionPlan($this->trainee);
        Sanctum::actingAs($this->trainee);
    }

    /** @return array<string, int> plan, day, breakfast and lunch meal ids */
    private function makeNutritionPlan(User $trainee, bool $active = true, ?int $dow = null, array $extra = []): array
    {
        $now = now();
        $plan = DB::table('nutrition_plans')->insertGetId(array_merge(['trainee_id' => $trainee->id, 'source' => 'trainee', 'title' => 'Cut', 'is_active' => $active, 'created_at' => $now, 'updated_at' => $now], $extra));
        $day = DB::table('nutrition_plan_days')->insertGetId(['nutrition_plan_id' => $plan, 'day_of_week' => $dow, 'created_at' => $now, 'updated_at' => $now]);
        $breakfast = DB::table('nutrition_meals')->insertGetId(['nutrition_plan_day_id' => $day, 'name' => 'Breakfast', 'meal_time' => '08:00', 'sort_order' => 0, 'created_at' => $now, 'updated_at' => $now]);
        $lunch = DB::table('nutrition_meals')->insertGetId(['nutrition_plan_day_id' => $day, 'name' => 'Lunch', 'meal_time' => '14:00', 'sort_order' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $item = fn (int $meal, string $name, ?int $foodId, ?float $grams, int $kcal) => DB::table('nutrition_items')->insert([
            'nutrition_meal_id' => $meal, 'food_name' => $name, 'quantity' => 1, 'unit' => 'serving', 'food_id' => $foodId, 'grams' => $grams,
            'kcal' => $kcal, 'protein_g' => 10, 'carbs_g' => 20, 'fat_g' => 5, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $item($breakfast, 'Rice', $this->rice->id, 100, 130);
        $item($breakfast, 'Free text', null, null, 50);
        $item($lunch, 'Rice', $this->rice->id, 200, 260);

        return compact('plan', 'day', 'breakfast', 'lunch');
    }

    private function setMeal(int $meal, array $body = [], ?string $date = '2026-11-04')
    {
        return $this->putJson("/api/v1/trainee/nutrition/meals/{$meal}/status", array_filter(array_merge(['date' => $date, 'status' => 'eaten'], $body), fn ($v) => $v !== null));
    }

    public function test_day_lists_meals_planned_macros_and_next(): void
    {
        $this->getJson('/api/v1/trainee/nutrition/day?date=2026-11-04')->assertOk()
            ->assertJsonPath('data.plan.title', 'Cut')
            ->assertJsonCount(2, 'data.meals')
            ->assertJsonPath('data.meals.0.name', 'Breakfast')
            ->assertJsonPath('data.meals.0.meal_time', '08:00')
            ->assertJsonPath('data.meals.0.planned.kcal', 180)
            ->assertJsonPath('data.meals.0.status', null)
            ->assertJsonPath('data.meals.0.is_next', false)
            ->assertJsonPath('data.meals.1.is_next', true)
            ->assertJsonPath('data.water.goal_ml', 2500)
            ->assertJsonPath('data.water.reached', false);
    }

    public function test_day_without_plan_is_empty(): void
    {
        Sanctum::actingAs($this->createTrainee());
        $this->getJson('/api/v1/trainee/nutrition/day')->assertOk()
            ->assertJsonPath('data.plan', null)->assertJsonPath('data.date', '2026-11-04')->assertJsonCount(0, 'data.meals');
    }

    public function test_eaten_logs_food_items_and_updates_the_summary(): void
    {
        $this->setMeal($this->plan['breakfast'])->assertCreated()
            ->assertJsonPath('data.status', 'eaten')->assertJsonPath('data.meal_name', 'Breakfast')->assertJsonPath('data.logged_entry_count', 1);

        $entry = FoodLogEntry::query()->firstOrFail();
        $this->assertSame('breakfast', $entry->meal->value);
        $this->assertSame(130, $entry->kcal);
        $this->assertNotNull($entry->nutrition_meal_log_id);
        $this->getJson('/api/v1/trainee/food-log/summary?date=2026-11-04')->assertOk()->assertJsonPath('data.entry_count', 1);
        $this->getJson('/api/v1/trainee/nutrition/day?date=2026-11-04')->assertJsonPath('data.meals.0.status', 'eaten');
    }

    public function test_undo_removes_exactly_the_linked_entries(): void
    {
        $manual = $this->postJson('/api/v1/trainee/food-log', ['food_id' => $this->rice->id, 'grams' => 50, 'meal' => 'snack'])->assertCreated();
        $this->setMeal($this->plan['breakfast'])->assertCreated();
        $this->setMeal($this->plan['lunch'])->assertCreated();
        $this->assertSame(3, FoodLogEntry::query()->count());

        $this->deleteJson("/api/v1/trainee/nutrition/meals/{$this->plan['breakfast']}/status?date=2026-11-04")->assertNoContent();

        $this->assertSame(2, FoodLogEntry::query()->count());
        $this->assertNotNull(FoodLogEntry::query()->find($manual->json('data.id')));
        $this->getJson('/api/v1/trainee/food-log/summary?date=2026-11-04')->assertJsonPath('data.entry_count', 2);
        $this->deleteJson("/api/v1/trainee/nutrition/meals/{$this->plan['breakfast']}/status?date=2026-11-04")->assertNotFound();
    }

    public function test_eaten_to_skipped_switch_removes_entries_and_is_idempotent(): void
    {
        $this->setMeal($this->plan['breakfast'])->assertCreated();
        $this->setMeal($this->plan['breakfast'])->assertOk(); // same status again

        $this->setMeal($this->plan['breakfast'], ['status' => 'skipped'])->assertCreated()->assertJsonPath('data.status', 'skipped');
        $this->assertSame(0, FoodLogEntry::query()->count());
        $this->assertSame(1, NutritionMealLog::query()->count());
        $this->assertSame(2, NutritionMealLog::withTrashed()->count());
    }

    public function test_client_entry_id_replay_returns_the_same_row(): void
    {
        $id = (string) Str::uuid();
        $first = $this->setMeal($this->plan['breakfast'], ['client_entry_id' => $id])->assertCreated()->json('data.id');
        $this->setMeal($this->plan['breakfast'], ['client_entry_id' => $id])->assertOk()->assertJsonPath('data.id', $first);
        $this->assertSame(1, FoodLogEntry::query()->count());
    }

    public function test_date_window_is_today_plus_minus_one_day(): void
    {
        $this->setMeal($this->plan['breakfast'], [], '2026-11-03')->assertCreated();
        $this->setMeal($this->plan['breakfast'], [], '2026-11-05')->assertCreated();
        $this->setMeal($this->plan['breakfast'], [], '2026-11-02')->assertUnprocessable()->assertJsonValidationErrors('date');
        $this->setMeal($this->plan['breakfast'], [], '2026-11-06')->assertUnprocessable();
        $this->deleteJson("/api/v1/trainee/nutrition/meals/{$this->plan['breakfast']}/status?date=2026-11-02")->assertUnprocessable();
    }

    public function test_another_trainees_or_inactive_plan_meal_is_404(): void
    {
        $other = $this->createTrainee();
        $foreign = $this->makeNutritionPlan($other);
        $inactive = $this->makeNutritionPlan($this->trainee, false);

        $this->setMeal($foreign['breakfast'])->assertNotFound();
        $this->setMeal($inactive['breakfast'])->assertNotFound();
        $this->setMeal(999999)->assertNotFound();
        $this->assertSame(0, NutritionMealLog::query()->count());
    }

    public function test_invalid_status_is_rejected(): void
    {
        $this->setMeal($this->plan['breakfast'], ['status' => 'maybe'])->assertUnprocessable()->assertJsonValidationErrors('status');
    }

    public function test_water_add_totals_goal_and_limits(): void
    {
        $this->postJson('/api/v1/trainee/water', ['amount_ml' => 250])->assertCreated()->assertJsonPath('data.amount_ml', 250);
        $this->postJson('/api/v1/trainee/water', ['amount_ml' => 49])->assertUnprocessable();
        $this->postJson('/api/v1/trainee/water', ['amount_ml' => 2001])->assertUnprocessable();
        $this->postJson('/api/v1/trainee/water', ['amount_ml' => 250.5])->assertUnprocessable();

        $this->patchJson('/api/v1/trainee/water/goal', ['goal_ml' => 499])->assertUnprocessable();
        $this->patchJson('/api/v1/trainee/water/goal', ['goal_ml' => 500])->assertOk()->assertJsonPath('data.goal_ml', 500);
        $this->postJson('/api/v1/trainee/water', ['amount_ml' => 300])->assertCreated();

        $this->getJson('/api/v1/trainee/water')->assertOk()
            ->assertJsonPath('data.total_ml', 550)->assertJsonPath('data.goal_ml', 500)
            ->assertJsonPath('data.remaining_ml', 0)->assertJsonPath('data.reached', true)->assertJsonCount(2, 'data.entries');
    }

    public function test_water_day_total_cap_and_idempotency(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/v1/trainee/water', ['amount_ml' => 2000])->assertCreated();
        }
        $this->postJson('/api/v1/trainee/water', ['amount_ml' => 50])->assertUnprocessable()->assertJsonValidationErrors('amount_ml');

        $id = (string) Str::uuid();
        $this->postJson('/api/v1/trainee/water', ['amount_ml' => 100, 'date' => '2026-11-03', 'client_entry_id' => $id])->assertCreated();
        $this->postJson('/api/v1/trainee/water', ['amount_ml' => 100, 'date' => '2026-11-03', 'client_entry_id' => $id])->assertOk();
        $this->assertSame(1, WaterEntry::query()->whereDate('logged_on', '2026-11-03')->count());
    }

    public function test_water_delete_is_own_only(): void
    {
        $id = $this->postJson('/api/v1/trainee/water', ['amount_ml' => 250])->json('data.id');
        Sanctum::actingAs($this->createTrainee());
        $this->deleteJson("/api/v1/trainee/water/{$id}")->assertNotFound();

        Sanctum::actingAs($this->trainee);
        $this->deleteJson("/api/v1/trainee/water/{$id}")->assertNoContent();
        $this->assertSame(0, WaterEntry::query()->count());
        $this->assertSame(1, WaterEntry::withTrashed()->count());
    }

    public function test_coach_and_admin_are_forbidden_and_guests_unauthorized(): void
    {
        $paths = [['getJson', '/api/v1/trainee/nutrition/day'], ['getJson', '/api/v1/trainee/water'], ['postJson', '/api/v1/trainee/water'], ['patchJson', '/api/v1/trainee/water/goal']];
        foreach ([$this->createCoach(), $this->createSuperAdmin()] as $user) {
            Sanctum::actingAs($user);
            foreach ($paths as [$method, $path]) {
                $this->{$method}($path, ['amount_ml' => 250, 'goal_ml' => 2000])->assertForbidden();
            }
            $this->setMeal($this->plan['breakfast'])->assertForbidden();
        }

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/trainee/nutrition/day')->assertUnauthorized();
        $this->getJson('/api/v1/trainee/water')->assertUnauthorized();
    }

    public function test_write_rate_limiters_are_registered(): void
    {
        foreach ([['PUT', '/api/v1/trainee/nutrition/meals/1/status', 'nutrition-day-writes'], ['POST', '/api/v1/trainee/water', 'water-writes']] as [$method, $uri, $limiter]) {
            $route = app('router')->getRoutes()->match(app('request')->create($uri, $method));
            $this->assertContains("throttle:{$limiter}", $route->gatherMiddleware());
            $this->assertNotNull(RateLimiter::limiter($limiter));
        }
    }

    public function test_reused_client_entry_id_for_a_different_meal_or_status_is_422_and_water_amount_mismatch_too(): void
    {
        $id = (string) Str::uuid();
        $this->setMeal($this->plan['breakfast'], ['client_entry_id' => $id])->assertCreated();

        $this->setMeal($this->plan['lunch'], ['client_entry_id' => $id])->assertUnprocessable()->assertJsonValidationErrors('client_entry_id');
        $this->setMeal($this->plan['breakfast'], ['client_entry_id' => $id, 'status' => 'skipped'])->assertUnprocessable()->assertJsonValidationErrors('client_entry_id');
        $this->assertSame(1, NutritionMealLog::query()->count());
        $this->assertSame('eaten', NutritionMealLog::query()->firstOrFail()->status);

        $water = (string) Str::uuid();
        $this->postJson('/api/v1/trainee/water', ['amount_ml' => 250, 'client_entry_id' => $water])->assertCreated();
        $this->postJson('/api/v1/trainee/water', ['amount_ml' => 300, 'client_entry_id' => $water])->assertUnprocessable()->assertJsonValidationErrors('client_entry_id');
        $this->assertSame(1, WaterEntry::query()->count());
        $this->assertSame(250, WaterEntry::query()->firstOrFail()->amount_ml);
    }

    public function test_another_trainee_reusing_a_client_entry_id_gets_their_own_rows(): void
    {
        $id = (string) Str::uuid();
        $water = (string) Str::uuid();
        $mine = $this->setMeal($this->plan['breakfast'], ['client_entry_id' => $id])->assertCreated()->json('data.id');
        $myWater = $this->postJson('/api/v1/trainee/water', ['amount_ml' => 250, 'client_entry_id' => $water])->assertCreated()->json('data.id');

        $other = $this->createTrainee();
        $theirPlan = $this->makeNutritionPlan($other);
        Sanctum::actingAs($other);
        $theirs = $this->setMeal($theirPlan['breakfast'], ['client_entry_id' => $id])->assertCreated()->json('data.id');
        $theirWater = $this->postJson('/api/v1/trainee/water', ['amount_ml' => 250, 'client_entry_id' => $water])->assertCreated()->json('data.id');

        $this->assertNotSame($mine, $theirs);
        $this->assertNotSame($myWater, $theirWater);
        $this->assertSame($other->id, NutritionMealLog::query()->findOrFail($theirs)->user_id);
        $this->assertSame($other->id, WaterEntry::query()->findOrFail($theirWater)->user_id);
    }

    public function test_undoing_another_trainees_meal_is_404_and_leaves_their_data_untouched(): void
    {
        $other = $this->createTrainee();
        $theirPlan = $this->makeNutritionPlan($other);
        Sanctum::actingAs($other);
        $this->setMeal($theirPlan['breakfast'])->assertCreated();

        Sanctum::actingAs($this->trainee);
        $this->deleteJson("/api/v1/trainee/nutrition/meals/{$theirPlan['breakfast']}/status?date=2026-11-04")->assertNotFound();

        $this->assertSame(1, NutritionMealLog::query()->where('user_id', $other->id)->count());
        $this->assertSame(1, FoodLogEntry::query()->where('user_id', $other->id)->count());
    }

    public function test_undo_never_deletes_another_trainees_entry_carrying_a_forged_meal_log_id(): void
    {
        $this->setMeal($this->plan['breakfast'])->assertCreated();
        $myLog = NutritionMealLog::query()->firstOrFail();

        $other = $this->createTrainee();
        Sanctum::actingAs($other);
        $this->postJson('/api/v1/trainee/food-log', ['food_id' => $this->rice->id, 'grams' => 50, 'meal' => 'snack', 'date' => '2026-11-04'])->assertCreated();
        $foreign = FoodLogEntry::query()->where('user_id', $other->id)->firstOrFail();
        DB::table('food_log_entries')->where('id', $foreign->id)->update(['nutrition_meal_log_id' => $myLog->id]);

        Sanctum::actingAs($this->trainee);
        $this->deleteJson("/api/v1/trainee/nutrition/meals/{$this->plan['breakfast']}/status?date=2026-11-04")->assertNoContent();

        $this->assertNotNull(FoodLogEntry::query()->find($foreign->id));
        $this->assertSame(0, FoodLogEntry::query()->where('user_id', $this->trainee->id)->count());
    }

    public function test_coach_and_admin_cannot_delete_meal_status_or_water(): void
    {
        $this->setMeal($this->plan['breakfast'])->assertCreated();
        $waterId = $this->postJson('/api/v1/trainee/water', ['amount_ml' => 250])->assertCreated()->json('data.id');

        foreach ([$this->createCoach(), $this->createSuperAdmin()] as $user) {
            Sanctum::actingAs($user);
            $this->deleteJson("/api/v1/trainee/nutrition/meals/{$this->plan['breakfast']}/status?date=2026-11-04")->assertForbidden();
            $this->deleteJson("/api/v1/trainee/water/{$waterId}")->assertForbidden();
        }

        $this->assertSame(1, NutritionMealLog::query()->count());
        $this->assertSame(1, WaterEntry::query()->count());
    }

    public function test_coach_plan_meal_is_404_once_the_relationship_ended_or_the_entitlement_lapsed(): void
    {
        $coach = $this->createCoach();
        $relationship = $this->linkCoach($coach, $this->trainee);
        $coachPlan = $this->makeNutritionPlan($this->trainee, true, null, ['source' => 'coach', 'coach_id' => $coach->id, 'relationship_id' => $relationship->id]);

        $this->setMeal($coachPlan['breakfast'])->assertCreated();

        DB::table('relationship_services')->update(['revoked_at' => now()]);
        $this->setMeal($coachPlan['lunch'])->assertNotFound();

        DB::table('relationship_services')->update(['revoked_at' => null]);
        $this->setMeal($coachPlan['lunch'])->assertCreated();

        $relationship->forceFill(['status' => 'ended', 'ended_at' => now()])->save();
        $this->setMeal($coachPlan['breakfast'], ['status' => 'skipped'])->assertNotFound();
        // Undo only touches the trainee own log, so it stays possible after the plan is gone.
        $this->deleteJson("/api/v1/trainee/nutrition/meals/{$coachPlan['breakfast']}/status?date=2026-11-04")->assertNoContent();
    }

    public function test_writes_are_refused_without_an_active_subscription_or_the_nutrition_feature(): void
    {
        Subscription::query()->where('user_id', $this->trainee->id)->update(['features_nutrition' => false]);
        $this->setMeal($this->plan['breakfast'])->assertForbidden()->assertJsonPath('code', 'subscription_feature_required');
        $this->postJson('/api/v1/trainee/water', ['amount_ml' => 250])->assertForbidden()->assertJsonPath('code', 'subscription_feature_required');
        $this->patchJson('/api/v1/trainee/water/goal', ['goal_ml' => 2000])->assertForbidden();

        Subscription::query()->where('user_id', $this->trainee->id)->update(['features_nutrition' => true]);
        $this->expireSubscriptions($this->trainee);
        $this->setMeal($this->plan['breakfast'])->assertForbidden();
        $this->postJson('/api/v1/trainee/water', ['amount_ml' => 250])->assertForbidden();
        $this->patchJson('/api/v1/trainee/water/goal', ['goal_ml' => 2000])->assertForbidden();

        $this->assertSame(0, NutritionMealLog::query()->count());
        $this->assertSame(0, WaterEntry::query()->count());
        $this->getJson('/api/v1/trainee/nutrition/day?date=2026-11-04')->assertOk();
    }

    public function test_water_writes_are_throttled_after_the_per_minute_limit(): void
    {
        RateLimiter::clear('water-writes:'.$this->trainee->id.':min');
        for ($i = 0; $i < 60; $i++) {
            $this->postJson('/api/v1/trainee/water', ['amount_ml' => 50])->assertCreated();
        }
        $this->postJson('/api/v1/trainee/water', ['amount_ml' => 50])->assertStatus(429);
    }
}
