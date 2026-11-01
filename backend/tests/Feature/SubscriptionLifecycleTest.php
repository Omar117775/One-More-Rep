<?php

namespace Tests\Feature;

use App\Enums\Enums\SubscriptionAccountType;
use App\Enums\Enums\SubscriptionStatus;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Subscriptions\SubscriptionService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesUsers;

/**
 * Grant, stacking (I-5), cancel, status sync and computed access (PRODUCT_DECISIONS_R1 #6-#8).
 */
class SubscriptionLifecycleTest extends FeatureTestCase
{
    use CreatesUsers;

    protected bool $autoSubscribe = false;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-11-04 12:00:00', 'UTC'));
        $this->admin = $this->createSuperAdmin();
    }

    private function grant(User $user, int $planId, string $reason = 'Support gift'): TestResponse
    {
        Sanctum::actingAs($this->admin);

        return $this->postJson("/api/v1/admin/users/{$user->id}/subscriptions", ['plan_id' => $planId, 'reason' => $reason]);
    }

    private function daysPlan(string $type, int $days = 30, array $extra = []): int
    {
        return $this->makePlan($type, array_merge([
            'name' => "{$type} {$days}d",
            'duration_unit' => 'days',
            'duration_value' => $days,
            'created_by' => $this->admin->id,
        ], $extra))->id;
    }

    public function test_admin_grants_a_subscription_with_snapshot_and_audit(): void
    {
        $trainee = $this->createTrainee();
        $planId = $this->daysPlan('trainee');

        $this->grant($trainee, $planId, 'Compensation for outage')
            ->assertCreated()
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.source', 'admin_grant')
            ->assertJsonPath('data.plan_name', 'trainee 30d')
            ->assertJsonPath('data.starts_at', '2026-11-04T12:00:00+00:00')
            ->assertJsonPath('data.ends_at', '2026-12-04T12:00:00+00:00')
            ->assertJsonPath('data.grant_reason', 'Compensation for outage')
            ->assertJsonPath('data.granted_by', $this->admin->id);

        $log = AuditLog::query()->where('action', 'subscription.granted')->firstOrFail();
        $this->assertSame($this->admin->id, $log->actor_user_id);
        $this->assertSame($trainee->id, $log->metadata['target_user_id']);
        $this->assertSame('Compensation for outage', $log->metadata['grant_reason']);
        $this->assertSame('2026-12-04T12:00:00+00:00', $log->metadata['ends_at']);
        $this->assertNotNull(app(SubscriptionService::class)->currentAccess($trainee));
    }

    public function test_grant_requires_a_reason_and_a_matching_active_plan(): void
    {
        $trainee = $this->createTrainee();
        $coachPlan = $this->daysPlan('coach');
        $traineePlan = $this->daysPlan('trainee');
        $inactive = $this->daysPlan('trainee', 7, ['is_active' => false]);

        Sanctum::actingAs($this->admin);
        $this->postJson("/api/v1/admin/users/{$trainee->id}/subscriptions", ['plan_id' => $traineePlan])->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->postJson("/api/v1/admin/users/{$trainee->id}/subscriptions", ['plan_id' => $traineePlan, 'reason' => 'ab'])->assertStatus(422);
        $this->postJson("/api/v1/admin/users/{$trainee->id}/subscriptions", ['plan_id' => 99999, 'reason' => 'valid reason'])->assertStatus(422);
        $this->postJson("/api/v1/admin/users/{$trainee->id}/subscriptions", ['plan_id' => $traineePlan, 'reason' => 'valid reason', 'ends_at' => '2099-01-01'])->assertStatus(422);

        // Account type separation (#8): a coach plan cannot be granted to a trainee and vice versa.
        $this->grant($trainee, $coachPlan)->assertStatus(422)->assertJsonValidationErrors('plan_id');
        $this->grant($this->createCoach(), $traineePlan)->assertStatus(422);
        $this->grant($trainee, $inactive)->assertStatus(422);
        $this->grant($this->admin, $traineePlan)->assertStatus(422);

        $this->assertSame(0, Subscription::count());
    }

    public function test_only_super_admin_can_grant_or_cancel(): void
    {
        $trainee = $this->createTrainee();
        $planId = $this->daysPlan('trainee');
        $sub = $this->giveSubscription($trainee);

        foreach ([$trainee, $this->createCoach()] as $user) {
            Sanctum::actingAs($user);
            $this->postJson("/api/v1/admin/users/{$trainee->id}/subscriptions", ['plan_id' => $planId, 'reason' => 'self service'])->assertForbidden();
            $this->postJson("/api/v1/admin/subscriptions/{$sub->id}/cancel", ['reason' => 'nope'])->assertForbidden();
            $this->getJson("/api/v1/admin/users/{$trainee->id}/subscriptions")->assertForbidden();
        }

        $this->assertSame(1, Subscription::count());
        $this->assertSame('active', $sub->fresh()->status->value);
    }

    public function test_renewal_stacks_after_the_latest_active_or_scheduled_subscription(): void
    {
        $trainee = $this->createTrainee();
        $planId = $this->daysPlan('trainee');

        $first = $this->grant($trainee, $planId)->assertCreated()->json('data');
        $second = $this->grant($trainee, $planId)->assertCreated()->json('data');
        $third = $this->grant($trainee, $planId)->assertCreated()->json('data');

        $this->assertSame('active', $first['status']);
        $this->assertSame('scheduled', $second['status']);
        $this->assertSame($first['ends_at'], $second['starts_at'], 'no overlap, no gap');
        $this->assertSame($second['ends_at'], $third['starts_at']);
        $this->assertSame('scheduled', $third['status']);
        $this->assertSame('2027-02-02T12:00:00+00:00', $third['ends_at']);
        $this->assertSame(1, Subscription::where('status', 'active')->count());
    }

    public function test_a_new_grant_after_expiry_starts_now_even_if_the_sync_has_not_run(): void
    {
        $trainee = $this->createTrainee();
        $planId = $this->daysPlan('trainee');

        $this->grant($trainee, $planId)->assertCreated();
        $this->travelTo(CarbonImmutable::parse('2027-01-10 00:00:00', 'UTC'));

        // The first row still says "active" (sync lag); the grant must not violate the one-active rule.
        $this->assertSame('active', Subscription::first()->status->value);
        $this->grant($trainee, $planId)->assertCreated()->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.starts_at', '2027-01-10T00:00:00+00:00');
        $this->assertSame(1, Subscription::where('status', 'active')->count());
        $this->assertSame('expired', Subscription::orderBy('id')->first()->status->value);
    }

    public function test_access_is_computed_from_timestamps_not_status_labels(): void
    {
        $trainee = $this->createTrainee();
        $service = app(SubscriptionService::class);

        $sub = $this->giveSubscription($trainee, 'active', null, 30);
        $this->assertNotNull($service->currentAccess($trainee));

        // Label still says active but the period is over: no access.
        $this->travelTo(now()->addDays(40));
        $this->assertSame('active', $sub->fresh()->status->value);
        $this->assertNull($service->currentAccess($trainee));
        $this->assertSame('expired', $sub->fresh()->effectiveStatus()->value);

        // Label says scheduled but the period started: access.
        $this->expireSubscriptions($trainee);
        $scheduled = $this->giveSubscription($trainee, 'scheduled', now()->subDay(), 10);
        $this->assertNotNull($service->currentAccess($trainee));
        $this->assertSame('active', $scheduled->fresh()->effectiveStatus()->value);

        // Boundary: ends_at is exclusive.
        $this->travelTo($scheduled->ends_at);
        $this->assertNull($service->currentAccess($trainee));
    }

    public function test_access_is_per_account_type(): void
    {
        $service = app(SubscriptionService::class);
        $trainee = $this->createTrainee();
        $this->giveSubscription($trainee);

        $this->assertNotNull($service->currentAccess($trainee, SubscriptionAccountType::TRAINEE));
        $this->assertNull($service->currentAccess($trainee, SubscriptionAccountType::COACH));
    }

    public function test_cancel_removes_access_records_who_and_why_and_is_audited(): void
    {
        $trainee = $this->createTrainee();
        $planId = $this->daysPlan('trainee');
        $id = $this->grant($trainee, $planId)->json('data.id');

        Sanctum::actingAs($this->admin);
        $this->postJson("/api/v1/admin/subscriptions/{$id}/cancel", [])->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->postJson("/api/v1/admin/subscriptions/{$id}/cancel", ['reason' => 'Chargeback'])
            ->assertOk()
            ->assertJsonPath('data.status', 'canceled')
            ->assertJsonPath('data.canceled_by', $this->admin->id)
            ->assertJsonPath('data.cancel_reason', 'Chargeback');

        $this->assertNull(app(SubscriptionService::class)->currentAccess($trainee));
        $this->assertSame(1, AuditLog::where('action', 'subscription.canceled')->count());
        $log = AuditLog::where('action', 'subscription.canceled')->firstOrFail();
        $this->assertSame('Chargeback', $log->metadata['cancel_reason']);
        $this->assertArrayHasKey('starts_at', $log->metadata);
        $this->assertArrayHasKey('ends_at', $log->metadata);

        // Already canceled: cannot cancel again.
        $this->postJson("/api/v1/admin/subscriptions/{$id}/cancel", ['reason' => 'Again'])->assertStatus(422);
    }

    public function test_expired_subscriptions_cannot_be_canceled(): void
    {
        $trainee = $this->createTrainee();
        $sub = $this->giveSubscription($trainee, 'expired');

        Sanctum::actingAs($this->admin);
        $this->postJson("/api/v1/admin/subscriptions/{$sub->id}/cancel", ['reason' => 'too late'])->assertStatus(422);
        $this->assertSame('expired', $sub->fresh()->status->value);
    }

    public function test_sync_command_expires_and_activates_idempotently_and_audits_once(): void
    {
        $trainee = $this->createTrainee();
        $planId = $this->daysPlan('trainee');
        $this->grant($trainee, $planId)->assertCreated();
        $this->grant($trainee, $planId)->assertCreated();

        Artisan::call('subscriptions:sync-status');
        $this->assertSame(['active', 'scheduled'], Subscription::orderBy('id')->pluck('status')->map->value->all(), 'nothing due yet');

        $this->travelTo(CarbonImmutable::parse('2026-12-04 12:00:00', 'UTC'));
        Artisan::call('subscriptions:sync-status');
        $this->assertSame(['expired', 'active'], Subscription::orderBy('id')->pluck('status')->map->value->all());

        Artisan::call('subscriptions:sync-status');
        Artisan::call('subscriptions:sync-status');
        $this->assertSame(1, AuditLog::where('action', 'subscription.expired')->count());
        $this->assertSame(1, AuditLog::where('action', 'subscription.activated')->count());
        $this->assertNull(AuditLog::where('action', 'subscription.expired')->first()->actor_user_id);

        $this->travelTo(CarbonImmutable::parse('2027-01-10 00:00:00', 'UTC'));
        Artisan::call('subscriptions:sync-status');
        $this->assertSame(['expired', 'expired'], Subscription::orderBy('id')->pluck('status')->map->value->all());
        $this->assertSame(2, AuditLog::where('action', 'subscription.expired')->count());
    }

    public function test_sync_handles_many_users_in_chunks(): void
    {
        $service = app(SubscriptionService::class);
        foreach (range(1, 5) as $i) {
            $this->giveSubscription($this->createTrainee(), 'active', now()->subDays(40), 30);
        }
        $this->giveSubscription($this->createTrainee(), 'active', now()->subDay(), 30);

        $this->assertSame(5, $service->syncAll(null, 2));
        $this->assertSame(0, $service->syncAll(null, 2));
        $this->assertSame(1, Subscription::where('status', 'active')->count());
    }

    public function test_canceling_the_active_subscription_leaves_stacked_ones_untouched(): void
    {
        $trainee = $this->createTrainee();
        $planId = $this->daysPlan('trainee');
        $first = $this->grant($trainee, $planId)->json('data');
        $second = $this->grant($trainee, $planId)->json('data');

        Sanctum::actingAs($this->admin);
        $this->postJson("/api/v1/admin/subscriptions/{$first['id']}/cancel", ['reason' => 'Refund'])->assertOk();

        $this->assertSame($second['starts_at'], Subscription::find($second['id'])->starts_at->utc()->toIso8601String());
        $this->assertNull(app(SubscriptionService::class)->currentAccess($trainee), 'gap until the stacked subscription starts');

        $this->travelTo(CarbonImmutable::parse($second['starts_at']));
        $this->assertNotNull(app(SubscriptionService::class)->currentAccess($trainee));
    }

    public function test_editing_or_deactivating_a_plan_never_changes_existing_subscriptions(): void
    {
        $trainee = $this->createTrainee();
        $planId = $this->daysPlan('trainee');
        $id = $this->grant($trainee, $planId)->json('data.id');
        $before = Subscription::find($id)->only(['plan_name', 'duration_unit', 'duration_value', 'price_minor', 'currency', 'starts_at', 'ends_at']);

        Sanctum::actingAs($this->admin);
        $this->patchJson("/api/v1/admin/subscription-plans/{$planId}", [
            'name' => 'Renamed', 'duration_unit' => 'years', 'duration_value' => 2, 'price_minor' => 1,
        ])->assertOk();
        $this->postJson("/api/v1/admin/subscription-plans/{$planId}/deactivate")->assertOk();

        $after = Subscription::find($id)->only(['plan_name', 'duration_unit', 'duration_value', 'price_minor', 'currency', 'starts_at', 'ends_at']);
        $this->assertEquals($before, $after);
        $this->assertSame('trainee 30d', $after['plan_name']);
        $this->assertSame(65000, $after['price_minor']);
        $this->assertNotNull(app(SubscriptionService::class)->currentAccess($trainee));
    }

    public function test_month_duration_uses_the_trainee_profile_timezone(): void
    {
        $trainee = $this->createTrainee();
        $trainee->traineeProfile->update(['timezone' => 'America/New_York']);
        $planId = $this->makePlan('trainee', ['name' => 'monthly', 'created_by' => $this->admin->id])->id;
        // 2026-01-31 03:00 UTC is Jan 30 22:00 in New York; one local month later is Feb 28 22:00 EST
        // = 2026-03-01 03:00 UTC. UTC-only math would wrongly give 2026-02-28 03:00.
        $this->travelTo(CarbonImmutable::parse('2026-01-31 03:00:00', 'UTC'));

        $this->grant($trainee, $planId)->assertCreated()
            ->assertJsonPath('data.ends_at', '2026-03-01T03:00:00+00:00');
    }

    public function test_admin_lists_user_subscription_history_and_users_cannot_see_others(): void
    {
        $trainee = $this->createTrainee();
        $other = $this->createTrainee();
        $this->giveSubscription($other);
        $this->giveSubscription($trainee, 'expired');

        Sanctum::actingAs($this->admin);
        $this->getJson("/api/v1/admin/users/{$trainee->id}/subscriptions")->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'expired')
            ->assertJsonPath('data.0.user_id', $trainee->id);

        Sanctum::actingAs($trainee);
        $response = $this->getJson('/api/v1/subscription')->assertOk()
            ->assertJsonPath('data.has_access', false)
            ->assertJsonPath('data.current', null)
            ->assertJsonCount(1, 'data.history');
        $this->assertArrayNotHasKey('grant_reason', $response->json('data.history.0'));
        $this->assertArrayNotHasKey('granted_by', $response->json('data.history.0'));
    }

    public function test_self_subscription_endpoint_reports_current_access(): void
    {
        $trainee = $this->createTrainee();
        $this->giveSubscription($trainee);

        Sanctum::actingAs($trainee);
        $this->getJson('/api/v1/subscription')->assertOk()
            ->assertJsonPath('data.has_access', true)
            ->assertJsonMissingPath('data.enforced')
            ->assertJsonPath('data.current.status', 'active');
    }

    public function test_multi_role_accounts_cannot_be_granted_subscriptions(): void
    {
        $user = $this->createCoach();
        $user->roles()->attach(Role::firstOrCreate(['name' => 'trainee'])->id);
        $planId = $this->daysPlan('coach');

        $this->grant($user->fresh(), $planId)->assertStatus(422)->assertJsonValidationErrors('user');
        $this->assertSame(0, Subscription::count());
    }

    public function test_snapshot_and_identity_fields_are_immutable_but_status_and_cancel_fields_update(): void
    {
        $trainee = $this->createTrainee();
        $sub = $this->giveSubscription($trainee);

        $changes = [
            'plan_name' => 'x', 'price_minor' => 1, 'duration_value' => 99, 'currency' => 'USD', 'user_id' => $this->admin->id,
            'account_type' => 'coach', 'plan_account_type' => 'coach', 'duration_unit' => 'years', 'source' => 'payment_approval',
            'granted_by' => $this->admin->id, 'plan_id' => null, 'starts_at' => now()->subYear(), 'ends_at' => now()->addYear(),
        ];
        foreach ($changes as $field => $value) {
            $model = Subscription::find($sub->id);
            $model->{$field} = $value;
            try {
                $model->save();
                $this->fail("{$field} should be immutable");
            } catch (\LogicException) {
                $this->addToAssertionCount(1);
            }
        }

        $model = Subscription::find($sub->id);
        $model->payment_id = 5;
        $model->save();
        $model->payment_id = 6;
        try {
            $model->save();
            $this->fail('payment_id is immutable once set');
        } catch (\LogicException) {
            $this->addToAssertionCount(1);
        }

        $model = Subscription::find($sub->id);
        $model->status = SubscriptionStatus::EXPIRED;
        $model->save();
        $this->assertSame('expired', $sub->fresh()->status->value);
    }
}
