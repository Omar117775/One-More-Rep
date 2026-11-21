<?php

namespace Tests\Feature;

use App\Enums\Enums\ActivationSource;
use App\Enums\Enums\PaymentStatus;
use App\Models\ActivationCode;
use App\Models\AuditLog;
use App\Models\DiscountVoucher;
use App\Models\DiscountVoucherRedemption;
use App\Models\Payment;
use App\Models\PaymentGatewayEvent;
use App\Models\Receipt;
use App\Models\ServiceEntitlement;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesActivationData;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;
use Tests\Concerns\FakesPaymob;

/** The signed Paymob callback is the only thing that turns a pending checkout into a paid, delivered purchase. */
class PaymobWebhookTest extends FeatureTestCase
{
    use CreatesActivationData;
    use CreatesTrainingData;
    use CreatesUsers;
    use FakesPaymob;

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

    private function voucher(int $percentBp, string $code = 'SAVE20'): DiscountVoucher
    {
        $voucher = new DiscountVoucher;
        $voucher->code = $code;
        $voucher->percent_bp = $percentBp;
        $voucher->max_redemptions = 1;
        $voucher->redeemed_count = 0;
        $voucher->is_active = true;
        $voucher->created_by = $this->admin->id;
        $voucher->save();

        return $voucher;
    }

    /** A pending 400 EGP checkout (20 % voucher) of a not yet activated trainee. */
    private function pendingCheckout(?User $user = null, ?SubscriptionPlan $plan = null, array $extra = []): Payment
    {
        $user ??= $this->unactivatedTrainee();
        $plan ??= $this->plan;
        Sanctum::actingAs($user);

        $id = $this->postJson('/api/v1/checkout', $extra + [
            'plan_id' => $plan->id,
            'method' => 'card',
            'idempotency_key' => (string) Str::uuid(),
        ])->assertCreated()->json('data.payment_id');

        return Payment::query()->findOrFail($id);
    }

    public function test_a_valid_success_callback_pays_delivers_and_activates_exactly_once(): void
    {
        $voucher = $this->voucher(2000);
        $trainee = $this->unactivatedTrainee();
        $payment = $this->pendingCheckout($trainee, null, ['voucher_code' => 'SAVE20']);
        $payload = $this->paymobPayload($payment);

        $this->postPaymobWebhook($payload)->assertOk()->assertJsonPath('outcome', 'applied');

        $payment->refresh();
        $this->assertSame(PaymentStatus::PAID, $payment->status);
        $this->assertNotNull($payment->paid_at);
        $this->assertSame((string) (900000 + $payment->id), $payment->gateway_transaction_id);
        $this->assertSame('card', $payment->method->value);

        $subscription = Subscription::query()->where('user_id', $trainee->id)->sole();
        $this->assertSame('gateway_payment', $subscription->source->value);
        $this->assertSame($payment->id, $subscription->payment_id);
        $this->assertSame(0, ActivationCode::query()->count(), 'no activation code is issued for an online payment');

        $trainee->refresh();
        $this->assertNotNull($trainee->activated_at);
        $this->assertSame(ActivationSource::PAYMENT, $trainee->activation_source);

        $receipt = Receipt::query()->with('lines')->where('payment_id', $payment->id)->sole();
        $this->assertSame(40000, $receipt->total_minor);
        $this->assertSame('card', $receipt->payment_method);
        $this->assertNull($receipt->method);
        $this->assertSame((string) (900000 + $payment->id), $receipt->gateway_reference);
        $this->assertNotNull($receipt->paid_at);
        $this->assertSame([50000, -10000], $receipt->lines->pluck('amount_minor')->all());
        $this->assertStringContainsString('SAVE20', $receipt->lines[1]->description);
        $this->assertStringContainsString('20%', $receipt->lines[1]->description);

        $this->assertSame(1, $voucher->fresh()->redeemed_count);
        $this->assertSame(DiscountVoucherRedemption::REDEEMED, DiscountVoucherRedemption::query()->where('payment_id', $payment->id)->value('status'));

        $this->assertSame('applied', PaymentGatewayEvent::query()->sole()->outcome);
        $this->assertTrue(AuditLog::query()->where('action', 'payment.gateway_paid')->exists());
        $this->assertTrue(AuditLog::query()->where('action', 'voucher.redeemed')->exists());
    }

