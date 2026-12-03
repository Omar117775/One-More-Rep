<?php

namespace Tests\Feature;

use App\Models\Subscription;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;

/** E2E 2026-12-03: a deleted (de-identified) account was still offered, and accepted, a subscription grant. */
class AdminDeletedAccountGrantTest extends FeatureTestCase
{
    use CreatesTrainingData;
    use CreatesUsers;

    protected bool $autoSubscribe = false;

    public function test_a_deleted_account_cannot_be_granted_a_subscription_on_the_web_or_the_api(): void
    {
        $admin = $this->createSuperAdmin();
        $coach = $this->createCoach();
        $plan = $this->makePlan('coach', ['created_by' => $admin->id]);

        $this->actingAs($admin)->post("/admin/users/{$coach->id}/delete", ['reason' => 'QA cleanup', 'confirm' => '1'])->assertRedirect('/admin/users');

        $this->actingAs($admin)->from("/admin/users/{$coach->id}")
            ->post("/admin/users/{$coach->id}/subscriptions", ['plan_id' => $plan->id, 'reason' => 'QA grant'])
            ->assertRedirect("/admin/users/{$coach->id}")->assertSessionHasErrors('user');

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/users/{$coach->id}/subscriptions", ['plan_id' => $plan->id, 'reason' => 'QA grant'])
            ->assertUnprocessable()->assertJsonValidationErrors('user');

        $this->assertSame(0, Subscription::query()->where('user_id', $coach->id)->count());

        $this->actingAs($admin)->withUnencryptedCookie('omr_locale', 'ar')->get("/admin/users/{$coach->id}")->assertOk()
            ->assertSee('لا يمكن منح اشتراك لحساب محذوف.')
            ->assertDontSee("/admin/users/{$coach->id}/subscriptions\"", false);
    }

    public function test_a_live_account_can_still_be_granted(): void
    {
        $admin = $this->createSuperAdmin();
        $coach = $this->createCoach();
        $plan = $this->makePlan('coach', ['created_by' => $admin->id]);

        $this->actingAs($admin)->post("/admin/users/{$coach->id}/subscriptions", ['plan_id' => $plan->id, 'reason' => 'QA grant'])->assertSessionHas('success');
        $this->assertSame(1, Subscription::query()->where('user_id', $coach->id)->count());
    }
}
