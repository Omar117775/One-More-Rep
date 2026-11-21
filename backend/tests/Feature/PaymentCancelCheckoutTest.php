<?php

namespace Tests\Feature;

use App\Enums\Enums\PaymentStatus;
use App\Models\AuditLog;
use App\Models\DiscountVoucher;
use App\Models\DiscountVoucherRedemption;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesActivationData;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;
use Tests\Concerns\FakesPaymob;
use Tests\Concerns\PaymobPaymentFlows;

/** PM-08: an abandoned checkout can be canceled by its owner; its voucher is released and deletion is unblocked. */
class PaymentCancelCheckoutTest extends FeatureTestCase
{
    use CreatesActivationData;
    use CreatesTrainingData;
    use CreatesUsers;
    use FakesPaymob;
    use PaymobPaymentFlows;

    protected bool $autoSubscribe = false;

    private User $admin;

    private SubscriptionPlan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->createSuperAdmin();
        $this->plan = $this->makePlan('trainee', ['price_minor' => 50000, 'created_by' => $this->admin->id]);
        $this->configurePaymob();
        $this->fakePaymobIntentions();
    }

    private function voucher(): DiscountVoucher
    {
        $voucher = new DiscountVoucher;
        $voucher->code = 'SAVE20';
        $voucher->percent_bp = 2000;
        $voucher->max_redemptions = 1;
        $voucher->redeemed_count = 0;
        $voucher->is_active = true;
        $voucher->created_by = $this->admin->id;
        $voucher->save();

        return $voucher;
    }

    public function test_the_owner_cancels_a_pending_checkout_releasing_the_voucher_and_unblocking_account_deletion(): void
    {
        $voucher = $this->voucher();
        $trainee = $this->unactivatedTrainee(['password' => 'Password123!']);
        $payment = $this->checkoutFor($trainee, $this->plan, ['voucher_code' => 'SAVE20']);
        $this->assertSame(1, $voucher->fresh()->redeemed_count);

        Sanctum::actingAs($trainee);
        $this->postJson('/api/v1/auth/account/delete', ['password' => 'Password123!', 'confirm' => true])->assertStatus(409)->assertJsonPath('code', 'account_deletion_blocked_pending_payment');

        $this->postJson("/api/v1/payments/{$payment->id}/cancel")->assertOk()
            ->assertJsonPath('data.status', 'canceled')
            ->assertJsonPath('data.checkout_url', null);

        $payment->refresh();
        $this->assertSame(PaymentStatus::CANCELED, $payment->status);
        $this->assertNull($payment->checkout_url);
        $this->assertSame('canceled_by_user', $payment->failure_reason);
        $this->assertSame(0, $voucher->fresh()->redeemed_count);
        $this->assertSame(DiscountVoucherRedemption::RELEASED, DiscountVoucherRedemption::query()->where('payment_id', $payment->id)->value('status'));
        $this->assertSame(1, AuditLog::query()->where('action', 'payment.canceled')->count());

        // The slot is reusable by a new checkout, and deletion is no longer blocked by this payment.
        $this->checkoutFor($trainee, $this->plan, ['voucher_code' => 'SAVE20'])->refresh();
    }

    public function test_a_canceled_payment_no_longer_blocks_account_deletion(): void
    {
        $trainee = $this->unactivatedTrainee(['password' => 'Password123!']);
        $payment = $this->checkoutFor($trainee, $this->plan);

        $this->postJson("/api/v1/payments/{$payment->id}/cancel")->assertOk();
        $this->postJson('/api/v1/auth/account/delete', ['password' => 'Password123!', 'confirm' => true])->assertOk();
    }

    public function test_other_users_cannot_cancel_it_and_final_payments_are_not_cancelable(): void
    {
        $owner = $this->unactivatedTrainee();
        $payment = $this->checkoutFor($owner, $this->plan);

        foreach ([$this->createTrainee(), $this->createCoach()] as $other) {
            Sanctum::actingAs($other);
            $this->postJson("/api/v1/payments/{$payment->id}/cancel")->assertNotFound();
        }

        $this->assertSame(PaymentStatus::PENDING, $payment->fresh()->status);

        // Paid: final, 409.
        $this->postPaymobWebhook($this->paymobPayload($payment))->assertOk()->assertJsonPath('outcome', 'applied');
        Sanctum::actingAs($owner->refresh());
        $this->postJson("/api/v1/payments/{$payment->id}/cancel")->assertStatus(409)->assertJsonPath('code', 'payment_not_cancelable');
        $this->assertSame(PaymentStatus::PAID, $payment->fresh()->status);
        $this->assertSame(1, Subscription::query()->where('user_id', $owner->id)->count());

        // Canceling twice is a 409 as well.
        $second = $this->checkoutFor($this->unactivatedTrainee(), $this->plan);
        $this->postJson("/api/v1/payments/{$second->id}/cancel")->assertOk();
        $this->postJson("/api/v1/payments/{$second->id}/cancel")->assertStatus(409);
    }

    public function test_a_payment_after_cancel_is_never_delivered_and_is_flagged(): void
    {
        $trainee = $this->unactivatedTrainee();
        $payment = $this->checkoutFor($trainee, $this->plan);
        $this->postJson("/api/v1/payments/{$payment->id}/cancel")->assertOk();

        $this->postPaymobWebhook($this->paymobPayload($payment))->assertOk()->assertJsonPath('outcome', 'ignored');

        $this->assertSame(PaymentStatus::CANCELED, $payment->fresh()->status);
        $this->assertSame(0, Subscription::query()->count());
        $this->assertSame(1, AuditLog::query()->where('action', 'payment.gateway_late_success')->count());
    }

    public function test_a_coach_cancels_a_pending_checkout_from_the_web_dashboard(): void
    {
        $coach = $this->createCoach();
        $coachPlan = $this->makePlan('coach', ['created_by' => $this->admin->id, 'price_minor' => 100000]);
        $payment = $this->checkoutFor($coach, $coachPlan);

        $this->actingAs($coach)->get('/coach/subscription')->assertOk()->assertSee('Cancel checkout');

        $this->actingAs($coach)->post("/coach/subscription/checkout/{$payment->id}/cancel")->assertRedirect('/coach/subscription');
        $this->assertSame(PaymentStatus::CANCELED, $payment->fresh()->status);

        $other = $this->createCoach();
        $again = $this->checkoutFor($other, $coachPlan);
        $this->actingAs($coach)->post("/coach/subscription/checkout/{$again->id}/cancel")->assertNotFound();
        $this->assertSame(PaymentStatus::PENDING, $again->fresh()->status);
    }
}
