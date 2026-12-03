<?php

namespace Tests\Feature;

use App\Enums\Enums\SubscriptionStatus;
use App\Models\AuditLog;
use App\Models\DiscountVoucher;
use App\Models\Payment;
use App\Models\PaymentRefund;
use App\Models\Receipt;
use App\Models\ServiceEntitlement;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Payments\RefundService;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesActivationData;
use Tests\Concerns\CreatesPayments;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;
use Tests\Concerns\FakesPaymentGateway;
use Tests\Support\FakePaymentGateway;

/**
 * Refunds and voids (super admin only). With the mock gateway a refund is confirmed by the gateway at once; with a
 * gateway that only accepts it stays pending until RefundService::confirm(). Receipts are never touched.
 */
class PaymentRefundTest extends FeatureTestCase
{
    use CreatesActivationData;
    use CreatesPayments;
    use CreatesTrainingData;
    use CreatesUsers;
    use FakesPaymentGateway;

    protected bool $autoSubscribe = false;

    private User $admin;

    private SubscriptionPlan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->createSuperAdmin();
        $this->plan = $this->makePlan('trainee', ['price_minor' => 50000, 'created_by' => $this->admin->id]);
        $this->useMockGateway();
    }

    private function refund(Payment $payment, array $body = [], ?User $as = null)
    {
        Sanctum::actingAs($as ?? $this->admin);

        return $this->postJson("/api/v1/admin/payments/{$payment->id}/refunds", $body + ['amount' => '500.00', 'reason' => 'Customer asked for a refund']);
    }

    private function paid(?User $trainee = null, ?SubscriptionPlan $plan = null, array $extra = []): Payment
    {
        return $this->paidMockCheckout($trainee ?? $this->unactivatedTrainee(), $plan ?? $this->plan, $extra);
    }

    public function test_a_mock_full_refund_is_confirmed_at_once_cancels_access_and_leaves_the_receipt_untouched(): void
    {
        $payment = $this->paid();
        $receiptTotal = Receipt::query()->where('payment_id', $payment->id)->value('total_minor');

        $this->refund($payment)->assertCreated()
            ->assertJsonPath('data.status', 'succeeded')
            ->assertJsonPath('data.kind', 'refund')
            ->assertJsonPath('data.amount_minor', 50000);

        $refund = PaymentRefund::query()->sole();
        $this->assertNotNull($refund->confirmed_at);
        $this->assertStringStartsWith('mock_refund_', $refund->gateway_refund_transaction_id);

        $payment->refresh();
        $this->assertSame(50000, $payment->refunded_minor);
        $this->assertSame('full', $payment->refund_status);

        $subscription = Subscription::query()->where('payment_id', $payment->id)->sole();
        $this->assertSame(SubscriptionStatus::CANCELED, $subscription->status);
        $this->assertSame('refunded', $subscription->cancel_reason);

        $this->assertSame($receiptTotal, Receipt::query()->where('payment_id', $payment->id)->value('total_minor'));
        $this->assertDatabaseCount('receipt_voids', 0);

        foreach (['payment.refund_requested', 'payment.refund_confirmed'] as $action) {
            $this->assertSame(1, AuditLog::query()->where('action', $action)->count(), $action);
        }
    }

    public function test_a_mock_partial_refund_keeps_the_subscription_and_a_second_refund_completes_it(): void
    {
        $payment = $this->paid();

        $this->refund($payment, ['amount' => '150.00'])->assertCreated()->assertJsonPath('data.status', 'succeeded');

        $payment->refresh();
        $this->assertSame(15000, $payment->refunded_minor);
        $this->assertSame('partial', $payment->refund_status);
        $this->assertSame(SubscriptionStatus::ACTIVE, Subscription::query()->where('payment_id', $payment->id)->sole()->status);

        $this->refund($payment, ['amount' => '350.00'])->assertCreated();
        $this->assertSame('full', $payment->fresh()->refund_status);
        $this->assertSame(SubscriptionStatus::CANCELED, Subscription::query()->where('payment_id', $payment->id)->sole()->status);
    }

    public function test_a_full_refund_of_a_service_purchase_revokes_the_entitlement(): void
    {
        $trainee = $this->unactivatedTrainee();
        $relationship = $this->liveRelationship($this->createCoach(), $trainee);
        $service = $this->servicePlan('workout', ['created_by' => $this->admin->id, 'price_minor' => 80000]);
        $payment = $this->paid($trainee, $service, ['relationship_id' => $relationship->id, 'service' => 'workout']);

        $this->refund($payment, ['amount' => '800.00'])->assertCreated();

        $entitlement = ServiceEntitlement::query()->where('payment_id', $payment->id)->sole();
        $this->assertNotNull($entitlement->revoked_at);
        $this->assertSame('refunded', $entitlement->revoke_reason);
        $this->assertSame('full', $payment->fresh()->refund_status);
    }

    public function test_a_mock_void_reverses_the_whole_payment(): void
    {
        $payment = $this->paid();

        $this->refund($payment, ['kind' => 'void', 'amount' => '1.00'])->assertCreated()
            ->assertJsonPath('data.kind', 'void')
            ->assertJsonPath('data.status', 'succeeded')
            ->assertJsonPath('data.amount_minor', 50000);

        $this->assertSame('full', $payment->fresh()->refund_status);
        $this->assertSame(SubscriptionStatus::CANCELED, Subscription::query()->where('payment_id', $payment->id)->sole()->status);
    }

    public function test_the_same_idempotency_key_is_a_replay_and_the_sum_of_refunds_never_exceeds_the_payment(): void
    {
        $payment = $this->paid();
        $key = (string) Str::uuid();

        $first = $this->refund($payment, ['amount' => '100.00', 'idempotency_key' => $key])->assertCreated()->json('data.id');
        $this->refund($payment, ['amount' => '100.00', 'idempotency_key' => $key])->assertCreated()->assertJsonPath('data.id', $first);
        $this->assertSame(1, PaymentRefund::query()->count());

        $this->refund($payment, ['amount' => '100.00', 'idempotency_key' => (string) Str::uuid()])->assertCreated();
        $this->refund($payment, ['amount' => '400.00'])->assertStatus(422)->assertJsonPath('code', 'refund_amount_exceeds_remaining');
        $this->refund($payment, ['amount' => '300.00'])->assertCreated();
        $this->refund($payment, ['amount' => '0.01'])->assertStatus(422);

        $this->assertSame(50000, $payment->fresh()->refunded_minor);
    }

    public function test_only_a_super_admin_may_refund(): void
    {
        $trainee = $this->unactivatedTrainee();
        $payment = $this->paid($trainee);

        foreach ([$trainee, $this->createCoach(), $this->createTrainee()] as $user) {
            $this->refund($payment, [], $user)->assertForbidden();
            Sanctum::actingAs($user);
            $this->getJson("/api/v1/admin/payments/{$payment->id}/refunds")->assertForbidden();
        }

        $this->assertSame(0, PaymentRefund::query()->count());
    }

    public function test_zero_value_pending_and_legacy_manual_payments_cannot_be_refunded(): void
    {
        $voucher = new DiscountVoucher;
        $voucher->code = 'FREE100';
        $voucher->percent_bp = 10000;
        $voucher->max_redemptions = 1;
        $voucher->redeemed_count = 0;
        $voucher->is_active = true;
        $voucher->created_by = $this->admin->id;
        $voucher->save();

        $zero = $this->checkoutFor($this->unactivatedTrainee(), $this->plan, ['voucher_code' => 'FREE100']);
        $this->assertSame('fully_discounted', $zero->status->value);
        $this->refund($zero)->assertStatus(422)->assertJsonPath('code', 'payment_not_refundable');

        $legacyId = $this->submitPayment($this->createTrainee(), $this->plan)->assertCreated()->json('data.id');
        $this->refund(Payment::query()->findOrFail($legacyId))->assertStatus(422)->assertJsonPath('code', 'payment_not_refundable');

        $pending = $this->checkoutFor($this->unactivatedTrainee(), $this->plan);
        $this->refund($pending)->assertStatus(422)->assertJsonPath('code', 'payment_not_refundable');

        $this->assertSame(0, PaymentRefund::query()->count());
    }

    public function test_refunds_answer_503_when_no_gateway_is_bound_and_a_payment_of_another_gateway_is_not_refundable(): void
    {
        $payment = $this->paid();

        $this->useFakeGateway();
        $this->refund($payment)->assertStatus(422)->assertJsonPath('code', 'payment_not_refundable');

        $this->useUnavailableGateway();
        $this->refund($payment)->assertStatus(503)->assertJsonPath('code', 'payments_unavailable');

        $this->assertSame(0, PaymentRefund::query()->count());
    }

    public function test_a_gateway_that_only_accepts_keeps_the_refund_pending_until_it_is_confirmed_once(): void
    {
        $payment = $this->paid();
        $payment->gateway = 'fake';
        $payment->save();

        $this->useFakeGateway();
        FakePaymentGateway::$refundMode = 'pending';

        $refundId = $this->refund($payment)->assertCreated()->assertJsonPath('data.status', 'pending')->json('data.id');
        $this->assertSame(0, $payment->fresh()->refunded_minor);
        $this->assertSame(SubscriptionStatus::ACTIVE, Subscription::query()->where('payment_id', $payment->id)->sole()->status);

        $service = app(RefundService::class);
        $service->confirm(PaymentRefund::query()->findOrFail($refundId));
        $service->confirm(PaymentRefund::query()->findOrFail($refundId));

        $this->assertSame('succeeded', PaymentRefund::query()->findOrFail($refundId)->status);
        $this->assertSame(50000, $payment->fresh()->refunded_minor);
        $this->assertSame(1, AuditLog::query()->where('action', 'payment.refund_confirmed')->count());
    }

    public function test_a_gateway_refusal_fails_the_refund_and_changes_nothing(): void
    {
        $payment = $this->paid();
        $payment->gateway = 'fake';
        $payment->save();

        $this->useFakeGateway();

        $this->refund($payment)->assertStatus(502)->assertJsonPath('code', 'gateway_error');

        $refund = PaymentRefund::query()->sole();
        $this->assertSame('failed', $refund->status);
        $this->assertSame('provider_refused', $refund->failure_reason);
        $this->assertSame(0, $payment->fresh()->refunded_minor);
        $this->assertSame(SubscriptionStatus::ACTIVE, Subscription::query()->where('payment_id', $payment->id)->sole()->status);

        // The amount is free again. A non-mock gateway that claims a synchronous confirmation is NOT trusted: the
        // refund waits (pending) for that provider's verified confirmation.
        FakePaymentGateway::$refundMode = 'confirmed';
        $this->refund($payment)->assertCreated()->assertJsonPath('data.status', 'pending');
        $this->assertSame(0, $payment->fresh()->refunded_minor);
    }

    public function test_refunds_are_listed_on_the_payment_and_receipt_and_the_reason_is_admin_only(): void
    {
        $trainee = $this->unactivatedTrainee();
        $payment = $this->paid($trainee);
        $this->refund($payment, ['amount' => '100.00', 'reason' => 'Goodwill gesture'])->assertCreated();
        $receiptId = Receipt::query()->where('payment_id', $payment->id)->value('id');

        Sanctum::actingAs($trainee->refresh());
        $own = $this->getJson("/api/v1/payments/{$payment->id}")->assertOk()
            ->assertJsonPath('data.refund_status', 'partial')
            ->assertJsonPath('data.refunded_minor', 10000)
            ->assertJsonPath('data.refunds.0.status', 'succeeded')
            ->assertJsonPath('data.refunds.0.amount_minor', 10000);
        $this->assertArrayNotHasKey('reason', $own->json('data.refunds.0'));
        $this->getJson("/api/v1/receipts/{$receiptId}")->assertOk()
            ->assertJsonPath('data.refund_status', 'partial')
            ->assertJsonPath('data.total_minor', 50000);

        Sanctum::actingAs($this->admin);
        $this->getJson("/api/v1/admin/payments/{$payment->id}/refunds")->assertOk()->assertJsonPath('data.0.reason', 'Goodwill gesture');
    }

    public function test_the_admin_payment_page_offers_a_refund_for_a_paid_online_payment_only(): void
    {
        $payment = $this->paid();

        $this->actingAs($this->admin)->get("/admin/payments/{$payment->id}")->assertOk()
            ->assertSee('Refund or void')->assertSee('name="reason"', false)->assertSee('Test payment');

        $this->actingAs($this->admin)->post("/admin/payments/{$payment->id}/refunds", ['amount' => '100.00', 'reason' => 'Web refund', 'idempotency_key' => (string) Str::uuid()])
            ->assertRedirect("/admin/payments/{$payment->id}");
        $this->assertSame('succeeded', PaymentRefund::query()->sole()->status);

        $this->actingAs($this->admin)->get("/admin/payments/{$payment->id}")->assertOk()->assertSee('Refunds and voids')->assertSee('Web refund');

        $this->actingAs($this->createCoach())->post("/admin/payments/{$payment->id}/refunds", ['amount' => '100.00', 'reason' => 'x y z'])->assertForbidden();
    }

    public function test_a_double_submitted_web_refund_creates_one_refund(): void
    {
        $payment = $this->paid();
        $body = ['amount' => '100.00', 'reason' => 'Double click', 'idempotency_key' => (string) Str::uuid()];

        $this->actingAs($this->admin)->post("/admin/payments/{$payment->id}/refunds", $body)->assertRedirect();
        $this->actingAs($this->admin)->post("/admin/payments/{$payment->id}/refunds", $body)->assertRedirect();

        $this->assertSame(1, PaymentRefund::query()->count());
        $this->assertSame(10000, $payment->fresh()->refunded_minor);
    }

    public function test_a_stuck_refund_can_be_resolved_as_failed_after_the_grace_period_and_its_amount_is_freed(): void
    {
        $payment = $this->paid();
        $payment->gateway = 'fake';
        $payment->save();
        $this->useFakeGateway();
        FakePaymentGateway::$refundMode = 'pending';

        $refundId = $this->refund($payment)->assertCreated()->json('data.id');
        // Pretend the provider never answered: no provider id and no accepted flag.
        $refund = PaymentRefund::query()->findOrFail($refundId);
        $refund->gateway_refund_transaction_id = null;
        $refund->provider_response = ['ambiguous' => true];
        $refund->save();

        Sanctum::actingAs($this->admin);
        $url = "/api/v1/admin/payments/{$payment->id}/refunds/{$refundId}/resolve";
        $this->postJson($url, ['reason' => 'Checked the provider'])->assertStatus(422)->assertJsonPath('code', 'refund_resolve_too_early');
        $this->refund($payment)->assertStatus(422);

        $this->travel(20)->minutes();
        Sanctum::actingAs($this->createCoach());
        $this->postJson($url, ['reason' => 'Checked the provider'])->assertForbidden();

        Sanctum::actingAs($this->admin);
        $this->postJson($url, [])->assertStatus(422);
        $this->postJson($url, ['reason' => 'Checked the provider'])->assertOk()->assertJsonPath('data.status', 'failed')->assertJsonPath('data.failure_reason', 'resolved_by_admin');
        $this->postJson($url, ['reason' => 'Checked the provider'])->assertStatus(409)->assertJsonPath('code', 'refund_not_resolvable');

        $this->assertSame(0, $payment->fresh()->refunded_minor);
        $this->assertSame(1, AuditLog::query()->where('action', 'payment.refund_failed')->where('metadata->reason', 'resolved_by_admin')->count());

        FakePaymentGateway::$refundMode = 'confirmed';
        $this->refund($payment)->assertCreated();
    }

    public function test_an_accepted_refund_cannot_be_resolved_before_the_long_grace_period(): void
    {
        $payment = $this->paid();
        $payment->gateway = 'fake';
        $payment->save();
        $this->useFakeGateway();
        FakePaymentGateway::$refundMode = 'pending';

        $refundId = $this->refund($payment)->assertCreated()->json('data.id');
        $this->travel(2)->hours();

        $this->postJson("/api/v1/admin/payments/{$payment->id}/refunds/{$refundId}/resolve", ['reason' => 'Checked the provider'])
            ->assertStatus(409)->assertJsonPath('code', 'refund_not_resolvable');

        $this->travel(80)->hours();
        $this->postJson("/api/v1/admin/payments/{$payment->id}/refunds/{$refundId}/resolve", ['reason' => 'Checked the provider'])->assertOk();
    }

    public function test_the_web_resolve_action_requires_a_reason_and_a_super_admin(): void
    {
        $payment = $this->paid();
        $payment->gateway = 'fake';
        $payment->save();
        $this->useFakeGateway();
        FakePaymentGateway::$refundMode = 'pending';
        $refundId = $this->refund($payment)->assertCreated()->json('data.id');
        PaymentRefund::query()->whereKey($refundId)->update(['gateway_refund_transaction_id' => null, 'provider_response' => json_encode(['ambiguous' => true])]);
        $this->travel(20)->minutes();

        $this->actingAs($this->admin)->get("/admin/payments/{$payment->id}")->assertOk()->assertSee('Resolve as failed');

        $url = "/admin/payments/{$payment->id}/refunds/{$refundId}/resolve";
        $this->actingAs($this->admin)->post($url, [])->assertSessionHasErrors('reason');
        $this->actingAs($this->createCoach())->post($url, ['reason' => 'No access here'])->assertForbidden();
        $this->actingAs($this->admin)->post($url, ['reason' => 'Provider shows nothing'])->assertRedirect();
        $this->assertSame('failed', PaymentRefund::query()->findOrFail($refundId)->status);
    }

    public function test_a_full_refund_still_cancels_access_when_the_requesting_admin_row_is_missing(): void
    {
        $payment = $this->paid();
        $payment->gateway = 'fake';
        $payment->save();
        $this->useFakeGateway();
        FakePaymentGateway::$refundMode = 'pending';

        $refundId = $this->refund($payment)->assertCreated()->json('data.id');
        PaymentRefund::query()->whereKey($refundId)->update(['requested_by' => 999999]);

        app(RefundService::class)->confirm(PaymentRefund::query()->findOrFail($refundId));

        $this->assertSame(SubscriptionStatus::CANCELED, Subscription::query()->where('payment_id', $payment->id)->sole()->status);
    }

    /** E2E 2026-12-03: an over-refund on the dashboard was explained only in the page banner, never under the amount field. */
    public function test_dashboard_amount_errors_are_shown_under_the_amount_field_and_nothing_is_refunded(): void
    {
        $payment = $this->paid();

        foreach (['900.00', '0'] as $amount) {
            $html = $this->actingAs($this->admin)->from("/admin/payments/{$payment->id}")->followingRedirects()
                ->post("/admin/payments/{$payment->id}/refunds", ['kind' => 'refund', 'amount' => $amount, 'reason' => 'QA over-refund', 'idempotency_key' => (string) Str::uuid()])
                ->assertOk()->getContent();

            $this->assertStringContainsString('id="f-refund-amount-error"', $html, $amount);
            $this->assertMatchesRegularExpression('/name="amount"[^>]*value="'.preg_quote($amount, '/').'"|value="'.preg_quote($amount, '/').'"[^>]*name="amount"/s', $html, $amount);
        }

        $this->assertSame(0, PaymentRefund::query()->where('payment_id', $payment->id)->count());
        $this->assertSame('paid', $payment->fresh()->status->value);
    }

    public function test_a_rerendered_refund_form_never_reuses_the_submitted_idempotency_key(): void
    {
        $payment = $this->paid();
        $key = (string) Str::uuid();

        $html = $this->actingAs($this->admin)->from("/admin/payments/{$payment->id}")->followingRedirects()
            ->post("/admin/payments/{$payment->id}/refunds", ['kind' => 'refund', 'amount' => '900.00', 'reason' => 'QA over-refund', 'idempotency_key' => $key])
            ->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/name="idempotency_key" value="[0-9a-f-]{36}"/', $html);
        $this->assertStringNotContainsString($key, $html);
    }

    public function test_a_refused_void_is_reported_in_the_banner_not_under_the_amount_field(): void
    {
        $payment = $this->paid();
        $this->refund($payment, ['amount' => '100.00'])->assertCreated();

        $response = $this->actingAs($this->admin)->from("/admin/payments/{$payment->id}")
            ->post("/admin/payments/{$payment->id}/refunds", ['kind' => 'void', 'reason' => 'QA void after refund', 'idempotency_key' => (string) Str::uuid()]);

        $response->assertSessionHas('error')->assertSessionDoesntHaveErrors('amount');
    }

    /** E2E 2026-12-03: the Arabic payment page said "(partial)" in English after a partial refund. */
    public function test_the_refund_summary_names_the_refund_state_in_arabic(): void
    {
        $payment = $this->paid();
        $this->refund($payment, ['amount' => '100.00'])->assertCreated();

        $html = $this->actingAs($this->admin)->withUnencryptedCookie('omr_locale', 'ar')->get("/admin/payments/{$payment->id}")->assertOk()->getContent();

        $this->assertStringContainsString('(جزئي)', $html);
        $this->assertStringNotContainsString('(partial)', $html);
    }
}
