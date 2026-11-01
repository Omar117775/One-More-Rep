<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\SubscriptionPlan;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesUsers;

/**
 * PRODUCT_DECISIONS_R1 #8: super-admin managed plans, one account type each, no delete.
 */
class SubscriptionPlanApiTest extends FeatureTestCase
{
    use CreatesUsers;

    protected bool $autoSubscribe = false;

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Trainee Monthly',
            'description' => 'One month of access.',
            'account_type' => 'trainee',
            'duration_unit' => 'months',
            'duration_value' => 1,
            'price_minor' => 65000,
        ], $overrides);
    }

    public function test_super_admin_creates_a_plan_and_it_is_audited(): void
    {
        $admin = $this->createSuperAdmin();
        Sanctum::actingAs($admin);

        $this->postJson('/api/v1/admin/subscription-plans', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.account_type', 'trainee')
            ->assertJsonPath('data.price_minor', 65000)
            ->assertJsonPath('data.price_display', '650.00 EGP')
            ->assertJsonPath('data.currency', 'EGP')
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.created_by', $admin->id);

        $log = AuditLog::query()->where('action', 'subscription_plan.created')->firstOrFail();
        $this->assertSame($admin->id, $log->actor_user_id);
        $this->assertSame('trainee', $log->metadata['account_type']);
        $this->assertArrayNotHasKey('name', $log->metadata);
        $this->assertArrayNotHasKey('description', $log->metadata);
    }

    public function test_plan_validation_rules(): void
    {
        Sanctum::actingAs($this->createSuperAdmin());

        $invalid = [
            ['duration_value' => 0],
            ['duration_value' => -5],
            ['duration_unit' => 'months', 'duration_value' => 121],
            ['duration_unit' => 'years', 'duration_value' => 11],
            ['duration_unit' => 'days', 'duration_value' => 3651],
            ['duration_unit' => 'weeks'],
            ['price_minor' => -1],
            ['price_minor' => 12.5],
            ['account_type' => 'super_admin'],
            ['currency' => 'USD'],
            ['name' => 'x'],
            ['created_by' => 1],
        ];

        foreach ($invalid as $override) {
            $this->postJson('/api/v1/admin/subscription-plans', $this->payload($override))
                ->assertStatus(422);
        }

        $this->assertSame(0, SubscriptionPlan::count());

        $this->postJson('/api/v1/admin/subscription-plans', $this->payload(['duration_unit' => 'years', 'duration_value' => 10, 'price_minor' => 0]))
            ->assertCreated();
    }

    public function test_plan_names_are_unique_per_account_type_case_insensitively(): void
    {
        Sanctum::actingAs($this->createSuperAdmin());

        $this->postJson('/api/v1/admin/subscription-plans', $this->payload())->assertCreated();
        $this->postJson('/api/v1/admin/subscription-plans', $this->payload(['name' => '  trainee MONTHLY ']))
            ->assertStatus(422)->assertJsonValidationErrors('name');
        $this->postJson('/api/v1/admin/subscription-plans', $this->payload(['account_type' => 'coach']))
            ->assertCreated();
    }

    public function test_plan_update_keeps_account_type_immutable_and_is_audited(): void
    {
        $admin = $this->createSuperAdmin();
        Sanctum::actingAs($admin);
        $id = $this->postJson('/api/v1/admin/subscription-plans', $this->payload())->json('data.id');

        $this->patchJson("/api/v1/admin/subscription-plans/{$id}", ['account_type' => 'coach'])->assertStatus(422);
        $this->patchJson("/api/v1/admin/subscription-plans/{$id}", ['is_active' => false])->assertStatus(422);
        $this->patchJson("/api/v1/admin/subscription-plans/{$id}", ['duration_unit' => 'years', 'duration_value' => 11])->assertStatus(422);

        $this->patchJson("/api/v1/admin/subscription-plans/{$id}", ['price_minor' => 70000, 'name' => 'Trainee Monthly+'])
            ->assertOk()
            ->assertJsonPath('data.price_minor', 70000)
            ->assertJsonPath('data.name', 'Trainee Monthly+')
            ->assertJsonPath('data.updated_by', $admin->id);

        $log = AuditLog::query()->where('action', 'subscription_plan.updated')->firstOrFail();
        $this->assertEqualsCanonicalizing(['price_minor', 'name'], $log->metadata['changed_fields']);
    }

    public function test_plans_can_be_deactivated_and_reactivated_but_never_deleted(): void
    {
        Sanctum::actingAs($this->createSuperAdmin());
        $id = $this->postJson('/api/v1/admin/subscription-plans', $this->payload())->json('data.id');

        $this->postJson("/api/v1/admin/subscription-plans/{$id}/deactivate")->assertOk()->assertJsonPath('data.is_active', false);
        $this->postJson("/api/v1/admin/subscription-plans/{$id}/deactivate")->assertOk();
        $this->postJson("/api/v1/admin/subscription-plans/{$id}/activate")->assertOk()->assertJsonPath('data.is_active', true);

        $this->assertSame(1, AuditLog::where('action', 'subscription_plan.deactivated')->count(), 'repeat deactivate is a no-op');
        $this->assertSame(1, AuditLog::where('action', 'subscription_plan.activated')->count());

        $this->deleteJson("/api/v1/admin/subscription-plans/{$id}")->assertStatus(405);
        $this->assertSame(1, SubscriptionPlan::count());
    }

    public function test_admin_list_filters_by_account_type_and_active(): void
    {
        Sanctum::actingAs($this->createSuperAdmin());
        $this->postJson('/api/v1/admin/subscription-plans', $this->payload())->assertCreated();
        $this->postJson('/api/v1/admin/subscription-plans', $this->payload(['name' => 'Coach Yearly', 'account_type' => 'coach', 'is_active' => false]))->assertCreated();

        $this->getJson('/api/v1/admin/subscription-plans')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/admin/subscription-plans?account_type=coach')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/admin/subscription-plans?is_active=1')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.account_type', 'trainee');
    }

    public function test_only_super_admin_can_manage_plans(): void
    {
        $plan = $this->makePlan('trainee', ['created_by' => $this->createSuperAdmin()->id]);

        foreach ([$this->createCoach(), $this->createTrainee()] as $user) {
            Sanctum::actingAs($user);
            $this->getJson('/api/v1/admin/subscription-plans')->assertForbidden();
            $this->postJson('/api/v1/admin/subscription-plans', $this->payload())->assertForbidden();
            $this->patchJson("/api/v1/admin/subscription-plans/{$plan->id}", ['price_minor' => 1])->assertForbidden();
            $this->postJson("/api/v1/admin/subscription-plans/{$plan->id}/deactivate")->assertForbidden();
        }

        $this->assertSame(65000, $plan->fresh()->price_minor);
    }

    public function test_users_only_see_active_plans_of_their_own_account_type(): void
    {
        $admin = $this->createSuperAdmin();
        $this->makePlan('trainee', ['name' => 'T active', 'created_by' => $admin->id]);
        $this->makePlan('trainee', ['name' => 'T inactive', 'is_active' => false, 'created_by' => $admin->id]);
        $this->makePlan('coach', ['name' => 'C active', 'created_by' => $admin->id]);

        Sanctum::actingAs($this->createTrainee());
        $this->getJson('/api/v1/subscription-plans')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'T active')
            ->assertJsonMissingPath('data.0.created_by');
        $this->getJson('/api/v1/subscription')->assertOk()
            ->assertJsonPath('data.account_type', 'trainee')
            ->assertJsonCount(1, 'data.available_plans')
            ->assertJsonPath('data.available_plans.0.name', 'T active');

        Sanctum::actingAs($this->createCoach());
        $this->getJson('/api/v1/subscription-plans')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'C active');

        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/subscription-plans')->assertForbidden();
    }

    public function test_plan_endpoints_require_authentication(): void
    {
        $this->getJson('/api/v1/subscription-plans')->assertUnauthorized();
        $this->getJson('/api/v1/subscription')->assertUnauthorized();
        $this->getJson('/api/v1/admin/subscription-plans')->assertUnauthorized();
    }
}