    public function test_a_duplicate_callback_is_acknowledged_without_side_effects(): void
    {
        $payment = $this->pendingCheckout();
        $payload = $this->paymobPayload($payment);

        $this->postPaymobWebhook($payload)->assertOk()->assertJsonPath('outcome', 'applied');
        $this->postPaymobWebhook($payload)->assertOk()->assertJsonPath('outcome', 'duplicate');
        $this->postPaymobWebhook($payload)->assertOk()->assertJsonPath('outcome', 'duplicate');

        $this->assertSame(1, Subscription::query()->count());
        $this->assertSame(1, Receipt::query()->count());
        $this->assertSame(1, AuditLog::query()->where('action', 'payment.gateway_paid')->count());
        // PM-04: replays are stored once and only counted afterwards.
        $this->assertSame(1, PaymentGatewayEvent::query()->where('outcome', 'duplicate')->count());
        $this->assertSame(2, (int) PaymentGatewayEvent::query()->where('outcome', 'duplicate')->sum('occurrences'));
    }

    public function test_an_invalid_signature_is_rejected_with_403_and_changes_nothing(): void
    {
        $payment = $this->pendingCheckout();
        $payload = $this->paymobPayload($payment);

        $this->postPaymobWebhook($payload, str_repeat('0', 128))->assertForbidden()->assertJsonPath('outcome', 'rejected_signature');
        $this->postJson('/api/v1/webhooks/paymob', $payload)->assertForbidden();

        // A body tampered after signing.
        $signed = $this->signPaymob($payload);
        $payload['obj']['amount_cents'] = 100;
        $this->postPaymobWebhook($payload, $signed)->assertForbidden();

        $this->assertSame(PaymentStatus::PENDING, $payment->fresh()->status);
        $this->assertSame(0, Subscription::query()->count());
        $this->assertSame(0, Receipt::query()->count());

        $events = PaymentGatewayEvent::query()->get();
        // De-duplicated per IP hash and minute (PM-04): one row (two if the minute rolled over), all three counted.
        $this->assertLessThanOrEqual(2, $events->count());
        $this->assertSame(3, (int) $events->sum('occurrences'));
        $this->assertSame(['rejected_signature'], $events->pluck('outcome')->unique()->all());
        $this->assertSame([false], $events->pluck('hmac_valid')->unique()->all());
        $this->assertSame([null], $events->pluck('gateway_transaction_id')->unique()->all());

        // The real event is still processed afterwards (a forged one never occupied its idempotency key).
        $this->postPaymobWebhook($this->paymobPayload($payment))->assertOk()->assertJsonPath('outcome', 'applied');
    }

    public function test_an_unsigned_callback_is_rejected_when_the_hmac_secret_is_not_configured(): void
    {
        $payment = $this->pendingCheckout();
        $payload = $this->paymobPayload($payment);
        $hmac = $this->signPaymob($payload);

        $this->configurePaymob(['hmac_secret' => '']);

        $this->postPaymobWebhook($payload, $hmac)->assertForbidden();
        $this->assertSame(PaymentStatus::PENDING, $payment->fresh()->status);
    }

