<?php

namespace Tests\Feature;

use App\Enums\Enums\SubscriptionAccountType;
use App\Models\AuditLog;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Subscriptions\SubscriptionService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesUsers;

/**
 * Regression lock for stacking and cancellation (SUBSCRIPTIONS.md "Stacking", rollout decision D-R4):
 * subscription dates are immutable, cancelling never re-stacks later subscriptions, so a gap opens
 * until the next one starts. These tests document CURRENT behaviour; they do not set product policy.
 * Enforcement is on (SUBSCRIPTIONS_ENFORCE default true).
 */
class SubscriptionStackingCancellationTest extends FeatureTestCase
{
    use CreatesUsers;

    protected bool $autoSubscribe = false;

    private User $admin;

    private User $trainee;

    private int $planId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-11-04 12:00:00', 'UTC'));
        $this->admin = $this->createSuperAdmin();
        $this->trainee = $this->createTrainee();
        $this->planId = $this->makePlan('trainee', [
            'name' => 'Stack 30d',
            'duration_unit' => 'days',
            'duration_value' => 30,
            'created_by' => $this->admin->id,
        ])->id;
    }

    private function grant(): Subscription
    {
        Sanctum::actingAs($this->admin);
        $id = $this->postJson("/api/v1/admin/users/{$this->trainee->id}/subscriptions", ['plan_id' => $this->planId, 'reason' => 'Stacking test'])
            ->assertCreated()->json('data.id');

        return Subscription::findOrFail($id);
    }

    private function cancel(Subscription $subscription): void
    {
        Sanctum::actingAs($this->admin);
        $this->postJson("/api/v1/admin/subscriptions/{$subscription->id}/cancel", ['reason' => 'Stacking test'])->assertOk();
    }

    private function access(): ?Subscription
    {
        return app(SubscriptionService::class)->currentAccess($this->trainee, SubscriptionAccountType::TRAINEE);
    }

    private function protectedWriteStatus(): int
    {
        Sanctum::actingAs($this->trainee);

        return $this->postJson('/api/v1/trainee/cardio', [])->status();
    }

    /** @return array{0: string, 1: string} */
    private function dates(Subscription $subscription): array
    {
        $fresh = Subscription::findOrFail($subscription->id);

        return [$fresh->starts_at->utc()->toIso8601String(), $fresh->ends_at->utc()->toIso8601String()];
    }

    public function test_cancelling_the_active_one_keeps_the_stacked_one_dates_and_opens_a_gap_with_no_access(): void
    {
        $a = $this->grant();
        $b = $this->grant();
        $this->assertSame('active', $a->status->value);
        $this->assertSame('scheduled', $b->status->value);
        $this->assertSame($this->dates($a)[1], $this->dates($b)[0], 'B stacks exactly at the end of A');
        $bBefore = $this->dates($b);

        $this->cancel($a);

        $this->assertSame($bBefore, $this->dates($b), 'B keeps its original immutable dates');
        $this->assertSame('scheduled', Subscription::findOrFail($b->id)->status->value);

        // Gap: now is before B starts, so no access and protected writes are blocked (not by validation).
        $this->assertNull($this->access());
        $this->assertSame(403, $this->protectedWriteStatus());

        $this->travelTo(CarbonImmutable::parse($bBefore[0], 'UTC')->subSecond());
        $this->assertNull($this->access());

        // At B's exact start access resumes, computed from timestamps even before the sync ran.
        $this->travelTo(CarbonImmutable::parse($bBefore[0], 'UTC'));
        $this->assertSame($b->id, $this->access()?->id);
        $this->assertSame('scheduled', Subscription::findOrFail($b->id)->status->value, 'label not yet synced');
        $this->assertNotSame(403, $this->protectedWriteStatus());
    }

    public function test_status_sync_moves_the_stacked_subscription_to_active_at_its_start(): void
    {
        $a = $this->grant();
        $b = $this->grant();
        $this->cancel($a);

        $this->travelTo(CarbonImmutable::parse($this->dates($b)[0], 'UTC')->subSecond());
        Artisan::call('subscriptions:sync-status');
        $this->assertSame('scheduled', Subscription::findOrFail($b->id)->status->value);

        $this->travelTo(CarbonImmutable::parse($this->dates($b)[0], 'UTC'));
        Artisan::call('subscriptions:sync-status');

        $this->assertSame('active', Subscription::findOrFail($b->id)->status->value);
        $this->assertSame('canceled', Subscription::findOrFail($a->id)->status->value, 'canceled is never revived');
        $this->assertSame(1, AuditLog::where('action', 'subscription.activated')->count());

        Artisan::call('subscriptions:sync-status');
        $this->assertSame(1, AuditLog::where('action', 'subscription.activated')->count(), 'idempotent');
    }

    public function test_a_new_purchase_stacks_after_the_latest_non_canceled_end_and_does_not_fill_the_gap(): void
    {
        $a = $this->grant();
        $b = $this->grant();
        $this->cancel($a);

        $c = $this->grant();

        $this->assertSame($this->dates($b)[1], $this->dates($c)[0], 'C starts when B ends (D-R4: the gap stays)');
        $this->assertSame('scheduled', $c->status->value);
        $this->assertNull($this->access());
    }

    public function test_cancelling_a_scheduled_subscription_leaves_the_active_one_untouched_and_the_next_stacks_after_it(): void
    {
        $a = $this->grant();
        $b = $this->grant();
        $aBefore = $this->dates($a);

        $this->cancel($b);

        $this->assertSame($aBefore, $this->dates($a));
        $this->assertSame('active', Subscription::findOrFail($a->id)->status->value);
        $this->assertNull(Subscription::findOrFail($a->id)->canceled_at);
        $this->assertSame('canceled', Subscription::findOrFail($b->id)->status->value);
        $this->assertSame($a->id, $this->access()?->id);

        $c = $this->grant();
        $this->assertSame($aBefore[1], $this->dates($c)[0], 'canceled B no longer pushes the stack end');
    }

    public function test_canceling_everything_means_a_new_purchase_starts_now(): void
    {
        $a = $this->grant();
        $this->cancel($a);
        $this->assertNull($this->access());

        $c = $this->grant();

        $this->assertSame('active', $c->status->value);
        $this->assertSame('2026-11-04T12:00:00+00:00', $this->dates($c)[0]);
        $this->assertSame($c->id, $this->access()?->id);
    }

    public function test_access_ends_exactly_at_ends_at_exclusive_and_the_sync_expires_it_at_that_instant(): void
    {
        $a = $this->grant();
        [$start, $end] = $this->dates($a);

        $this->travelTo(CarbonImmutable::parse($end, 'UTC')->subSecond());
        $this->assertSame($a->id, $this->access()?->id, 'one second before the end still has access');
        $this->assertNotSame(403, $this->protectedWriteStatus());

        $this->travelTo(CarbonImmutable::parse($end, 'UTC'));
        $this->assertNull($this->access(), 'ends_at is exclusive');
        $this->assertSame(403, $this->protectedWriteStatus());
        $this->assertSame('active', Subscription::findOrFail($a->id)->status->value, 'label lags until the sync');

        Artisan::call('subscriptions:sync-status');
        $this->assertSame('expired', Subscription::findOrFail($a->id)->status->value);
        $this->assertSame([$start, $end], $this->dates($a), 'dates never change');
    }

    public function test_back_to_back_subscriptions_have_no_access_gap_at_the_boundary(): void
    {
        $a = $this->grant();
        $b = $this->grant();
        $boundary = CarbonImmutable::parse($this->dates($a)[1], 'UTC');

        $this->travelTo($boundary->subSecond());
        $this->assertSame($a->id, $this->access()?->id);

        $this->travelTo($boundary);
        $this->assertSame($b->id, $this->access()?->id);

        Artisan::call('subscriptions:sync-status');
        $this->assertSame('expired', Subscription::findOrFail($a->id)->status->value);
        $this->assertSame('active', Subscription::findOrFail($b->id)->status->value);
    }

    public function test_cancelling_after_the_label_lag_is_still_valid_for_the_current_subscription(): void
    {
        $a = $this->grant();
        $b = $this->grant();
        $this->travelTo(CarbonImmutable::parse($this->dates($a)[1], 'UTC')->addMinute());

        // A has ended (label lags); cancel() syncs first, so A is expired and cannot be canceled,
        // while B (now active) can.
        Sanctum::actingAs($this->admin);
        $this->postJson("/api/v1/admin/subscriptions/{$a->id}/cancel", ['reason' => 'Too late'])->assertStatus(422);
        $this->postJson("/api/v1/admin/subscriptions/{$b->id}/cancel", ['reason' => 'Refund'])->assertOk();
        $this->assertNull($this->access());
    }
}
