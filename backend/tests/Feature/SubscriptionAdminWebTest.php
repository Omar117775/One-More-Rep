<?php

namespace Tests\Feature;

use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use Carbon\CarbonImmutable;
use Tests\Concerns\CreatesUsers;

class SubscriptionAdminWebTest extends FeatureTestCase
{
    use CreatesUsers;

    protected bool $autoSubscribe = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-11-04 12:00:00', 'UTC'));
    }

    public function test_plans_page_lists_real_plans_without_placeholder_data(): void
    {
        $admin = $this->createSuperAdmin();
        $this->makePlan('trainee', ['name' => 'Spartan Monthly', 'price_minor' => 65050, 'created_by' => $admin->id]);

        $this->actingAs($admin)->get('/admin/subscription-plans')
            ->assertOk()
            ->assertSee('Spartan Monthly')
            ->assertSee('650.50 EGP')
            ->assertSee('Subscription Plans')
            ->assertDontSee('not available yet');

        $this->actingAs($admin)->get('/admin/subscription-plans/create')->assertOk();
    }

    public function test_plan_pages_are_super_admin_only(): void
    {
        $this->get('/admin/subscription-plans')->assertRedirect('/login');

        foreach ([$this->createCoach(), $this->createTrainee()] as $user) {
            $this->actingAs($user)->get('/admin/subscription-plans')->assertForbidden();
            $this->actingAs($user)->post('/admin/subscription-plans', ['name' => 'x'])->assertForbidden();
        }
    }

    public function test_admin_creates_edits_and_toggles_a_plan_in_major_units(): void
    {
        $admin = $this->createSuperAdmin();

        $this->actingAs($admin)->post('/admin/subscription-plans', [
            'name' => 'Coach Pro', 'account_type' => 'coach', 'duration_unit' => 'years', 'duration_value' => 1, 'price' => '1999.90',
        ])->assertRedirect('/admin/subscription-plans');

        $plan = SubscriptionPlan::firstOrFail();
        $this->assertSame(199990, $plan->price_minor);
        $this->assertTrue($plan->is_active);

        $this->actingAs($admin)->get("/admin/subscription-plans/{$plan->id}/edit")->assertOk()->assertSee('1999.90');
        $this->actingAs($admin)->put("/admin/subscription-plans/{$plan->id}", ['name' => 'Coach Pro', 'price' => '2000'])
            ->assertRedirect('/admin/subscription-plans');
        $this->assertSame(200000, $plan->fresh()->price_minor);

        $this->actingAs($admin)->post("/admin/subscription-plans/{$plan->id}/deactivate")->assertRedirect();
        $this->assertFalse($plan->fresh()->is_active);
        $this->actingAs($admin)->post("/admin/subscription-plans/{$plan->id}/activate")->assertRedirect();
        $this->assertTrue($plan->fresh()->is_active);
    }

    public function test_invalid_prices_and_durations_are_rejected(): void
    {
        $admin = $this->createSuperAdmin();
        $base = ['name' => 'Bad', 'account_type' => 'trainee', 'duration_unit' => 'months', 'duration_value' => 1, 'price' => '10'];

        foreach ([['price' => '-5'], ['price' => '10.999'], ['price' => 'abc'], ['duration_value' => 121], ['duration_value' => 0]] as $override) {
            $this->actingAs($admin)->post('/admin/subscription-plans', array_merge($base, $override))->assertSessionHasErrors();
        }

        $this->assertSame(0, SubscriptionPlan::count());
    }

    public function test_user_page_shows_history_and_grants_and_cancels(): void
    {
        $admin = $this->createSuperAdmin();
        $trainee = $this->createTrainee();
        $plan = $this->makePlan('trainee', ['name' => 'Starter', 'duration_unit' => 'days', 'duration_value' => 30, 'created_by' => $admin->id]);
        $this->makePlan('coach', ['name' => 'Coach Only', 'created_by' => $admin->id]);

        $page = $this->actingAs($admin)->get("/admin/users/{$trainee->id}")->assertOk();
        $page->assertSee('Grant subscription')->assertSee('Starter')->assertDontSee('Coach Only');

        $this->actingAs($admin)->post("/admin/users/{$trainee->id}/subscriptions", ['plan_id' => $plan->id, 'reason' => 'Welcome gift'])
            ->assertRedirect("/admin/users/{$trainee->id}");
        $sub = Subscription::firstOrFail();
        $this->assertSame('active', $sub->status->value);

        $this->actingAs($admin)->get("/admin/users/{$trainee->id}")->assertOk()
            ->assertSee('Welcome gift')->assertSee('2026-12-04 12:00')->assertSee('Cancel reason');

        $this->actingAs($admin)->post("/admin/subscriptions/{$sub->id}/cancel", ['reason' => 'x'])->assertSessionHasErrors('reason');
        $this->actingAs($admin)->post("/admin/subscriptions/{$sub->id}/cancel", ['reason' => 'Requested by user'])
            ->assertRedirect("/admin/users/{$trainee->id}");
        $this->assertSame('canceled', $sub->fresh()->status->value);
    }

    public function test_wrong_account_type_grant_is_rejected_on_the_web_too(): void
    {
        $admin = $this->createSuperAdmin();
        $trainee = $this->createTrainee();
        $coachPlan = $this->makePlan('coach', ['created_by' => $admin->id]);

        $this->actingAs($admin)->post("/admin/users/{$trainee->id}/subscriptions", ['plan_id' => $coachPlan->id, 'reason' => 'mistake'])
            ->assertSessionHasErrors('plan_id');
        $this->assertSame(0, Subscription::count());
    }

    public function test_grant_and_cancel_are_forbidden_for_non_admins(): void
    {
        $trainee = $this->createTrainee();
        $coach = $this->createCoach();
        $plan = $this->makePlan('trainee', ['created_by' => $coach->id]);
        $sub = $this->giveSubscription($trainee);

        $this->actingAs($coach)->post("/admin/users/{$trainee->id}/subscriptions", ['plan_id' => $plan->id, 'reason' => 'nope'])->assertForbidden();
        $this->actingAs($trainee)->post("/admin/subscriptions/{$sub->id}/cancel", ['reason' => 'nope'])->assertForbidden();
        $this->assertSame('active', $sub->fresh()->status->value);
    }
}