    public function test_wrong_amount_currency_integration_or_unknown_order_never_pays(): void
    {
        $payment = $this->pendingCheckout();

        $this->postPaymobWebhook($this->paymobPayload($payment, ['amount_cents' => 100]))->assertStatus(422)->assertJsonPath('outcome', 'rejected_amount');
        $this->postPaymobWebhook($this->paymobPayload($payment, ['id' => 5, 'currency' => 'USD']))->assertStatus(422)->assertJsonPath('outcome', 'rejected_currency');
        $this->postPaymobWebhook($this->paymobPayload($payment, ['id' => 6, 'integration_id' => 999]))->assertStatus(422)->assertJsonPath('outcome', 'rejected_integration');
        $this->postPaymobWebhook($this->paymobPayload($payment, ['id' => 7, 'order' => ['id' => 424242, 'merchant_order_id' => 'PAY-UNKNOWNUNKNOWNUNKNOWN']]))->assertOk()->assertJsonPath('outcome', 'unknown_order');

        $this->assertSame(PaymentStatus::PENDING, $payment->fresh()->status);
        $this->assertSame(0, Subscription::query()->count());
        $this->assertSame(0, Receipt::query()->count());
        $this->assertSame(['rejected_amount', 'rejected_currency', 'rejected_integration', 'unknown_order'], PaymentGatewayEvent::query()->orderBy('id')->pluck('outcome')->all());
    }

    public function test_an_order_is_matched_by_the_gateway_order_id_when_the_reference_is_missing(): void
    {
        $payment = $this->pendingCheckout();
        $payload = $this->paymobPayload($payment, ['order' => ['merchant_order_id' => null]]);

        $this->postPaymobWebhook($payload)->assertOk()->assertJsonPath('outcome', 'applied');
        $this->assertSame(PaymentStatus::PAID, $payment->fresh()->status);
    }

    public function test_a_declined_attempt_keeps_the_payment_pending_and_the_voucher_reserved_until_expiry(): void
    {
        $voucher = $this->voucher(2000);
        $payment = $this->pendingCheckout(null, null, ['voucher_code' => 'SAVE20']);

        $this->postPaymobWebhook($this->paymobPayload($payment, ['success' => false]))->assertOk()->assertJsonPath('outcome', 'failed');

        $payment->refresh();
        $this->assertSame(PaymentStatus::PENDING, $payment->status, 'S2: a decline must not finalize the payment');
        $this->assertSame('last_attempt_declined', $payment->failure_reason);
        $this->assertNotNull($payment->checkout_url);
        $this->assertSame(1, $voucher->fresh()->redeemed_count);
        $this->assertSame(DiscountVoucherRedemption::RESERVED, DiscountVoucherRedemption::query()->value('status'));
        $this->assertSame(0, Subscription::query()->count());

        // Until it expires, the voucher stays locked to this checkout.
        $other = $this->unactivatedTrainee();
        Sanctum::actingAs($other);
        $this->postJson('/api/v1/checkout', ['plan_id' => $this->plan->id, 'method' => 'card', 'voucher_code' => 'SAVE20', 'idempotency_key' => (string) Str::uuid()])
            ->assertStatus(422)->assertJsonPath('code', 'voucher_invalid');

        // Expiry finalizes it, releases the voucher and drops the checkout URL.
        Payment::query()->whereKey($payment->id)->update(['checkout_expires_at' => now()->subMinute()]);
        $this->artisan('payments:expire-checkouts')->assertSuccessful();

        $payment->refresh();
        $this->assertSame(PaymentStatus::EXPIRED, $payment->status);
        $this->assertNull($payment->checkout_url);
        $this->assertSame(0, $voucher->fresh()->redeemed_count);
        $this->assertSame(DiscountVoucherRedemption::RELEASED, DiscountVoucherRedemption::query()->value('status'));

        // A success after expiry is never activated, but flagged for a manual refund.
        $this->postPaymobWebhook($this->paymobPayload($payment, ['id' => 777]))->assertOk()->assertJsonPath('outcome', 'ignored');
        $this->assertSame(PaymentStatus::EXPIRED, $payment->fresh()->status);
        $this->assertSame(0, Subscription::query()->count());
        $this->assertTrue(AuditLog::query()->where('action', 'payment.gateway_late_success')->exists());
    }

