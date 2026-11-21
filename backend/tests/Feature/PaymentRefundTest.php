<?php

namespace Tests\Feature;

use App\Enums\Enums\SubscriptionStatus;
use App\Models\AuditLog;
use App\Models\DiscountVoucher;
use App\Models\Payment;
use App\Models\PaymentGatewayEvent;
use App\Models\PaymentRefund;
use App\Models\Receipt;
use App\Models\ServiceEntitlement;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesActivationData;
use Tests\Concerns\CreatesPayments;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;
use Tests\Concerns\FakesPaymob;
use Tests\Concerns\PaymobPaymentFlows;

/** Owner-approved refunds and voids (PM-09): super admin only, confirmed only by a verified provider callback. */
class PaymentRefundTest extends FeatureTestCase
{
    use CreatesActivationData;
    use CreatesPayments;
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
        $this->fakePaymobReversal();
    }

    private function refund(Payment $payment, array $body = [], ?User $as = null)
    {
        Sanctum::actingAs($as ?? $this->admin);

        return $this->postJson("/api/v1/admin/payments/{$payment->id}/refunds", $body + ['amount' => '500.00', 'reason' => 'Customer asked for a refund']);
    }

    private function paid(): Payment
    {
        return $this->paidCheckout($this->unactivatedTrainee(), $this->plan);
    }

    public function test_a_refund_is_pending_until_the_signed_callback_confirms_it_and_a_full_refund_cancels_the_subscription(): void
    {
        // Even a provider answer that claims "refunded" never confirms anything.
        $this->fakePaymobReversal(null, ['is_refunded' => true]);
        $payment = $this->paid();
        $receiptTotal = Receipt::query()->where('payment_id', $payment->id)->value('total_minor');

        $refundId = $this->refund($payment)->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.kind', 'refund')
            ->assertJsonPath('data.amount_minor', 50000)
            ->json('data.id');

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/api/acceptance/void_refund/refund')
            && $r['transaction_id'] === $payment->gateway_transaction_id
            && $r['amount_cents'] === 50000
            && $r->hasHeader('Authorization', 'Token sk_test_secret_value'));

        $payment->refresh();
        $this->assertSame(0, $payment->refunded_minor);
        $this->assertSame('none', $payment->refund_status);
        $this->assertSame(SubscriptionStatus::ACTIVE, Subscription::query()->where('payment_id', $payment->id)->sole()->status);

        $this->postPaymobWebhook($this->reversalPayload($payment, 50000, 810001))->assertOk()->assertJsonPath('outcome', 'applied');

        $refund = PaymentRefund::query()->findOrFail($refundId);
        $this->assertSame('succeeded', $refund->status);
        $this->assertNotNull($refund->confirmed_at);
        $this->assertSame('810001', $refund->gateway_refund_transaction_id);

        $payment->refresh();
        $this->assertSame(50000, $payment->refunded_minor);
        $this->assertSame('full', $payment->refund_status);

        $subscription = Subscription::query()->where('payment_id', $payment->id)->sole();
        $this->assertSame(SubscriptionStatus::CANCELED, $subscription->status);
        $this->assertSame('refunded', $subscription->cancel_reason);

        // The receipt is immutable: same total, not voided.
        $this->assertSame($receiptTotal, Receipt::query()->where('payment_id', $payment->id)->value('total_minor'));
        $this->assertDatabaseCount('receipt_voids', 0);

        foreach (['payment.refund_requested', 'payment.refund_confirmed'] as $action) {
            $this->assertSame(1, AuditLog::query()->where('action', $action)->count(), $action);
        }

        // Replaying the confirmation changes nothing.
        $this->postPaymobWebhook($this->reversalPayload($payment, 50000, 810001))->assertOk()->assertJsonPath('outcome', 'duplicate');
        $this->assertSame(50000, $payment->fresh()->refunded_minor);
    }

    public function test_a_partial_refund_keeps_the_subscription(): void
    {
        $payment = $this->paid();

        $this->refund($payment, ['amount' => '150.00'])->assertCreated();
        $this->postPaymobWebhook($this->reversalPayload($payment, 15000, 810002))->assertOk()->assertJsonPath('outcome', 'applied');

        $payment->refresh();
        $this->assertSame(15000, $payment->refunded_minor);
        $this->assertSame('partial', $payment->refund_status);
        $this->assertSame(SubscriptionStatus::ACTIVE, Subscription::query()->where('payment_id', $payment->id)->sole()->status);
    }

    public function test_a_full_refund_of_a_service_purchase_revokes_the_entitlement(): void
    {
        $trainee = $this->unactivatedTrainee();
        $relationship = $this->liveRelationship($this->createCoach(), $trainee);
        $service = $this->servicePlan('workout', ['created_by' => $this->admin->id, 'price_minor' => 80000]);
        $payment = $this->paidCheckout($trainee, $service, ['relationship_id' => $relationship->id, 'service' => 'workout']);

        $this->refund($payment, ['amount' => '800.00'])->assertCreated();
        $this->postPaymobWebhook($this->reversalPayload($payment, 80000, 810003))->assertOk();

        $entitlement = ServiceEntitlement::query()->where('payment_id', $payment->id)->sole();
        $this->assertNotNull($entitlement->revoked_at);
        $this->assertSame('refunded', $entitlement->revoke_reason);
        $this->assertSame('full', $payment->fresh()->refund_status);
    }

    public function test_a_void_voids_the_whole_payment_and_is_confirmed_by_a_voided_callback(): void
    {
        $payment = $this->paid();

        $this->refund($payment, ['kind' => 'void', 'amount' => null])->assertCreated()->assertJsonPath('data.kind', 'void')->assertJsonPath('data.amount_minor', 50000);

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/api/acceptance/void_refund/void') && $r['transaction_id'] === $payment->gateway_transaction_id && ! isset($r['amount_cents']));

        // A refund-flavoured callback does not confirm a void.
        $this->postPaymobWebhook($this->reversalPayload($payment, 50000, 810004, 'refund'))->assertOk()->assertJsonPath('outcome', 'ignored');
        $this->assertSame(0, $payment->fresh()->refunded_minor);

        $this->postPaymobWebhook($this->reversalPayload($payment, 50000, 810005, 'void'))->assertOk()->assertJsonPath('outcome', 'applied');
        $this->assertSame('full', $payment->fresh()->refund_status);
        $this->assertSame('succeeded', PaymentRefund::query()->sole()->status);
    }

    public function test_a_provider_refusal_fails_the_refund_and_changes_nothing(): void
    {
        $payment = $this->paid();
        $this->reversalResponder = fn () => Http::response(['message' => 'nope'], 400);

        $this->refund($payment)->assertStatus(502)->assertJsonPath('code', 'gateway_error');

        $refund = PaymentRefund::query()->sole();
        $this->assertSame('failed', $refund->status);
        $this->assertSame('provider_refused', $refund->failure_reason);
        $this->assertSame(0, $payment->fresh()->refunded_minor);
        $this->assertSame('none', $payment->fresh()->refund_status);
        $this->assertSame(SubscriptionStatus::ACTIVE, Subscription::query()->where('payment_id', $payment->id)->sole()->status);
        $this->assertSame(1, AuditLog::query()->where('action', 'payment.refund_provider_error')->count());

        // The amount is free again: a retry works.
        $this->fakePaymobReversal();
        $this->refund($payment)->assertCreated()->assertJsonPath('data.status', 'pending');
    }

    public function test_an_unreachable_provider_keeps_the_amount_reserved_instead_of_failing(): void
    {
        $payment = $this->paid();
        $this->reversalResponder = fn () => throw new ConnectionException('timeout');

        $this->refund($payment)->assertCreated()->assertJsonPath('data.status', 'pending');
        $this->assertSame('provider_unreachable', PaymentRefund::query()->sole()->failure_reason);

        // Nothing can double-refund while the outcome is unknown.
        $this->refund($payment)->assertStatus(422)->assertJsonPath('code', 'refund_amount_exceeds_remaining');
    }

    public function test_the_same_idempotency_key_is_a_replay_and_a_second_full_refund_is_blocked(): void
    {
        $payment = $this->paid();
        $key = (string) Str::uuid();

        $first = $this->refund($payment, ['idempotency_key' => $key])->assertCreated()->json('data.id');
        $this->refund($payment, ['idempotency_key' => $key])->assertCreated()->assertJsonPath('data.id', $first);
        $this->refund($payment, ['idempotency_key' => $key, 'amount' => '100.00'])->assertStatus(409)->assertJsonPath('code', 'idempotency_key_reused');

        $this->assertSame(1, PaymentRefund::query()->count());
        $this->assertCount(1, Http::recorded(fn (Request $r) => str_contains($r->url(), 'void_refund')), 'the provider is called once');
    }

    public function test_the_sum_of_refunds_can_never_exceed_the_payment(): void
    {
        $payment = $this->paid();

        $this->refund($payment, ['amount' => '300.00'])->assertCreated();
        $this->refund($payment, ['amount' => '300.00'])->assertStatus(422)
            ->assertJsonPath('code', 'refund_amount_exceeds_remaining')->assertJsonPath('remaining_minor', 20000);
        $this->refund($payment, ['amount' => '200.00'])->assertCreated();
        $this->refund($payment, ['amount' => '0.01'])->assertStatus(422)->assertJsonPath('code', 'refund_amount_exceeds_remaining');
        $this->refund($payment, ['amount' => '0.00'])->assertStatus(422);
        $this->assertSame(2, PaymentRefund::query()->count());
    }

    public function test_only_a_super_admin_may_refund(): void
    {
        $trainee = $this->unactivatedTrainee();
        $payment = $this->paidCheckout($trainee, $this->plan);

        foreach ([$trainee, $this->createCoach(), $this->createTrainee()] as $user) {
            $this->refund($payment, [], $user)->assertForbidden();
            Sanctum::actingAs($user);
            $this->getJson("/api/v1/admin/payments/{$payment->id}/refunds")->assertForbidden();
        }

        $this->assertSame(0, PaymentRefund::query()->count());
        $this->postJson("/api/v1/admin/payments/{$payment->id}/refunds", [])->assertForbidden();
    }

    public function test_zero_value_and_legacy_manual_payments_cannot_be_refunded(): void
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

        config(['paymob.legacy_manual_payments' => true]);
        $legacy = $this->createTrainee();
        $legacyId = $this->submitPayment($legacy, $this->plan)->assertCreated()->json('data.id');
        $this->refund(Payment::query()->findOrFail($legacyId))->assertStatus(422)->assertJsonPath('code', 'payment_not_refundable');

        $pending = $this->checkoutFor($this->unactivatedTrainee(), $this->plan);
        $this->refund($pending)->assertStatus(422)->assertJsonPath('code', 'payment_not_refundable');

        $this->assertSame(0, PaymentRefund::query()->count());
    }

    public function test_refunds_answer_503_when_the_gateway_is_not_configured(): void
    {
        $payment = $this->paid();
        $this->configurePaymob(['secret_key' => null]);

        $this->refund($payment)->assertStatus(503)->assertJsonPath('code', 'payments_unavailable');
        $this->assertSame(0, PaymentRefund::query()->count());
    }

    public function test_a_forged_refund_callback_is_ignored_and_never_confirms(): void
    {
        $payment = $this->paid();
        $this->refund($payment)->assertCreated();
        $payload = $this->reversalPayload($payment, 50000, 810006);

        $this->postPaymobWebhook($payload, str_repeat('a', 128))->assertForbidden();
        $payload['obj']['amount_cents'] = 50000;
        $signed = $this->signPaymob($payload);
        $payload['obj']['is_refunded'] = false;
        $payload['obj']['is_voided'] = true;
        $this->postPaymobWebhook($payload, $signed)->assertForbidden();

        $this->assertSame('pending', PaymentRefund::query()->sole()->status);
        $this->assertSame(0, $payment->fresh()->refunded_minor);
        $this->assertSame(SubscriptionStatus::ACTIVE, Subscription::query()->where('payment_id', $payment->id)->sole()->status);
    }

    public function test_a_child_callback_of_another_payment_or_with_another_amount_never_confirms(): void
    {
        $a = $this->paid();
        $b = $this->paidCheckout($this->unactivatedTrainee(), $this->plan);
        $this->refund($a)->assertCreated();

        // B's order, A's refund amount: B has no open refund, so nothing changes (flagged for the operators).
        $this->postPaymobWebhook($this->reversalPayload($b, 50000, 810007))->assertOk()->assertJsonPath('outcome', 'ignored');
        $this->assertSame(1, AuditLog::query()->where('action', 'payment.refund_unmatched')->count());

        // A's order but B's transaction as parent: rejected.
        $this->postPaymobWebhook($this->reversalPayload($a, 50000, 810008, 'refund', ['parent_transaction' => $b->gateway_transaction_id]))
            ->assertStatus(422)->assertJsonPath('outcome', 'rejected_order');

        // A's order, wrong amount: rejected without burning the genuine key.
        $this->postPaymobWebhook($this->reversalPayload($a, 1000, 810009))->assertStatus(422)->assertJsonPath('outcome', 'rejected_amount');

        $this->assertSame('pending', PaymentRefund::query()->sole()->status);
        $this->assertSame(0, $a->fresh()->refunded_minor);
        $this->assertSame(0, $b->fresh()->refunded_minor);
        $this->assertSame(SubscriptionStatus::ACTIVE, Subscription::query()->where('payment_id', $a->id)->sole()->status);

        $this->postPaymobWebhook($this->reversalPayload($a, 50000, 810009))->assertOk()->assertJsonPath('outcome', 'applied');
        $this->assertSame('full', $a->fresh()->refund_status);
        $this->assertSame('none', $b->fresh()->refund_status);
    }

    public function test_a_declined_refund_callback_marks_the_refund_failed_without_state_change(): void
    {
        $payment = $this->paid();
        $this->refund($payment)->assertCreated();

        $this->postPaymobWebhook($this->reversalPayload($payment, 50000, 810010, 'refund', ['success' => false]))->assertOk()->assertJsonPath('outcome', 'failed');

        $this->assertSame('failed', PaymentRefund::query()->sole()->status);
        $this->assertSame(0, $payment->fresh()->refunded_minor);
        $this->assertSame(1, AuditLog::query()->where('action', 'payment.refund_failed')->count());
        $this->assertSame(0, PaymentGatewayEvent::query()->where('outcome', 'applied')->where('event_type', 'like', 'TRANSACTION:refunded%')->count());
    }

    public function test_refunds_are_listed_on_the_payment_and_receipt_and_the_reason_is_admin_only(): void
    {
        $trainee = $this->unactivatedTrainee();
        $payment = $this->paidCheckout($trainee, $this->plan);
        $this->refund($payment, ['amount' => '100.00', 'reason' => 'Goodwill gesture'])->assertCreated();
        $this->postPaymobWebhook($this->reversalPayload($payment, 10000, 810011))->assertOk();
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
            ->assertJsonPath('data.refunds.0.amount_minor', 10000)
            ->assertJsonPath('data.total_minor', 50000);

        Sanctum::actingAs($this->admin);
        $this->getJson("/api/v1/admin/payments/{$payment->id}/refunds")->assertOk()
            ->assertJsonPath('data.0.reason', 'Goodwill gesture');
        $this->getJson("/api/v1/admin/payments/{$payment->id}")->assertJsonPath('data.refunds.0.reason', 'Goodwill gesture');
    }

    public function test_the_admin_payment_page_offers_a_refund_for_a_paid_online_payment_only(): void
    {
        $payment = $this->paid();

        $this->actingAs($this->admin)->get("/admin/payments/{$payment->id}")->assertOk()
            ->assertSee('Refund or void')->assertSee('name="reason"', false);

        $this->actingAs($this->admin)->post("/admin/payments/{$payment->id}/refunds", ['amount' => '100.00', 'reason' => 'Web refund', 'idempotency_key' => (string) Str::uuid()])
            ->assertRedirect("/admin/payments/{$payment->id}");
        $this->assertSame('pending', PaymentRefund::query()->sole()->status);

        $this->actingAs($this->admin)->get("/admin/payments/{$payment->id}")->assertOk()->assertSee('Refunds and voids')->assertSee('Web refund');

        $coach = $this->createCoach();
        $this->actingAs($coach)->post("/admin/payments/{$payment->id}/refunds", ['amount' => '100.00', 'reason' => 'x y z'])->assertForbidden();
    }

    /** F1: the pending child and its final success are different events under one transaction id. */
    public function test_a_pending_refund_child_then_its_success_confirm_the_refund_once_and_cancel_access(): void
    {
        $payment = $this->paid();
        $this->refund($payment)->assertCreated();

        $this->postPaymobWebhook($this->reversalPayload($payment, 50000, 810030, 'refund', ['pending' => true, 'success' => false]))
            ->assertOk()->assertJsonPath('outcome', 'pending');
        $this->assertSame('pending', PaymentRefund::query()->sole()->status);
        $this->assertSame(SubscriptionStatus::ACTIVE, Subscription::query()->where('payment_id', $payment->id)->sole()->status);

        $this->postPaymobWebhook($this->reversalPayload($payment, 50000, 810030))->assertOk()->assertJsonPath('outcome', 'applied');
        $this->postPaymobWebhook($this->reversalPayload($payment, 50000, 810030))->assertOk()->assertJsonPath('outcome', 'duplicate');

        $this->assertSame('succeeded', PaymentRefund::query()->sole()->status);
        $this->assertSame(50000, $payment->fresh()->refunded_minor);
        $this->assertSame(SubscriptionStatus::CANCELED, Subscription::query()->where('payment_id', $payment->id)->sole()->status);
        $this->assertSame(1, AuditLog::query()->where('action', 'payment.refund_confirmed')->count());
    }

    /** F1: a declined child whose refunded/voided flags are false still fails the matching refund. */
    public function test_a_declined_child_with_no_reversal_flags_fails_the_refund_without_state_change(): void
    {
        $payment = $this->paid();
        $this->fakePaymobReversal('810031');
        $this->refund($payment, ['amount' => '200.00'])->assertCreated();

        $this->postPaymobWebhook($this->reversalPayload($payment, 20000, 810031, 'refund', ['is_refunded' => false, 'success' => false]))
            ->assertOk()->assertJsonPath('outcome', 'failed');

        $this->assertSame('failed', PaymentRefund::query()->sole()->status);
        $this->assertSame(0, $payment->fresh()->refunded_minor);
        $this->assertSame(SubscriptionStatus::ACTIVE, Subscription::query()->where('payment_id', $payment->id)->sole()->status);

        // A successful child without any reversal flag never confirms a refund.
        $this->fakePaymobReversal('810032');
        $this->refund($payment, ['amount' => '200.00'])->assertCreated();
        $this->postPaymobWebhook($this->reversalPayload($payment, 20000, 810032, 'refund', ['is_refunded' => false]))->assertOk()->assertJsonPath('outcome', 'ignored');
        $this->assertSame(0, $payment->fresh()->refunded_minor);
    }

    /** F2: the amount fallback only claims refunds whose provider id is still unknown. */
    public function test_a_child_with_another_transaction_id_cannot_claim_a_refund_that_already_has_one(): void
    {
        $this->fakePaymobReversal('810040');
        $payment = $this->paid();
        $this->refund($payment)->assertCreated();
        $this->assertSame('810040', PaymentRefund::query()->sole()->gateway_refund_transaction_id);

        $this->postPaymobWebhook($this->reversalPayload($payment, 50000, 810041))->assertStatus(422)->assertJsonPath('outcome', 'rejected_amount');
        $this->assertSame('pending', PaymentRefund::query()->sole()->status);

        $this->postPaymobWebhook($this->reversalPayload($payment, 50000, 810040))->assertOk()->assertJsonPath('outcome', 'applied');
        $this->assertSame('full', $payment->fresh()->refund_status);
    }

    /** F3: the requesting admin was deactivated and lost the role: a confirmed full refund still revokes the entitlement. */
    public function test_a_full_refund_still_revokes_access_when_the_requesting_admin_is_gone(): void
    {
        $trainee = $this->unactivatedTrainee();
        $relationship = $this->liveRelationship($this->createCoach(), $trainee);
        $service = $this->servicePlan('workout', ['created_by' => $this->admin->id, 'price_minor' => 80000]);
        $payment = $this->paidCheckout($trainee, $service, ['relationship_id' => $relationship->id, 'service' => 'workout']);
        $other = $this->createSuperAdmin();
        $this->refund($payment, ['amount' => '800.00'], $other)->assertCreated();

        // De-identified / deactivated since: no active account and no role.
        $other->roles()->detach();
        $other->forceFill(['is_active' => false])->save();

        $this->postPaymobWebhook($this->reversalPayload($payment, 80000, 810050))->assertOk()->assertJsonPath('outcome', 'applied');

        $entitlement = ServiceEntitlement::query()->where('payment_id', $payment->id)->sole();
        $this->assertNotNull($entitlement->revoked_at);
        $this->assertSame('refunded', $entitlement->revoke_reason);
        $this->assertSame(0, AuditLog::query()->where('action', 'payment.refund_entitlement_cancel_failed')->count());
    }

    /** F4: the web form carries an idempotency key, so a double submit is a replay. */
    public function test_a_double_submitted_web_refund_creates_one_refund(): void
    {
        $payment = $this->paid();
        $form = $this->actingAs($this->admin)->get("/admin/payments/{$payment->id}")->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/name="idempotency_key" value="[0-9a-f-]{36}"/', $form);

        $body = ['amount' => '100.00', 'reason' => 'Double click', 'idempotency_key' => (string) Str::uuid()];
        $this->actingAs($this->admin)->post("/admin/payments/{$payment->id}/refunds", $body)->assertRedirect();
        $this->actingAs($this->admin)->post("/admin/payments/{$payment->id}/refunds", $body)->assertRedirect();

        $this->assertSame(1, PaymentRefund::query()->count());
        $this->assertCount(1, Http::recorded(fn (Request $r) => str_contains($r->url(), 'void_refund')));
    }

    /** F5: a stuck refund can be closed as failed by a super admin after the grace period, never as succeeded. */
    public function test_a_stuck_refund_can_be_resolved_as_failed_after_the_grace_period(): void
    {
        $payment = $this->paid();
        $this->reversalResponder = fn () => throw new ConnectionException('timeout');
        $refundId = $this->refund($payment)->assertCreated()->json('data.id');

        Sanctum::actingAs($this->admin);
        $url = "/api/v1/admin/payments/{$payment->id}/refunds/{$refundId}/resolve";
        $this->postJson($url, ['reason' => 'Checked the dashboard'])->assertStatus(422)->assertJsonPath('code', 'refund_resolve_too_early');

        // Blocked meanwhile.
        $this->refund($payment)->assertStatus(422);

        $this->travel(20)->minutes();
        Sanctum::actingAs($this->createCoach());
        $this->postJson($url, ['reason' => 'Checked the dashboard'])->assertForbidden();

        Sanctum::actingAs($this->admin);
        $this->postJson($url, [])->assertStatus(422);
        $this->postJson($url, ['reason' => 'Checked the dashboard'])->assertOk()->assertJsonPath('data.status', 'failed')->assertJsonPath('data.failure_reason', 'resolved_by_admin');
        $this->postJson($url, ['reason' => 'Checked the dashboard'])->assertStatus(409)->assertJsonPath('code', 'refund_not_resolvable');

        $this->assertSame(0, $payment->fresh()->refunded_minor);
        $this->assertSame(1, AuditLog::query()->where('action', 'payment.refund_failed')->where('metadata->reason', 'resolved_by_admin')->count());

        // A late callback for the closed refund is never applied to it (flagged for the operators).
        $this->postPaymobWebhook($this->reversalPayload($payment, 50000, 810060))->assertOk()->assertJsonPath('outcome', 'ignored');
        $this->assertSame(0, $payment->fresh()->refunded_minor);
        $this->assertSame('failed', PaymentRefund::query()->findOrFail($refundId)->status);
        $this->assertSame(1, AuditLog::query()->where('action', 'payment.refund_unmatched')->count());

        // The amount is free again.
        $this->fakePaymobReversal();
        $this->refund($payment)->assertCreated();
    }

    public function test_the_web_resolve_action_requires_a_reason_and_a_super_admin(): void
    {
        $payment = $this->paid();
        $this->reversalResponder = fn () => throw new ConnectionException('timeout');
        $this->refund($payment)->assertCreated();
        $refund = PaymentRefund::query()->sole();
        $this->travel(20)->minutes();

        $page = $this->actingAs($this->admin)->get("/admin/payments/{$payment->id}")->assertOk();
        $page->assertSee('Resolve as failed');

        $this->actingAs($this->admin)->post("/admin/payments/{$payment->id}/refunds/{$refund->id}/resolve", [])->assertSessionHasErrors('reason');
        $this->actingAs($this->createCoach())->post("/admin/payments/{$payment->id}/refunds/{$refund->id}/resolve", ['reason' => 'No access here'])->assertForbidden();
        $this->actingAs($this->admin)->post("/admin/payments/{$payment->id}/refunds/{$refund->id}/resolve", ['reason' => 'Dashboard shows nothing'])->assertRedirect();
        $this->assertSame('failed', $refund->fresh()->status);
    }

    /** Concurrency: while the first request is at the provider (outside the lock), a second one is refused. */
    public function test_a_second_refund_request_while_the_first_is_in_flight_is_refused(): void
    {
        $payment = $this->paid();
        $second = null;
        $this->reversalResponder = function () use ($payment, &$second) {
            $second = $this->postJson("/api/v1/admin/payments/{$payment->id}/refunds", ['amount' => '100.00', 'reason' => 'Parallel request']);

            return Http::response(['success' => true, 'pending' => false], 200);
        };

        $this->refund($payment, ['amount' => '100.00'])->assertCreated();

        $this->assertNotNull($second);
        $second->assertStatus(409)->assertJsonPath('code', 'refund_in_progress');
        $this->assertSame(1, PaymentRefund::query()->count());
    }

    public function test_the_web_refund_route_is_csrf_protected_and_rejects_non_admins(): void
    {
        $payment = $this->paid();

        // The testing environment skips the token check, so run this request as a non-testing environment.
        $this->app['env'] = 'local';
        $this->actingAs($this->admin)->post("/admin/payments/{$payment->id}/refunds", ['amount' => '100.00', 'reason' => 'No token here'])->assertStatus(419);
        $this->app['env'] = 'testing';
        $this->assertSame(0, PaymentRefund::query()->count());

        $this->actingAs($this->createTrainee())->post("/admin/payments/{$payment->id}/refunds", ['amount' => '100.00', 'reason' => 'Trainee attempt'])->assertForbidden();
        $this->actingAs($this->createCoach())->post("/admin/payments/{$payment->id}/refunds", ['amount' => '100.00', 'reason' => 'Coach attempt'])->assertForbidden();
        $this->assertSame(0, PaymentRefund::query()->count());
    }

    /** G2: a declined child without reversal flags only fails a refund through an EXACT provider id, never by amount. */
    public function test_a_declined_child_without_flags_never_fails_a_refund_by_amount_alone(): void
    {
        $payment = $this->paid();
        $this->refund($payment, ['amount' => '200.00'])->assertCreated();
        $this->assertNull(PaymentRefund::query()->sole()->gateway_refund_transaction_id);

        $this->postPaymobWebhook($this->reversalPayload($payment, 20000, 810070, 'refund', ['is_refunded' => false, 'success' => false]))
            ->assertStatus(422)->assertJsonPath('outcome', 'rejected_amount');

        $this->assertSame('pending', PaymentRefund::query()->sole()->status);
        $this->assertSame(0, AuditLog::query()->where('action', 'payment.refund_failed')->count());
    }

    /** G1(a): a refund the provider accepted is not freed quickly; only after the long grace period. */
    public function test_an_accepted_refund_cannot_be_resolved_before_the_long_grace_period(): void
    {
        $this->fakePaymobReversal('810080');
        $payment = $this->paid();
        $refundId = $this->refund($payment)->assertCreated()->json('data.id');

        Sanctum::actingAs($this->admin);
        $url = "/api/v1/admin/payments/{$payment->id}/refunds/{$refundId}/resolve";

        $this->travel(2)->hours();
        $this->postJson($url, ['reason' => 'Callback never came'])->assertStatus(409)->assertJsonPath('code', 'refund_not_resolvable');
        $this->refund($payment)->assertStatus(422)->assertJsonPath('code', 'refund_amount_exceeds_remaining');

        $this->travel(71)->hours();
        $this->postJson($url, ['reason' => 'Callback never came'])->assertOk()->assertJsonPath('data.status', 'failed');
    }

    /** G1(b): the late callback of a refund closed as stuck reconciles it by exact id; an over-refund is flagged. */
    public function test_a_late_success_callback_reconciles_a_refund_that_was_resolved_as_failed(): void
    {
        $this->fakePaymobReversal('810090');
        $payment = $this->paid();
        $first = $this->refund($payment)->assertCreated()->json('data.id');

        $this->travel(80)->hours();
        Sanctum::actingAs($this->admin);
        $this->postJson("/api/v1/admin/payments/{$payment->id}/refunds/{$first}/resolve", ['reason' => 'Callback never came'])->assertOk();

        // Freed amount: a second full refund is accepted while the first was in fact executed by Paymob.
        $this->fakePaymobReversal('810091');
        $this->refund($payment)->assertCreated();

        // The late callback of the first refund (exact id) reconciles it.
        $this->postPaymobWebhook($this->reversalPayload($payment, 50000, 810090))->assertOk()->assertJsonPath('outcome', 'applied');

        $this->assertSame('succeeded', PaymentRefund::query()->findOrFail($first)->status);
        $this->assertNotNull(PaymentRefund::query()->findOrFail($first)->confirmed_at);
        $payment->refresh();
        $this->assertSame('full', $payment->refund_status);
        $this->assertSame(50000, $payment->refunded_minor);
        $this->assertSame(SubscriptionStatus::CANCELED, Subscription::query()->where('payment_id', $payment->id)->sole()->status);
        $this->assertSame(1, AuditLog::query()->where('action', 'payment.refund_resolved_then_confirmed')->count());
        $this->assertSame(0, AuditLog::query()->where('action', 'payment.refund_over_refunded')->count());

        // The second refund is executed as well: more was returned than was paid. Flagged, never clamped silently.
        $this->postPaymobWebhook($this->reversalPayload($payment, 50000, 810091))->assertOk()->assertJsonPath('outcome', 'applied');
        $this->assertSame(100000, (int) PaymentRefund::query()->where('status', 'succeeded')->sum('amount_minor'));
        $this->assertSame(1, AuditLog::query()->where('action', 'payment.refund_over_refunded')->count());
        $this->assertSame(50000, $payment->fresh()->refunded_minor, 'the column is CHECK-bounded to the payment amount');

        $this->assertSame(1, Artisan::call('payments:reconcile'));
        $this->assertStringContainsString('refunded more than it was paid', Artisan::output());
    }

    /** G1(b): a resolved refund is matched by exact id only: an unrelated child of the same amount is not applied to it. */
    public function test_a_resolved_refund_is_only_reconciled_by_its_exact_provider_id(): void
    {
        $this->reversalResponder = fn () => throw new ConnectionException('timeout');
        $payment = $this->paid();
        $refundId = $this->refund($payment)->assertCreated()->json('data.id');
        $this->travel(20)->minutes();
        Sanctum::actingAs($this->admin);
        $this->postJson("/api/v1/admin/payments/{$payment->id}/refunds/{$refundId}/resolve", ['reason' => 'Timeout, nothing in dashboard'])->assertOk();

        $this->postPaymobWebhook($this->reversalPayload($payment, 50000, 810095))->assertOk()->assertJsonPath('outcome', 'ignored');
        $this->assertSame('failed', PaymentRefund::query()->findOrFail($refundId)->status);
        $this->assertSame(0, $payment->fresh()->refunded_minor);
    }

    /** G3: the requesting admin no longer exists at all: access is still canceled by a system actor. */
    public function test_a_full_refund_still_cancels_access_when_the_requesting_admin_row_is_missing(): void
    {
        $payment = $this->paid();
        $ghost = $this->createSuperAdmin();
        $this->refund($payment, [], $ghost)->assertCreated();

        DB::statement('PRAGMA foreign_keys = OFF');
        PaymentRefund::query()->update(['requested_by' => 999999]);

        $this->postPaymobWebhook($this->reversalPayload($payment, 50000, 810099))->assertOk()->assertJsonPath('outcome', 'applied');

        $subscription = Subscription::query()->where('payment_id', $payment->id)->sole();
        $this->assertSame(SubscriptionStatus::CANCELED, $subscription->status);
        $this->assertSame('refunded', $subscription->cancel_reason);
        $this->assertSame(0, AuditLog::query()->where('action', 'payment.refund_entitlement_cancel_failed')->count());
    }
}
