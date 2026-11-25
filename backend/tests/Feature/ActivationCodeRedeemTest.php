<?php

namespace Tests\Feature;

use App\Enums\Enums\SubscriptionStatus;
use App\Models\ActivationCode;
use App\Models\AuditLog;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Payments\ActivationCodeService;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesPayments;
use Tests\Concerns\CreatesUsers;

/**
 * PRODUCT_DECISIONS_R1 #13, I-1, I-4, I-5: atomic single-use redemption with one generic failure.
 */
class ActivationCodeRedeemTest extends FeatureTestCase
{
    use CreatesPayments;
    use CreatesUsers;

    protected bool $autoSubscribe = false;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->createSuperAdmin();
    }

    /** @return array{0: string, 1: ActivationCode} */
    private function issueCode(User $trainee, ?SubscriptionPlan $plan = null): array
    {
        $plan ??= $this->makePlan('trainee', ['price_minor' => 65000, 'name' => 'Plan '.uniqid()]);
        $plain = $this->submitAndApprove($this->admin, $trainee, $plan)->assertOk()->json('data.activation_code.code');

        return [$plain, ActivationCode::query()->latest('id')->firstOrFail()];
    }

    private function redeem(User $user, string $code)
    {
        Sanctum::actingAs($user);

        return $this->postJson('/api/v1/activation-codes/redeem', ['code' => $code]);
    }

    public function test_redeeming_creates_exactly_one_subscription_with_the_plan_snapshot(): void
    {
        $trainee = $this->createTrainee();
        $plan = $this->makePlan('trainee', ['price_minor' => 65000, 'duration_unit' => 'months', 'duration_value' => 3]);
        [$plain, $code] = $this->issueCode($trainee, $plan);

        // Later plan edits or deactivation must not change what was paid for.
        $plan->price_minor = 99900;
        $plan->name = 'Renamed';
        $plan->is_active = false;
        $plan->save();

        $this->redeem($trainee, $plain)
            ->assertCreated()
            ->assertJsonPath('data.source', 'activation_code')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.price_minor', 65000)
            ->assertJsonPath('data.duration_value', 3);

        $subscription = Subscription::query()->where('user_id', $trainee->id)->sole();
        $this->assertSame($code->payment_id, $subscription->payment_id);
        $this->assertNotSame('Renamed', $subscription->plan_name);
        $this->assertSame($subscription->id, $code->fresh()->redeemed_subscription_id);
        $this->assertNotNull($code->fresh()->redeemed_at);
        $this->assertTrue(AuditLog::query()->where('action', 'activation_code.redeemed')->exists());
        $this->assertStringNotContainsString($plain, json_encode(AuditLog::query()->get()->toArray()));
    }

    public function test_code_can_be_typed_loosely(): void
    {
        $trainee = $this->createTrainee();
        [$plain] = $this->issueCode($trainee);

        $this->redeem($trainee, ' '.strtolower(str_replace('-', ' ', $plain)).' ')->assertCreated();
    }

    public function test_the_generic_invalid_code_message_is_arabic_for_accept_language_ar(): void
    {
        $trainee = $this->createTrainee();
        Sanctum::actingAs($trainee);

        $response = $this->withHeader('Accept-Language', 'ar')->postJson('/api/v1/activation-codes/redeem', ['code' => 'OMR-0000-0000-0000-0000-0000-0000-00']);

        $response->assertStatus(422);
        $this->assertSame('رمز التفعيل غير صالح أو منتهي الصلاحية.', $response->json('errors.code.0'));
        $this->assertNotSame(ActivationCodeService::INVALID_MESSAGE, $response->json('errors.code.0'));
    }

    public function test_every_failure_returns_the_same_generic_422(): void
    {
        $trainee = $this->createTrainee();
        $other = $this->createTrainee();
        $coach = $this->createCoach();
        $messages = [];

        // Reuse.
        [$used] = $this->issueCode($trainee);
        $this->redeem($trainee, $used)->assertCreated();
        $messages['reuse'] = $this->redeem($trainee, $used);

        // Wrong user.
        [$mine] = $this->issueCode($trainee);
        $messages['wrong_user'] = $this->redeem($other, $mine);

        // Expired.
        [$old, $oldRow] = $this->issueCode($this->createTrainee());
        $oldRow->expires_at = now()->subMinute();
        $oldRow->save();
        $messages['expired'] = $this->redeem(User::query()->findOrFail($oldRow->user_id), $old);

        // Revoked.
        [$revoked, $revokedRow] = $this->issueCode($this->createTrainee());
        $revokedRow->revoked_at = now();
        $revokedRow->revoked_by = $this->admin->id;
        $revokedRow->revoke_reason = 'test';
        $revokedRow->save();
        $messages['revoked'] = $this->redeem(User::query()->findOrFail($revokedRow->user_id), $revoked);

        // Coach, unknown and malformed codes.
        [$forCoach] = $this->issueCode($this->createTrainee());
        $messages['coach'] = $this->redeem($coach, $forCoach);
        $messages['unknown'] = $this->redeem($trainee, 'OMR-0000-0000-0000-0000-0000-0000-00');
        $messages['malformed'] = $this->redeem($trainee, 'not a code');

        foreach ($messages as $name => $response) {
            $response->assertStatus(422);
            $this->assertSame(ActivationCodeService::INVALID_MESSAGE, $response->json('errors.code.0'), $name);
        }

        $this->assertCount(1, array_unique(array_map(fn ($r) => $r->getContent(), $messages)));
        $this->assertSame(0, Subscription::query()->where('user_id', $coach->id)->count());
        $this->assertSame(1, Subscription::query()->where('user_id', $trainee->id)->count());
    }

    public function test_code_expires_30_days_after_issue(): void
    {
        $trainee = $this->createTrainee();
        [$plain] = $this->issueCode($trainee);

        $this->travel(31)->days();
        $this->redeem($trainee, $plain)->assertStatus(422);
    }

    public function test_code_is_valid_just_before_expiry(): void
    {
        $trainee = $this->createTrainee();
        [$plain] = $this->issueCode($trainee);

        $this->travel(29)->days();
        $this->redeem($trainee, $plain)->assertCreated();
    }

    public function test_redemption_stacks_after_an_active_subscription_and_expired_users_can_renew(): void
    {
        $trainee = $this->createTrainee();
        $active = $this->giveSubscription($trainee, 'active', null, 10);
        [$plain] = $this->issueCode($trainee);

        $this->redeem($trainee, $plain)->assertCreated()->assertJsonPath('data.status', 'scheduled');
        $new = Subscription::query()->where('source', 'activation_code')->sole();
        $this->assertEquals($active->ends_at->timestamp, $new->starts_at->timestamp);

        $expired = $this->createTrainee();
        $this->giveSubscription($expired, 'expired');
        [$plain2] = $this->issueCode($expired);
        $this->redeem($expired, $plain2)->assertCreated()->assertJsonPath('data.status', SubscriptionStatus::ACTIVE->value);
    }

    public function test_concurrent_style_second_redemption_is_rejected_and_creates_no_second_subscription(): void
    {
        $trainee = $this->createTrainee();
        [$plain] = $this->issueCode($trainee);

        $this->redeem($trainee, $plain)->assertCreated();
        $this->redeem($trainee, $plain)->assertStatus(422);
        $this->redeem($trainee, $plain)->assertStatus(422);

        $this->assertSame(1, Subscription::query()->where('user_id', $trainee->id)->count());
    }

    public function test_redemption_is_rate_limited_per_user(): void
    {
        $trainee = $this->createTrainee();

        for ($i = 0; $i < 5; $i++) {
            $this->redeem($trainee, 'OMR-0000-0000-0000-0000-0000-0000-00')->assertStatus(422);
        }

        $this->redeem($trainee, 'OMR-0000-0000-0000-0000-0000-0000-00')->assertStatus(429);
    }

    public function test_revoke_and_reissue_flow(): void
    {
        $trainee = $this->createTrainee();
        [$plain, $code] = $this->issueCode($trainee);

        Sanctum::actingAs($this->admin);
        $this->postJson("/api/v1/admin/activation-codes/{$code->id}/reissue", [])->assertStatus(422);
        $response = $this->postJson("/api/v1/admin/activation-codes/{$code->id}/reissue", ['reason' => 'Trainee lost the code'])
            ->assertCreated()
            ->assertHeader('Cache-Control', 'no-store, private');
        $newPlain = $response->json('data.code');

        $this->assertNotSame($plain, $newPlain);
        $this->assertSame('revoked', $code->fresh()->status());
        $this->assertSame($response->json('data.id'), $code->fresh()->replaced_by_id);
        $this->assertSame(1, ActivationCode::query()->whereNull('revoked_at')->where('payment_id', $code->payment_id)->count());

        // Cannot replace the same code twice.
        $this->postJson("/api/v1/admin/activation-codes/{$code->id}/reissue", ['reason' => 'again'])->assertStatus(422);

        $this->redeem($trainee, $plain)->assertStatus(422);
        $this->redeem($trainee, $newPlain)->assertCreated();

        // A redeemed code cannot be revoked or reissued.
        Sanctum::actingAs($this->admin);
        $replacementId = $response->json('data.id');
        $this->postJson("/api/v1/admin/activation-codes/{$replacementId}/revoke", ['reason' => 'late'])->assertStatus(422);
        $this->postJson("/api/v1/admin/activation-codes/{$replacementId}/reissue", ['reason' => 'late'])->assertStatus(422);

        $this->assertTrue(AuditLog::query()->where('action', 'activation_code.reissued')->exists());
        $this->assertStringNotContainsString($newPlain, json_encode(AuditLog::query()->get()->toArray()));
    }

    public function test_revoke_requires_a_reason_and_listing_never_exposes_the_code(): void
    {
        $trainee = $this->createTrainee();
        [$plain, $code] = $this->issueCode($trainee);

        Sanctum::actingAs($this->admin);
        $this->postJson("/api/v1/admin/activation-codes/{$code->id}/revoke", [])->assertStatus(422);
        $this->postJson("/api/v1/admin/activation-codes/{$code->id}/revoke", ['reason' => 'Fraud suspected'])
            ->assertOk()->assertJsonPath('data.status', 'revoked');

        $list = $this->getJson('/api/v1/admin/activation-codes')->assertOk();
        $this->assertStringNotContainsString($plain, $list->getContent());
        $this->assertStringNotContainsString('code_hash', $list->getContent());
        $this->assertSame($code->prefix, $list->json('data.0.prefix'));

        Sanctum::actingAs($trainee);
        $this->getJson('/api/v1/admin/activation-codes')->assertForbidden();
        $this->postJson("/api/v1/admin/activation-codes/{$code->id}/revoke", ['reason' => 'x y z'])->assertForbidden();
    }

    public function test_code_does_not_reduce_what_was_paid_and_stays_tied_to_its_payment(): void
    {
        $trainee = $this->createTrainee();
        [, $code] = $this->issueCode($trainee);
        $payment = Payment::query()->findOrFail($code->payment_id);

        $this->assertSame($trainee->id, $code->user_id);
        $this->assertSame($payment->plan_id, $code->plan_id);
        $this->assertSame('approved', $payment->status->value);
    }
}