    public function test_a_decline_followed_by_a_success_on_the_same_checkout_activates_exactly_once(): void
    {
        $voucher = $this->voucher(2000);
        $trainee = $this->unactivatedTrainee();
        $payment = $this->pendingCheckout($trainee, null, ['voucher_code' => 'SAVE20']);

        $this->postPaymobWebhook($this->paymobPayload($payment, ['id' => 501, 'success' => false]))->assertOk()->assertJsonPath('outcome', 'failed');
        $this->postPaymobWebhook($this->paymobPayload($payment, ['id' => 502]))->assertOk()->assertJsonPath('outcome', 'applied');
        $this->postPaymobWebhook($this->paymobPayload($payment, ['id' => 502]))->assertOk()->assertJsonPath('outcome', 'duplicate');
        $this->postPaymobWebhook($this->paymobPayload($payment, ['id' => 503]))->assertOk()->assertJsonPath('outcome', 'ignored');

        $payment->refresh();
        $this->assertSame(PaymentStatus::PAID, $payment->status);
        $this->assertSame('502', $payment->gateway_transaction_id);
        $this->assertNull($payment->failure_reason);
        $this->assertNull($payment->checkout_url, 'the checkout URL is dropped once the payment leaves pending');
        $this->assertSame(1, Subscription::query()->where('user_id', $trainee->id)->count());
        $this->assertSame(1, Receipt::query()->count());
        $this->assertSame(1, $voucher->fresh()->redeemed_count);
        $this->assertSame(DiscountVoucherRedemption::REDEEMED, DiscountVoucherRedemption::query()->value('status'));
    }

    public function test_the_payment_is_found_by_the_signed_order_id_not_by_the_unsigned_reference(): void
    {
        $a = $this->pendingCheckout();
        $b = $this->pendingCheckout();

        // Valid HMAC, signed order.id of A, but the (unsigned) merchant_order_id names B.
        $this->postPaymobWebhook($this->paymobPayload($a, ['order' => ['merchant_order_id' => $b->reference]]))
            ->assertStatus(422)->assertJsonPath('outcome', 'rejected_order');

        $this->assertSame(PaymentStatus::PENDING, $a->fresh()->status);
        $this->assertSame(PaymentStatus::PENDING, $b->fresh()->status);
        $this->assertSame(0, Subscription::query()->count());
        $this->assertSame(0, Receipt::query()->count());
        $this->assertSame('rejected_order', PaymentGatewayEvent::query()->sole()->outcome);

        // A reference alone cannot select a payment that already has a different gateway order id.
        $this->postPaymobWebhook($this->paymobPayload($a, ['id' => 9, 'order' => ['id' => 987654, 'merchant_order_id' => $a->reference]]))
            ->assertOk()->assertJsonPath('outcome', 'unknown_order');
        $this->assertSame(PaymentStatus::PENDING, $a->fresh()->status);
    }

    public function test_the_reference_is_only_a_fallback_while_the_gateway_order_id_is_still_unset(): void
    {
        $payment = $this->pendingCheckout();
        Payment::query()->whereKey($payment->id)->update(['gateway_order_id' => null]);

        $payload = $this->paymobPayload($payment, ['order' => ['id' => 424200]]);

        $this->postPaymobWebhook($payload)->assertOk()->assertJsonPath('outcome', 'applied');
        $payment->refresh();
        $this->assertSame(PaymentStatus::PAID, $payment->status);
        $this->assertSame('424200', $payment->gateway_order_id);
    }

