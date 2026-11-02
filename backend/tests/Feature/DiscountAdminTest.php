<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Discount;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesPayments;
use Tests\Concerns\CreatesUsers;

/**
 * PRODUCT_DECISIONS_R1 #12, I-3: admin-issued, trainee-specific, single-use discounts.
 */
class DiscountAdminTest extends FeatureTestCase
{
    use CreatesPayments;
    use CreatesUsers;

    protected bool $autoSubscribe = false;

    public function test_admin_creates_a_fixed_discount_for_a_specific_trainee(): void
    {
        $admin = $this->createSuperAdmin();
        $trainee = $this->createTrainee();
        $plan = $this->makePlan('trainee');

        Sanctum::actingAs($admin);
        $this->postJson('/api/v1/admin/discounts', [
            'trainee_id' => $trainee->id,
            'type' => 'fixed',
            'amount' => '100.50',
            'plan_id' => $plan->id,
            'valid_until' => now()->addMonth()->toDateTimeString(),
        ])->assertCreated()
            ->assertJsonPath('data.amount_minor', 10050)
            ->assertJsonPath('data.currency', 'EGP')
            ->assertJsonPath('data.trainee_id', $trainee->id)
            ->assertJsonPath('data.plan_id', $plan->id);

        $log = AuditLog::query()->where('action', 'discount.created')->firstOrFail();
        $this->assertSame($admin->id, $log->actor_user_id);
    }

    public function test_percent_discount_validation(): void
    {
        $admin = $this->createSuperAdmin();
        $trainee = $this->createTrainee();
        Sanctum::actingAs($admin);

        $base = ['trainee_id' => $trainee->id, 'type' => 'percent'];
        $this->postJson('/api/v1/admin/discounts', $base + ['percent_bp' => 1500])->assertCreated()->assertJsonPath('data.percent_bp', 1500);
        $this->postJson('/api/v1/admin/discounts', $base + ['percent_bp' => 0])->assertStatus(422);
        $this->postJson('/api/v1/admin/discounts', $base + ['percent_bp' => 10001])->assertStatus(422);
        $this->postJson('/api/v1/admin/discounts', $base)->assertStatus(422);
        $this->postJson('/api/v1/admin/discounts', $base + ['percent_bp' => 1000, 'amount' => '5'])->assertStatus(422);
        $this->postJson('/api/v1/admin/discounts', ['trainee_id' => $trainee->id, 'type' => 'fixed'])->assertStatus(422);
        $this->postJson('/api/v1/admin/discounts', ['trainee_id' => $trainee->id, 'type' => 'fixed', 'amount' => '0'])->assertStatus(422);
    }

    public function test_discounts_are_for_trainees_and_trainee_plans_only(): void
    {
        $admin = $this->createSuperAdmin();
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $coachPlan = $this->makePlan('coach');
        Sanctum::actingAs($admin);

        $this->postJson('/api/v1/admin/discounts', ['trainee_id' => $coach->id, 'type' => 'percent', 'percent_bp' => 500])
            ->assertStatus(422)->assertJsonValidationErrors('trainee_id');
        $this->postJson('/api/v1/admin/discounts', ['trainee_id' => $trainee->id, 'type' => 'percent', 'percent_bp' => 500, 'plan_id' => $coachPlan->id])
            ->assertStatus(422)->assertJsonValidationErrors('plan_id');
    }

    public function test_revoke_requires_a_reason_and_is_blocked_while_reserved(): void
    {
        $admin = $this->createSuperAdmin();
        $trainee = $this->createTrainee();
        $plan = $this->makePlan('trainee');
        $free = $this->createDiscount($admin, $trainee);
        $reserved = $this->createDiscount($admin, $trainee);
        $this->submitPayment($trainee, $plan, ['discount_id' => $reserved->id, 'amount' => '550'])->assertCreated();

        Sanctum::actingAs($admin);
        $this->postJson("/api/v1/admin/discounts/{$free->id}/revoke", [])->assertStatus(422);
        $this->postJson("/api/v1/admin/discounts/{$free->id}/revoke", ['reason' => 'Issued in error'])
            ->assertOk()->assertJsonPath('data.revoke_reason', 'Issued in error');
        $this->postJson("/api/v1/admin/discounts/{$free->id}/revoke", ['reason' => 'again'])->assertStatus(422);
        $this->postJson("/api/v1/admin/discounts/{$reserved->id}/revoke", ['reason' => 'reserved one'])->assertStatus(422);

        $this->assertTrue(AuditLog::query()->where('action', 'discount.revoked')->exists());
        $this->assertNull(Discount::query()->findOrFail($reserved->id)->revoked_at);
    }

    public function test_trainee_sees_only_their_own_usable_discounts(): void
    {
        $admin = $this->createSuperAdmin();
        $trainee = $this->createTrainee();
        $other = $this->createTrainee();
        $coach = $this->createCoach();
        $mine = $this->createDiscount($admin, $trainee);
        $this->createDiscount($admin, $other);
        $this->createDiscount($admin, $trainee, ['valid_until' => now()->subDay()]);

        Sanctum::actingAs($trainee);
        $this->getJson('/api/v1/discounts')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $mine->id)
            ->assertJsonMissingPath('data.0.trainee_id')->assertJsonMissingPath('data.0.revoke_reason');

        Sanctum::actingAs($coach);
        $this->getJson('/api/v1/discounts')->assertForbidden();
    }

    public function test_only_super_admins_manage_discounts(): void
    {
        $admin = $this->createSuperAdmin();
        $trainee = $this->createTrainee();
        $coach = $this->createCoach();
        $discount = $this->createDiscount($admin, $trainee);

        foreach ([$trainee, $coach] as $user) {
            Sanctum::actingAs($user);
            $this->getJson('/api/v1/admin/discounts')->assertForbidden();
            $this->postJson('/api/v1/admin/discounts', ['trainee_id' => $trainee->id, 'type' => 'percent', 'percent_bp' => 5000])->assertForbidden();
            $this->postJson("/api/v1/admin/discounts/{$discount->id}/revoke", ['reason' => 'nope'])->assertForbidden();
        }

        $this->assertSame(1, Discount::query()->count());
    }

    public function test_admin_web_discount_page_creates_and_lists(): void
    {
        $admin = $this->createSuperAdmin();
        $trainee = $this->createTrainee(['name' => 'Discount Receiver']);

        $this->actingAs($admin)->post('/admin/discounts', [
            'trainee_id' => $trainee->id,
            'type' => 'percent',
            'percent_bp' => 2500,
        ])->assertRedirect('/admin/discounts');

        $this->actingAs($admin)->get('/admin/discounts')->assertOk()->assertSee('Discount Receiver')->assertSee('25%');
    }
}
