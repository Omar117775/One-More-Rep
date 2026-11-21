<?php

namespace Tests\Feature;

use App\Models\CoachTraineeRelationship;
use App\Models\NutritionItem;
use App\Models\NutritionMeal;
use App\Models\NutritionPlan;
use App\Models\NutritionPlanDay;
use App\Models\ServiceEntitlement;
use App\Models\User;
use App\Services\Nutrition\NutritionPlanService;
use App\Services\Relationships\RelationshipService;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;

/** M7 security-review hardening: caps, rate limit, re-link rule, entitlement timing, smuggled ids, admin filters. */
class NutritionHardeningTest extends FeatureTestCase
{
    use CreatesTrainingData;
    use CreatesUsers;

    private User $a;

    private User $b;

    private User $t;

    private CoachTraineeRelationship $relA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-11-04 12:00:00', 'UTC'));
        $this->a = $this->createCoach();
        $this->b = $this->createCoach();
        $this->t = $this->createTrainee(['email_verified_at' => now()]);
        $this->relA = $this->linkCoach($this->a, $this->t);
        $this->linkCoach($this->b, $this->t);
    }

    /** @return list<array<string, mixed>> */
    private function tree(int $meals = 1, int $items = 1, ?int $dow = null): array
    {
        $item = fn (int $i) => ['food_name' => "Food $i", 'quantity' => 1, 'unit' => 'g', 'kcal' => 10];
        $meal = fn (int $m) => ['name' => "Meal $m", 'items' => array_map($item, range(1, $items))];

        return [['day_of_week' => $dow, 'meals' => array_map($meal, range(1, $meals))]];
    }

    private function coachUrl(?User $trainee = null): string
    {
        return '/api/v1/coach/trainees/'.($trainee ?? $this->t)->id.'/nutrition-plans';
    }

    private function coachPlan(User $coach, ?User $trainee = null): NutritionPlan
    {
        return app(NutritionPlanService::class)->createForCoach($coach, $trainee ?? $this->t, ['title' => 'Plan', 'days' => $this->tree()]);
    }

    private function webPayload(string $title = 'Web plan'): array
    {
        return ['title' => $title, 'days' => $this->tree()];
    }

    // ------------------------------------------------------------ item 5: access timing

    public function test_a_future_start_entitlement_gives_no_coach_access(): void
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee(['email_verified_at' => now()]);
        $rel = $this->linkCoach($coach, $trainee, services: []);
        (new ServiceEntitlement)->forceFill([
            'relationship_id' => $rel->id, 'service' => 'nutrition', 'starts_at' => now()->addDay(), 'ends_at' => null,
            'source' => 'grandfather', 'granted_by' => $coach->id, 'grant_reason' => 'future',
        ])->save();

        Sanctum::actingAs($coach);
        $this->getJson($this->coachUrl($trainee))->assertForbidden();
        $this->postJson($this->coachUrl($trainee), ['title' => 'Plan', 'days' => $this->tree()])->assertForbidden();

        $this->actingAs($coach)->get("/coach/trainees/{$trainee->id}/nutrition/create")->assertNotFound();
        $this->actingAs($coach)->post("/coach/trainees/{$trainee->id}/nutrition", $this->webPayload())->assertNotFound();
        $this->assertSame(0, NutritionPlan::query()->count());

        $this->travel(2)->days();
        Sanctum::actingAs($coach);
        $this->getJson($this->coachUrl($trainee))->assertOk();
    }

    public function test_trainee_cannot_patch_delete_or_activate_a_coach_plan(): void
    {
        $plan = $this->coachPlan($this->a);

        Sanctum::actingAs($this->t);
        $this->patchJson("/api/v1/trainee/nutrition-plans/{$plan->id}", ['title' => 'Mine now'])->assertNotFound();
        $this->deleteJson("/api/v1/trainee/nutrition-plans/{$plan->id}")->assertNotFound();
        $this->postJson("/api/v1/trainee/nutrition-plans/{$plan->id}/activate")->assertNotFound();
        $this->postJson("/api/v1/trainee/nutrition-plans/{$plan->id}/deactivate")->assertNotFound();

        $fresh = NutritionPlan::query()->findOrFail($plan->id);
        $this->assertSame('Plan', $fresh->title);
        $this->assertTrue($fresh->is_active);
    }

    public function test_smuggled_ids_in_a_tree_replacement_are_ignored(): void
    {
        $mine = $this->coachPlan($this->a);
        $other = $this->coachPlan($this->b);
        $otherDay = NutritionPlanDay::query()->where('nutrition_plan_id', $other->id)->firstOrFail();
        $otherMeal = NutritionMeal::query()->where('nutrition_plan_day_id', $otherDay->id)->firstOrFail();
        $otherItem = NutritionItem::query()->where('nutrition_meal_id', $otherMeal->id)->firstOrFail();

        $days = $this->tree(1, 1, 3);
        $days[0] += ['id' => $otherDay->id, 'nutrition_plan_id' => $other->id];
        $days[0]['meals'][0] += ['id' => $otherMeal->id, 'nutrition_plan_day_id' => $otherDay->id, 'deleted_at' => '2020-01-01'];
        $days[0]['meals'][0]['items'][0] += ['id' => $otherItem->id, 'nutrition_meal_id' => $otherMeal->id, 'deleted_by' => $this->a->id];

        Sanctum::actingAs($this->a);
        $this->patchJson($this->coachUrl()."/{$mine->id}", ['days' => $days])->assertOk();

        // The other coach's plan is untouched, and the new rows hang off MY plan.
        $this->assertSame(1, NutritionPlanDay::query()->where('nutrition_plan_id', $other->id)->count());
        $this->assertSame(1, NutritionMeal::query()->where('nutrition_plan_day_id', $otherDay->id)->count());
        $this->assertNull(NutritionItem::query()->findOrFail($otherItem->id)->deleted_at);
        $this->assertSame(0, NutritionPlanDay::onlyTrashed()->where('nutrition_plan_id', $other->id)->count());
        $this->assertSame(1, NutritionPlanDay::query()->where('nutrition_plan_id', $mine->id)->count());
        $this->assertNotSame($otherDay->id, NutritionPlanDay::query()->where('nutrition_plan_id', $mine->id)->value('id'));
        $this->assertSame(1, NutritionItem::query()->count() - 1, 'one item per plan');
    }

    public function test_a_workout_only_coach_is_denied_on_every_web_nutrition_route(): void
    {
        $plan = $this->coachPlan($this->a);
        $workoutOnly = $this->createCoach();
        $this->linkCoach($workoutOnly, $this->t, services: ['workout']);

        $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with((string) $r->getName(), 'coach.nutrition.'));
        $this->assertCount(7, $routes);

        foreach ($routes as $route) {
            $uri = '/'.strtr($route->uri(), ['{trainee}' => $this->t->id, '{plan}' => $plan->id]);
            $method = collect($route->methods())->first(fn ($m) => ! in_array($m, ['HEAD'], true));
            $payload = in_array($method, ['POST', 'PUT'], true) ? $this->webPayload('Hijack') : [];
            $response = $this->actingAs($workoutOnly)->call($method, $uri, $payload);

            $this->assertSame(404, $response->getStatusCode(), "{$method} {$uri}");
        }

        $this->assertSame('Plan', $plan->fresh()->title);
        $this->assertSame(1, NutritionPlan::query()->count());
    }

    // ------------------------------------------------------------ item 2: re-link rule

    public function test_plans_from_an_ended_relationship_are_history_only_after_a_relink(): void
    {
        $old = $this->coachPlan($this->a);
        $this->relA->forceFill(['status' => 'ended', 'ended_at' => now()])->save();
        $this->linkCoach($this->a, $this->t); // re-link: new relationship, fresh entitlements
        $new = $this->coachPlan($this->a);
        $this->assertNotSame($old->relationship_id, $new->relationship_id);

        Sanctum::actingAs($this->a);
        $this->assertSame([$new->id], collect($this->getJson($this->coachUrl())->assertOk()->json('data'))->pluck('id')->all());
        $this->getJson($this->coachUrl()."/{$old->id}")->assertNotFound();
        $this->patchJson($this->coachUrl()."/{$old->id}", ['title' => 'Revived'])->assertNotFound();
        $this->deleteJson($this->coachUrl()."/{$old->id}")->assertNotFound();
        $this->postJson($this->coachUrl()."/{$old->id}/activate")->assertNotFound();
        $this->getJson($this->coachUrl()."/{$new->id}")->assertOk();

        // Service-level (middleware bypassed) also refuses.
        try {
            app(NutritionPlanService::class)->updateForCoach($this->a, $old->id, ['title' => 'Revived']);
            $this->fail('Expected not found.');
        } catch (ModelNotFoundException) {
            $this->assertSame('Plan', NutritionPlan::query()->findOrFail($old->id)->title);
        }

        // Web panel and workspace show only the current relationship's plan.
        $this->actingAs($this->a)->get("/coach/trainees/{$this->t->id}")->assertOk()->assertSee('Plan');
        $this->actingAs($this->a)->get("/coach/trainees/{$this->t->id}/nutrition/{$old->id}/edit")->assertNotFound();
        $this->actingAs($this->a)->put("/coach/trainees/{$this->t->id}/nutrition/{$old->id}", $this->webPayload('Revived'))->assertNotFound();

        Sanctum::actingAs($this->t);
        $workspace = $this->getJson("/api/v1/trainee/coaches/{$this->a->id}/workspace")->assertOk();
        $this->assertSame([$new->id], collect($workspace->json('data.nutrition.plans'))->pluck('id')->all());

        // The trainee keeps both as read-only history.
        $ids = collect($this->getJson('/api/v1/trainee/nutrition-plans?coach_id='.$this->a->id)->json('data'))->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$old->id, $new->id], $ids);
        $this->patchJson("/api/v1/trainee/nutrition-plans/{$old->id}", ['title' => 'Mine'])->assertNotFound();
    }

    // ------------------------------------------------------------ item 1: caps and rate limit

    public function test_per_meal_per_day_and_aggregate_size_caps(): void
    {
        Sanctum::actingAs($this->a);
        $post = fn (array $days) => $this->postJson($this->coachUrl(), ['title' => 'Plan', 'days' => $days]);

        $post($this->tree(11, 1))->assertUnprocessable()->assertJsonValidationErrors('days.0.meals');
        $post($this->tree(1, 31))->assertUnprocessable()->assertJsonValidationErrors('days.0.meals.0.items');

        // 2 days x 6 meals x 30 items = 360 > 300.
        $post([...$this->tree(6, 30, 1), ...$this->tree(6, 30, 2)])->assertUnprocessable()->assertJsonValidationErrors('days');
        $this->assertSame(0, NutritionPlan::query()->count());

        // Exactly 300 is accepted (10 meals x 30 items), through both create and a tree replacement.
        $id = $post($this->tree(10, 30))->assertCreated()->json('data.id');
        $this->assertSame(300, NutritionItem::query()->count());
        $this->patchJson($this->coachUrl()."/$id", ['days' => [...$this->tree(6, 30, 1), ...$this->tree(6, 30, 2)]])->assertUnprocessable();
        $this->patchJson($this->coachUrl()."/$id", ['days' => $this->tree(10, 30)])->assertOk();
        $this->assertSame(300, NutritionItem::query()->count());
    }

    public function test_numeric_values_accept_at_most_two_decimals(): void
    {
        Sanctum::actingAs($this->a);

        foreach (['quantity', 'kcal', 'protein_g', 'carbs_g', 'fat_g'] as $field) {
            $days = $this->tree();
            $days[0]['meals'][0]['items'][0][$field] = 1.234;
            $this->postJson($this->coachUrl(), ['title' => 'Plan', 'days' => $days])->assertUnprocessable()
                ->assertJsonValidationErrors("days.0.meals.0.items.0.$field");
        }

        $days = $this->tree();
        $days[0]['meals'][0]['items'][0]['kcal'] = 12.5;
        $this->postJson($this->coachUrl(), ['title' => 'Plan', 'days' => $days])->assertCreated();
    }

    public function test_live_plan_caps_per_trainee_and_per_coach_trainee_pair(): void
    {
        $service = app(NutritionPlanService::class);

        foreach (range(1, 20) as $i) {
            $this->coachPlan($this->a);
            $service->createOwn($this->t, ['title' => "Own $i", 'days' => $this->tree()]);
        }

        Sanctum::actingAs($this->a);
        $this->postJson($this->coachUrl(), ['title' => 'Plan 21', 'days' => $this->tree()])->assertUnprocessable()->assertJsonValidationErrors('plan');

        // Another coach's pair, and the trainee's own plans, are counted separately.
        $this->coachPlan($this->b);
        Sanctum::actingAs($this->t);
        $this->postJson('/api/v1/trainee/nutrition-plans', ['title' => 'Own 21', 'days' => $this->tree()])->assertUnprocessable()->assertJsonValidationErrors('plan');
        $this->assertSame(20, NutritionPlan::query()->ownedByTrainee($this->t->id)->count());

        // Soft-deleting frees a slot.
        $id = NutritionPlan::query()->ownedByTrainee($this->t->id)->value('id');
        $this->deleteJson("/api/v1/trainee/nutrition-plans/$id")->assertNoContent();
        $this->postJson('/api/v1/trainee/nutrition-plans', ['title' => 'Own 21', 'days' => $this->tree()])->assertCreated();
    }

    public function test_nutrition_writes_are_rate_limited_per_user_including_trainee_delete(): void
    {
        Sanctum::actingAs($this->t);
        foreach (range(1, 30) as $i) {
            $this->deleteJson('/api/v1/trainee/nutrition-plans/999999')->assertNotFound();
        }
        $this->deleteJson('/api/v1/trainee/nutrition-plans/999999')->assertStatus(429);
        $this->getJson('/api/v1/trainee/nutrition-plans')->assertOk(); // reads are not throttled by this limiter

        Sanctum::actingAs($this->a);
        foreach (range(1, 30) as $i) {
            $this->postJson($this->coachUrl().'/999999/activate')->assertNotFound();
        }
        $this->postJson($this->coachUrl().'/999999/activate')->assertStatus(429);
        $this->getJson($this->coachUrl())->assertOk();

        // Web writes share the limiter.
        $this->actingAs($this->a)->post("/coach/trainees/{$this->t->id}/nutrition", $this->webPayload())->assertStatus(429);
    }

    // ------------------------------------------------------------ item 4: trainee delete when expired

    public function test_an_expired_trainee_can_still_delete_their_own_plan_and_it_is_audited(): void
    {
        Sanctum::actingAs($this->t);
        $id = (int) $this->postJson('/api/v1/trainee/nutrition-plans', ['title' => 'Own', 'days' => $this->tree()])->assertCreated()->json('data.id');
        $this->expireSubscriptions($this->t);

        $this->postJson('/api/v1/trainee/nutrition-plans', ['title' => 'New', 'days' => $this->tree()])->assertForbidden();
        $this->deleteJson("/api/v1/trainee/nutrition-plans/$id")->assertNoContent();
        $this->assertDatabaseHas('audit_logs', ['action' => 'nutrition_plan.deleted', 'actor_user_id' => $this->t->id, 'entity_id' => $id]);
    }

    // ------------------------------------------------------------ revoke vs update

    public function test_a_revoke_committed_before_a_coach_update_blocks_it_inside_the_service(): void
    {
        $plan = $this->coachPlan($this->a);
        $admin = $this->createSuperAdmin();
        $entitlement = ServiceEntitlement::query()->where('relationship_id', $this->relA->id)->where('service', 'nutrition')->firstOrFail();

        app(RelationshipService::class)->revokeService($admin, $entitlement, 'Test revoke');

        // The HTTP middleware is bypassed here: the service must re-check the entitlement under its lock.
        foreach ([
            fn () => app(NutritionPlanService::class)->updateForCoach($this->a, $plan->id, ['title' => 'Late']),
            fn () => app(NutritionPlanService::class)->setActiveForCoach($this->a, $plan->id, false),
            fn () => app(NutritionPlanService::class)->deleteForCoach($this->a, $plan->id),
            fn () => $this->coachPlan($this->a),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('Expected the revoked coach to be refused.');
            } catch (AuthorizationException) {
                $this->assertTrue(true);
            }
        }

        $fresh = NutritionPlan::query()->findOrFail($plan->id);
        $this->assertSame('Plan', $fresh->title);
        $this->assertTrue($fresh->is_active);
        $this->assertSame(1, NutritionPlan::query()->count());
    }

    // ------------------------------------------------------------ admin filters

    public function test_admin_filters_deleted_and_rejects_non_integer_filters(): void
    {
        $live = $this->coachPlan($this->a);
        $gone = $this->coachPlan($this->a);
        app(NutritionPlanService::class)->deleteForCoach($this->a, $gone->id);
        $admin = $this->createSuperAdmin();

        $deleted = $this->actingAs($admin)->get('/admin/nutrition-plans?deleted=1')->assertOk();
        $deleted->assertSee("#{$gone->id}")->assertDontSee("#{$live->id}<");
        $this->assertSame([$gone->id], $deleted->viewData('plans')->pluck('id')->all());

        $liveOnly = $this->actingAs($admin)->get('/admin/nutrition-plans?deleted=0')->assertOk();
        $this->assertSame([$live->id], $liveOnly->viewData('plans')->pluck('id')->all());

        foreach (['trainee_id=abc', 'coach_id=1.5', 'coach_id=-1', 'deleted=maybe', 'source=robot', 'trainee_id[]=1'] as $query) {
            $this->actingAs($admin)->from('/admin/nutrition-plans')->get('/admin/nutrition-plans?'.$query)->assertRedirect('/admin/nutrition-plans');
        }

        $this->actingAs($admin)->get("/admin/nutrition-plans/{$gone->id}")->assertOk();
        $this->actingAs($admin)->get('/admin/nutrition-plans/abc')->assertNotFound();
        $this->actingAs($admin)->get('/admin/nutrition-plans/999999')->assertNotFound();
    }
}