    public function test_a_child_transaction_or_an_uncaptured_authorization_never_activates(): void
    {
        $payment = $this->pendingCheckout();

        $this->postPaymobWebhook($this->paymobPayload($payment, ['id' => 21, 'has_parent_transaction' => true]))->assertOk();
        $this->postPaymobWebhook($this->paymobPayload($payment, ['id' => 22, 'is_auth' => true, 'is_capture' => false]))->assertOk();

        $this->assertSame(PaymentStatus::PENDING, $payment->fresh()->status);
        $this->assertSame(0, Subscription::query()->count());
        $this->assertSame(0, Receipt::query()->count());

        // An authorization that was captured is a real payment.
        $this->postPaymobWebhook($this->paymobPayload($payment, ['id' => 23, 'is_auth' => true, 'is_capture' => true]))->assertOk()->assertJsonPath('outcome', 'applied');
        $this->assertSame(PaymentStatus::PAID, $payment->fresh()->status);
    }

    public function test_a_bad_signature_stores_only_bounded_minimal_facts_never_the_body(): void
    {
        $payload = ['type' => 'TRANSACTION', 'obj' => ['id' => 1, 'note' => 'ATTACKER_MARKER_'.str_repeat('x', 5000)], 'evil' => 'ATTACKER_MARKER'];

        $this->postPaymobWebhook($payload, str_repeat('a', 128))->assertForbidden();

        $event = PaymentGatewayEvent::query()->sole();
        $stored = json_encode($event->payload);
        $this->assertSame('rejected_signature', $event->outcome);
        $this->assertStringNotContainsString('ATTACKER_MARKER', $stored);
        $this->assertSame(['type', 'obj', 'evil'], $event->payload['keys']);
        $this->assertGreaterThan(5000, $event->payload['size']);
        $this->assertSame(16, strlen($event->payload['ip_hash']));
        $this->assertStringNotContainsString('127.0.0.1', $stored);
        $this->assertLessThan(400, strlen($stored));
    }

    public function test_stored_callback_payloads_keep_ids_and_flags_but_no_personal_data(): void
    {
        $payment = $this->pendingCheckout();
        $payload = $this->paymobPayload($payment, [
            'order' => ['shipping_data' => ['first_name' => 'Secret', 'email' => 'secret@example.com', 'phone_number' => '01099990000']],
            'data' => ['card_holder_name' => 'SECRET HOLDER'],
            'source_data' => ['phone_number' => '01099990000'],
        ]);

        $this->postPaymobWebhook($payload)->assertOk();

        $stored = json_encode(PaymentGatewayEvent::query()->sole()->payload);
        foreach (['Secret', 'secret@example.com', '01099990000', 'SECRET HOLDER', 'shipping_data', 'card_holder_name'] as $pii) {
            $this->assertStringNotContainsString($pii, $stored);
        }
        $payloadArray = PaymentGatewayEvent::query()->sole()->payload;
        $this->assertSame(50000, $payloadArray['obj']['amount_cents']);
        $this->assertSame($payment->reference, $payloadArray['obj']['order']['merchant_order_id']);
        $this->assertSame('2346', $payloadArray['obj']['source_data']['pan']);
    }

    public function test_a_lost_voucher_reservation_does_not_roll_back_a_payment_that_was_taken(): void
    {
        $this->voucher(2000);
        $trainee = $this->unactivatedTrainee();
        $payment = $this->pendingCheckout($trainee, null, ['voucher_code' => 'SAVE20']);

        // The reservation vanished (admin tooling, a bug): the money is still taken.
        DiscountVoucherRedemption::query()->where('payment_id', $payment->id)->update(['status' => DiscountVoucherRedemption::RELEASED, 'released_at' => now()]);

        $this->postPaymobWebhook($this->paymobPayload($payment))->assertOk()->assertJsonPath('outcome', 'applied');

        $this->assertSame(PaymentStatus::PAID, $payment->fresh()->status);
        $this->assertSame(1, Subscription::query()->where('user_id', $trainee->id)->count());
        $this->assertSame(1, Receipt::query()->count());
        $this->assertNotNull($trainee->fresh()->activated_at);
        $this->assertTrue(AuditLog::query()->where('action', 'payment.voucher_reservation_lost')->where('entity_id', $payment->id)->exists());
    }

    public function test_a_pending_transaction_keeps_the_payment_pending_until_the_final_callback(): void
    {
        $payment = $this->pendingCheckout();

        $this->postPaymobWebhook($this->paymobPayload($payment, ['pending' => true, 'success' => false]))->assertOk()->assertJsonPath('outcome', 'pending');
        $this->assertSame(PaymentStatus::PENDING, $payment->fresh()->status);
        $this->assertSame(0, Subscription::query()->count());

        // Same Paymob transaction id, final state: a distinct event.
        $this->postPaymobWebhook($this->paymobPayload($payment))->assertOk()->assertJsonPath('outcome', 'applied');
        $this->assertSame(PaymentStatus::PAID, $payment->fresh()->status);
    }

    public function test_voided_refunded_or_errored_success_flags_never_activate(): void
    {
        $payment = $this->pendingCheckout();

        foreach (['is_voided', 'is_refunded', 'error_occured'] as $i => $flag) {
            $this->postPaymobWebhook($this->paymobPayload($payment, ['id' => 100 + $i, $flag => true]))->assertOk();
        }

        $this->assertSame(PaymentStatus::PENDING, $payment->fresh()->status);
        $this->assertSame(0, Subscription::query()->count());
    }

    public function test_a_wallet_payment_is_recorded_as_wallet(): void
    {
        $payment = $this->pendingCheckout();

        $this->postPaymobWebhook($this->paymobPayload($payment, ['integration_id' => 222222, 'source_data' => ['type' => 'wallet', 'sub_type' => 'WALLET', 'pan' => '01000000000']]))->assertOk();

        $this->assertSame('wallet', $payment->fresh()->method->value);
        $this->assertSame('wallet', Receipt::query()->value('payment_method'));
    }

    public function test_the_browser_redirect_alone_never_activates_anything(): void
    {
        $trainee = $this->unactivatedTrainee();
        $payment = $this->pendingCheckout($trainee);

        $this->get('/payments/paymob/return?merchant_order_id='.$payment->reference.'&success=true&pending=false&id=1')
            ->assertOk()
            ->assertSee('Payment received')
            ->assertSee('return to the app');

        $this->assertSame(PaymentStatus::PENDING, $payment->fresh()->status);
        $this->assertSame(0, Subscription::query()->count());
        $this->assertNull($trainee->fresh()->activated_at);
        $this->assertSame(0, Receipt::query()->count());

        // Unknown and missing references get the same neutral page; nothing is revealed or changed.
        $this->get('/payments/paymob/return')->assertOk()->assertSee('Payment received');
        $this->get('/payments/paymob/return?merchant_order_id=PAY-DOESNOTEXISTDOESNOTEXIS')->assertOk()->assertSee('Payment received');

        // Even after the payment is paid, the page only ever shows the neutral text (no status of any payment).
        $this->postPaymobWebhook($this->paymobPayload($payment))->assertOk();
        $this->get('/payments/paymob/return?merchant_order_id='.$payment->reference)->assertOk()->assertSee('Payment received')->assertDontSee('Payment confirmed')->assertDontSee('not completed');
    }

    public function test_the_client_polls_the_payment_until_it_is_paid(): void
    {
        $trainee = $this->unactivatedTrainee();
        $payment = $this->pendingCheckout($trainee);

        $this->getJson("/api/v1/payments/{$payment->id}")->assertOk()->assertJsonPath('data.status', 'pending');

        $this->postPaymobWebhook($this->paymobPayload($payment))->assertOk();

        Sanctum::actingAs($trainee->refresh());
        $this->getJson("/api/v1/payments/{$payment->id}")->assertOk()
            ->assertJsonPath('data.status', 'paid')
            ->assertJsonPath('data.checkout_url', null)
            ->assertJsonPath('data.receipt_number', Receipt::query()->value('number'));
    }

    public function test_a_service_purchase_creates_an_entitlement_from_the_callback(): void
    {
        $trainee = $this->unactivatedTrainee();
        $coach = $this->createCoach();
        $relationship = $this->liveRelationship($coach, $trainee);
        $service = $this->servicePlan('workout', ['created_by' => $this->admin->id, 'price_minor' => 80000]);

        $payment = $this->pendingCheckout($trainee, $service, ['relationship_id' => $relationship->id, 'service' => 'workout']);

        $this->postPaymobWebhook($this->paymobPayload($payment))->assertOk()->assertJsonPath('outcome', 'applied');

        $entitlement = ServiceEntitlement::query()->where('relationship_id', $relationship->id)->sole();
        $this->assertSame('gateway_payment', $entitlement->source->value);
        $this->assertSame($payment->id, $entitlement->payment_id);
        $this->assertSame(0, Subscription::query()->count());
        $this->assertNotNull($trainee->fresh()->activated_at);
    }

    public function test_a_coach_subscription_is_created_from_the_callback(): void
    {
        $coach = $this->createCoach();
        $coachPlan = $this->makePlan('coach', ['created_by' => $this->admin->id, 'price_minor' => 100000]);
        $payment = $this->pendingCheckout($coach, $coachPlan);

        $this->postPaymobWebhook($this->paymobPayload($payment))->assertOk();

        $subscription = Subscription::query()->where('user_id', $coach->id)->sole();
        $this->assertSame('gateway_payment', $subscription->source->value);
        $this->assertSame('coach', $subscription->account_type->value);
    }

    public function test_a_paid_callback_for_a_service_whose_relationship_ended_keeps_the_receipt_and_flags_the_failure(): void
    {
        $trainee = $this->unactivatedTrainee();
        $coach = $this->createCoach();
        $relationship = $this->liveRelationship($coach, $trainee);
        $service = $this->servicePlan('workout', ['created_by' => $this->admin->id, 'price_minor' => 80000]);
        $payment = $this->pendingCheckout($trainee, $service, ['relationship_id' => $relationship->id]);

        DB::table('coach_trainee_relationships')->where('id', $relationship->id)->update(['status' => 'ended', 'ended_at' => now()]);

        $this->postPaymobWebhook($this->paymobPayload($payment))->assertOk()->assertJsonPath('outcome', 'applied');

        $this->assertSame(PaymentStatus::PAID, $payment->fresh()->status);
        $this->assertSame(1, Receipt::query()->count());
        $this->assertSame(0, ServiceEntitlement::query()->count());
        $this->assertTrue(AuditLog::query()->where('action', 'payment.gateway_fulfilment_failed')->exists());
    }

    public function test_a_success_after_expiry_is_ignored_and_flagged(): void
    {
        $payment = $this->pendingCheckout();
        Payment::query()->whereKey($payment->id)->update(['checkout_expires_at' => now()->subMinute()]);
        $this->artisan('payments:expire-checkouts')->assertSuccessful();

        $this->postPaymobWebhook($this->paymobPayload($payment))->assertOk()->assertJsonPath('outcome', 'ignored');

        $this->assertSame(PaymentStatus::EXPIRED, $payment->fresh()->status);
        $this->assertSame(0, Subscription::query()->count());
        $this->assertTrue(AuditLog::query()->where('action', 'payment.gateway_late_success')->exists());
    }

    public function test_the_callback_needs_no_session_or_token(): void
    {
        $payment = $this->pendingCheckout();
        $this->app['auth']->forgetGuards();

        $this->withHeaders(['Authorization' => ''])->postPaymobWebhook($this->paymobPayload($payment))->assertOk();
    }

    public function test_non_transaction_callbacks_are_acknowledged_and_ignored(): void
    {
        $payment = $this->pendingCheckout();
        $payload = $this->paymobPayload($payment);
        $payload['type'] = 'TOKEN';

        $this->postPaymobWebhook($payload)->assertOk()->assertJsonPath('outcome', 'ignored');
        $this->assertSame(PaymentStatus::PENDING, $payment->fresh()->status);
    }

    public function test_a_tampered_copy_cannot_burn_the_idempotency_key_of_the_genuine_callback(): void
    {
        $payment = $this->pendingCheckout();
        $genuine = $this->paymobPayload($payment);

        // Self-signed copies of the same transaction with altered order / amount / currency / integration / unknown order.
        $copies = [
            ['rejected_order', 422, ['order' => ['merchant_order_id' => 'PAY-SOMEOTHERREFERENCE0000']]],
            ['rejected_amount', 422, ['amount_cents' => 100]],
            ['rejected_currency', 422, ['currency' => 'USD']],
            ['rejected_integration', 422, ['integration_id' => 999]],
            ['unknown_order', 200, ['order' => ['id' => 424242, 'merchant_order_id' => 'PAY-UNKNOWNUNKNOWNUNKNOWN']]],
        ];
        foreach ($copies as [$outcome, $status, $override]) {
            $this->postPaymobWebhook($this->paymobPayload($payment, $override))->assertStatus($status)->assertJsonPath('outcome', $outcome);
        }

        $this->assertSame(PaymentStatus::PENDING, $payment->fresh()->status);
        $this->assertSame(5, PaymentGatewayEvent::query()->whereNull('gateway_transaction_id')->count());

        // The genuine callback is still processed, exactly once.
        $this->postPaymobWebhook($genuine)->assertOk()->assertJsonPath('outcome', 'applied');
        $this->postPaymobWebhook($genuine)->assertOk()->assertJsonPath('outcome', 'duplicate');

        $this->assertSame(PaymentStatus::PAID, $payment->fresh()->status);
        $this->assertSame(1, Subscription::query()->count());
        $this->assertSame(1, Receipt::query()->count());
    }

    public function test_a_second_successful_transaction_on_a_paid_payment_is_flagged_as_a_possible_double_charge(): void
    {
        $payment = $this->pendingCheckout();

        $this->postPaymobWebhook($this->paymobPayload($payment, ['id' => 601]))->assertOk()->assertJsonPath('outcome', 'applied');
        $this->assertFalse(AuditLog::query()->where('action', 'payment.gateway_late_success')->exists());

        // The same transaction again is a plain duplicate, not a double charge.
        $this->postPaymobWebhook($this->paymobPayload($payment, ['id' => 601]))->assertOk()->assertJsonPath('outcome', 'duplicate');
        $this->assertFalse(AuditLog::query()->where('action', 'payment.gateway_late_success')->exists());

        // A different successful transaction on the same order: ignored for delivery, audited for a refund.
        $this->postPaymobWebhook($this->paymobPayload($payment, ['id' => 602]))->assertOk()->assertJsonPath('outcome', 'ignored');

        $log = AuditLog::query()->where('action', 'payment.gateway_late_success')->sole();
        $this->assertSame('602', $log->metadata['gateway_transaction_id']);
        $this->assertSame('paid', $log->metadata['status']);
        $this->assertSame('601', $payment->fresh()->gateway_transaction_id);
        $this->assertSame(1, Subscription::query()->count());
        $this->assertSame(1, Receipt::query()->count());
    }

    public function test_a_reference_cannot_select_a_payment_that_already_has_a_gateway_order_id(): void
    {
        $payment = $this->pendingCheckout();

        // The signed order id is unknown; the unsigned merchant_order_id points at a payment that already has an order id.
        $this->postPaymobWebhook($this->paymobPayload($payment, ['order' => ['id' => 555000, 'merchant_order_id' => $payment->reference]]))
            ->assertOk()->assertJsonPath('outcome', 'unknown_order');

        $payment->refresh();
        $this->assertSame(PaymentStatus::PENDING, $payment->status);
        $this->assertSame('7001', $payment->gateway_order_id);
        $this->assertNull($payment->gateway_transaction_id);
        $this->assertSame(0, Subscription::query()->count());
        $this->assertSame(0, Receipt::query()->count());
    }
}
