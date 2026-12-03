<?php

namespace Tests\Feature;

use App\Enums\Enums\ActivationSource;
use App\Enums\Enums\PaymentStatus;
use App\Models\AuditLog;
use App\Models\DiscountVoucher;
use App\Models\DiscountVoucherRedemption;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\ServiceEntitlement;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Payments\DiscountVoucherService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesActivationData;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;
use Tests\Concerns\FakesPaymentGateway;
use Tests\Support\FakePaymentGateway;

/** Quote and checkout: server-side price, vouchers, zero-value activation, idempotency. */
class CheckoutTest extends FeatureTestCase
{
    use CreatesActivationData;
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
        $this->useFakeGateway();
    }

    private function voucher(int $percentBp, array $attributes = []): DiscountVoucher
    {
        $voucher = new DiscountVoucher;
        $voucher->code = $attributes['code'] ?? 'TEST'.strtoupper(Str::random(6));
        $voucher->percent_bp = $percentBp;
        $voucher->trainee_id = $attributes['trainee_id'] ?? null;
        $voucher->plan_id = $attributes['plan_id'] ?? null;
        $voucher->max_redemptions = $attributes['max_redemptions'] ?? 1;
        $voucher->redeemed_count = 0;
        $voucher->valid_from = $attributes['valid_from'] ?? null;
        $voucher->valid_until = $attributes['valid_until'] ?? null;
        $voucher->is_active = $attributes['is_active'] ?? true;
        $voucher->created_by = $this->admin->id;
        $voucher->save();

        return $voucher;
    }

    private function body(SubscriptionPlan $plan, array $extra = []): array
    {
        return $extra + ['plan_id' => $plan->id, 'idempotency_key' => (string) Str::uuid()];
    }

    private function as(User $user): static
    {
        Sanctum::actingAs($user);

        return $this;
    }

    // ------------------------------------------------------------------ quote

    public function test_quote_without_voucher_returns_the_server_price_and_available_methods(): void
    {
        $trainee = $this->unactivatedTrainee();

        $this->as($trainee)->postJson('/api/v1/checkout/quote', ['plan_id' => $this->plan->id])
            ->assertOk()
            ->assertExactJson(['data' => [
                'plan_id' => $this->plan->id,
                'price_minor' => 50000,
                'voucher' => null,
                'discount_minor' => 0,
                'final_minor' => 50000,
                'currency' => 'EGP',
                'payment_required' => true,
                'methods' => ['card', 'wallet'],
                'test_mode' => false,
            ]]);
    }

    public function test_quote_applies_a_20_percent_voucher_500_becomes_400(): void
    {
        $trainee = $this->unactivatedTrainee();
        $this->voucher(2000, ['code' => 'SAVE20']);

        $this->as($trainee)->postJson('/api/v1/checkout/quote', ['plan_id' => $this->plan->id, 'voucher_code' => ' save20 '])
            ->assertOk()
            ->assertJsonPath('data.price_minor', 50000)
            ->assertJsonPath('data.voucher', ['code' => 'SAVE20', 'percent_bp' => 2000])
            ->assertJsonPath('data.discount_minor', 10000)
            ->assertJsonPath('data.final_minor', 40000)
            ->assertJsonPath('data.payment_required', true);
    }

    public function test_quote_for_a_100_percent_voucher_needs_no_payment(): void
    {
        $trainee = $this->unactivatedTrainee();
        $this->voucher(10000, ['code' => 'FREE100']);

        $this->as($trainee)->postJson('/api/v1/checkout/quote', ['plan_id' => $this->plan->id, 'voucher_code' => 'FREE100'])
            ->assertOk()
            ->assertJsonPath('data.final_minor', 0)
            ->assertJsonPath('data.payment_required', false)
            ->assertJsonPath('data.methods', []);
    }

    public function test_quote_never_accepts_a_client_price_and_creates_nothing(): void
    {
        $trainee = $this->unactivatedTrainee();

        $this->as($trainee)->postJson('/api/v1/checkout/quote', ['plan_id' => $this->plan->id, 'price_minor' => 1])->assertStatus(422);
        $this->postJson('/api/v1/checkout/quote', ['plan_id' => $this->plan->id, 'final_minor' => 0])->assertStatus(422);
        $this->postJson('/api/v1/checkout/quote', ['plan_id' => $this->plan->id, 'percent_bp' => 10000])->assertStatus(422);

        $this->assertSame(0, Payment::query()->count());
    }

    public function test_quote_requires_an_authenticated_coach_or_trainee_with_a_verified_email(): void
    {
        $this->postJson('/api/v1/checkout/quote', ['plan_id' => $this->plan->id])->assertUnauthorized();
        $this->as($this->admin)->postJson('/api/v1/checkout/quote', ['plan_id' => $this->plan->id])->assertForbidden();
        $this->as($this->unactivatedTrainee(['email_verified_at' => null]))->postJson('/api/v1/checkout/quote', ['plan_id' => $this->plan->id])->assertForbidden();
    }

    public function test_quote_rejects_a_plan_of_the_other_account_type_and_inactive_plans(): void
    {
        $coachPlan = $this->makePlan('coach', ['created_by' => $this->admin->id]);
        $inactive = $this->makePlan('trainee', ['created_by' => $this->admin->id, 'is_active' => false]);
        $trainee = $this->unactivatedTrainee();

        $this->as($trainee)->postJson('/api/v1/checkout/quote', ['plan_id' => $coachPlan->id])->assertStatus(422)->assertJsonValidationErrors('plan_id');
        $this->postJson('/api/v1/checkout/quote', ['plan_id' => $inactive->id])->assertStatus(422)->assertJsonValidationErrors('plan_id');
        $this->postJson('/api/v1/checkout/quote', ['plan_id' => 999999])->assertStatus(422);
    }

    public function test_coach_quote_and_checkout_never_accept_a_voucher(): void
    {
        $coach = $this->createCoach();
        $coachPlan = $this->makePlan('coach', ['created_by' => $this->admin->id, 'price_minor' => 100000]);
        $this->voucher(10000, ['code' => 'COACHFREE']);

        $this->as($coach)->postJson('/api/v1/checkout/quote', ['plan_id' => $coachPlan->id])
            ->assertOk()->assertJsonPath('data.final_minor', 100000);

        $this->postJson('/api/v1/checkout/quote', ['plan_id' => $coachPlan->id, 'voucher_code' => 'COACHFREE'])
            ->assertStatus(422)->assertJsonPath('code', 'voucher_invalid');

        $this->postJson('/api/v1/checkout', $this->body($coachPlan, ['voucher_code' => 'COACHFREE', 'method' => 'card']))
            ->assertStatus(422)->assertJsonPath('code', 'voucher_invalid');

        $this->assertSame(0, Payment::query()->count());
    }

    // ------------------------------------------------------------- zero value

    public function test_a_100_percent_voucher_activates_without_any_gateway_call(): void
    {
        $this->useUnavailableGateway();

        $trainee = $this->unactivatedTrainee();
        $voucher = $this->voucher(10000, ['code' => 'FREE100']);

        $response = $this->as($trainee)->postJson('/api/v1/checkout', $this->body($this->plan, ['voucher_code' => 'free100']))
            ->assertCreated()
            ->assertJsonPath('data.status', 'activated');

        $payment = Payment::query()->findOrFail($response->json('data.payment_id'));
        $this->assertSame(PaymentStatus::FULLY_DISCOUNTED, $payment->status);
        $this->assertSame('fully_discounted', $payment->method->value);
        $this->assertNull($payment->gateway);
        $this->assertNull($payment->gateway_order_id);
        $this->assertNull($payment->gateway_intention_id);
        $this->assertNull($payment->gateway_transaction_id);
        $this->assertSame(50000, $payment->price_minor);
        $this->assertSame(50000, $payment->discount_minor);
        $this->assertSame(0, $payment->final_minor);
        $this->assertNull($payment->discount_id);
        $this->assertSame('FREE100', $payment->voucher_code);

        $receipt = Receipt::query()->with('lines')->where('payment_id', $payment->id)->firstOrFail();
        $this->assertSame($response->json('data.receipt_number'), $receipt->number);
        $this->assertSame(0, $receipt->total_minor);
        $this->assertSame('fully_discounted', $receipt->payment_method);
        $this->assertNull($receipt->method);
        $this->assertSame([50000, -50000], $receipt->lines->pluck('amount_minor')->all());
        $this->assertSame(['price', 'discount'], $receipt->lines->map(fn ($line) => $line->kind->value)->all());
        $this->assertStringContainsString('FREE100', $receipt->lines[1]->description);
        $this->assertStringContainsString('100%', $receipt->lines[1]->description);

        $subscription = Subscription::query()->where('user_id', $trainee->id)->firstOrFail();
        $this->assertSame('zero_value_voucher', $subscription->source->value);
        $this->assertSame($payment->id, $subscription->payment_id);

        $trainee->refresh();
        $this->assertNotNull($trainee->activated_at);
        $this->assertSame(ActivationSource::PAYMENT, $trainee->activation_source);

        $voucher->refresh();
        $this->assertSame(1, $voucher->redeemed_count);
        $this->assertSame(DiscountVoucherRedemption::REDEEMED, DiscountVoucherRedemption::query()->where('payment_id', $payment->id)->value('status'));
        $this->assertTrue(AuditLog::query()->where('action', 'voucher.redeemed')->exists());
        $this->assertTrue(AuditLog::query()->where('action', 'payment.zero_value_activated')->exists());
    }

    public function test_a_zero_value_checkout_is_idempotent_and_never_double_redeems(): void
    {
        $trainee = $this->unactivatedTrainee();
        $voucher = $this->voucher(10000, ['code' => 'FREE100', 'max_redemptions' => 5]);
        $body = $this->body($this->plan, ['voucher_code' => 'FREE100']);

        $first = $this->as($trainee)->postJson('/api/v1/checkout', $body)->assertCreated();
        $second = $this->postJson('/api/v1/checkout', $body)->assertOk();

        $this->assertSame($first->json('data'), $second->json('data'));
        $this->assertSame(1, Payment::query()->count());
        $this->assertSame(1, Subscription::query()->where('user_id', $trainee->id)->count());
        $this->assertSame(1, Receipt::query()->count());
        $this->assertSame(1, $voucher->fresh()->redeemed_count);

        // The same key for another plan is a client bug.
        $other = $this->makePlan('trainee', ['created_by' => $this->admin->id]);
        $this->postJson('/api/v1/checkout', ['plan_id' => $other->id, 'idempotency_key' => $body['idempotency_key']])
            ->assertStatus(409)->assertJsonPath('code', 'idempotency_key_reused');
    }

    public function test_zero_value_service_purchase_creates_an_entitlement_not_a_subscription(): void
    {
        $trainee = $this->unactivatedTrainee();
        $coach = $this->createCoach();
        $relationship = $this->liveRelationship($coach, $trainee);
        $service = $this->servicePlan('workout', ['created_by' => $this->admin->id]);
        $this->voucher(10000, ['code' => 'SVCFREE']);

        $this->as($trainee)->postJson('/api/v1/checkout', $this->body($service, ['relationship_id' => $relationship->id, 'service' => 'workout', 'voucher_code' => 'SVCFREE']))
            ->assertCreated()->assertJsonPath('data.status', 'activated');

        $this->assertSame(0, Subscription::query()->count());
        $entitlement = ServiceEntitlement::query()->where('relationship_id', $relationship->id)->firstOrFail();
        $this->assertSame('zero_value_voucher', $entitlement->source->value);
        $this->assertNotNull($trainee->fresh()->activated_at);
    }

    // --------------------------------------------------------- partial / paid

    public function test_partial_checkout_creates_one_checkout_with_the_final_amount_and_delivers_nothing(): void
    {
        $trainee = $this->unactivatedTrainee();
        $voucher = $this->voucher(2000, ['code' => 'SAVE20']);

        $response = $this->as($trainee)->postJson('/api/v1/checkout', $this->body($this->plan, ['voucher_code' => 'SAVE20', 'method' => 'card']))
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending');

        $payment = Payment::query()->findOrFail($response->json('data.payment_id'));

        $this->assertStringStartsWith('https://checkout.example.test/pay/', $response->json('data.checkout_url'));
        $this->assertSame(1, FakePaymentGateway::$created);

        $this->assertSame(PaymentStatus::PENDING, $payment->status);
        $this->assertSame(50000, $payment->price_minor);
        $this->assertSame(10000, $payment->discount_minor);
        $this->assertSame(40000, $payment->final_minor);
        $this->assertSame('fake', $payment->gateway);
        $this->assertSame('int_1', $payment->gateway_intention_id);
        $this->assertSame('7001', $payment->gateway_order_id);
        $this->assertNotNull($payment->checkout_expires_at);
        $this->assertNull($payment->paid_at);

        $this->assertSame(1, $voucher->fresh()->redeemed_count);
        $this->assertSame(DiscountVoucherRedemption::RESERVED, DiscountVoucherRedemption::query()->where('payment_id', $payment->id)->value('status'));

        // Nothing is delivered before the signed callback.
        $this->assertSame(0, Subscription::query()->count());
        $this->assertSame(0, Receipt::query()->count());
        $this->assertNull($trainee->fresh()->activated_at);
    }

    public function test_an_idempotent_retry_returns_the_same_checkout_and_sends_no_second_request(): void
    {
        $trainee = $this->unactivatedTrainee();
        $body = $this->body($this->plan, ['method' => 'wallet']);

        $first = $this->as($trainee)->postJson('/api/v1/checkout', $body)->assertCreated();
        $second = $this->postJson('/api/v1/checkout', $body)->assertOk();

        $this->assertSame($first->json('data'), $second->json('data'));
        $this->assertSame(1, FakePaymentGateway::$created);
        $this->assertSame(1, Payment::query()->count());
    }

    public function test_a_second_checkout_for_the_same_purchase_returns_the_pending_one(): void
    {
        $trainee = $this->unactivatedTrainee();

        $first = $this->as($trainee)->postJson('/api/v1/checkout', $this->body($this->plan, ['method' => 'card']))->assertCreated();
        $second = $this->postJson('/api/v1/checkout', $this->body($this->plan, ['method' => 'card']))->assertOk();

        $this->assertSame($first->json('data.payment_id'), $second->json('data.payment_id'));
        $this->assertSame(1, FakePaymentGateway::$created);
        $this->assertSame(1, Payment::query()->count());
    }

    public function test_a_pending_checkout_with_another_voucher_is_never_handed_out(): void
    {
        $trainee = $this->unactivatedTrainee();
        $this->voucher(2000, ['code' => 'SAVE20']);
        $this->voucher(10000, ['code' => 'FREE100']);

        $pending = $this->as($trainee)->postJson('/api/v1/checkout', $this->body($this->plan, ['voucher_code' => 'SAVE20', 'method' => 'card']))->assertCreated()->json('data.payment_id');

        // A different voucher, or none, must not silently return the 20% checkout.
        $this->postJson('/api/v1/checkout', $this->body($this->plan, ['voucher_code' => 'FREE100']))
            ->assertStatus(409)->assertJsonPath('code', 'pending_checkout_differs');
        $this->postJson('/api/v1/checkout', $this->body($this->plan, ['method' => 'card']))
            ->assertStatus(409)->assertJsonPath('code', 'pending_checkout_differs');
        $this->assertSame(1, Payment::query()->count());
        $this->assertSame(0, (int) DiscountVoucher::query()->where('code', 'FREE100')->value('redeemed_count'));

        // The same voucher still replays the pending checkout; after canceling it, the 100% voucher activates for free.
        $this->postJson('/api/v1/checkout', $this->body($this->plan, ['voucher_code' => 'SAVE20', 'method' => 'card']))->assertOk()->assertJsonPath('data.payment_id', $pending);
        $this->postJson("/api/v1/payments/{$pending}/cancel")->assertOk();
        $this->postJson('/api/v1/checkout', $this->body($this->plan, ['voucher_code' => 'FREE100']))->assertCreated()->assertJsonPath('data.status', 'activated');
    }

    public function test_reusing_an_idempotency_key_with_another_voucher_is_refused(): void
    {
        $trainee = $this->unactivatedTrainee();
        $this->voucher(2000, ['code' => 'SAVE20']);
        $key = (string) Str::uuid();

        $this->as($trainee)->postJson('/api/v1/checkout', ['plan_id' => $this->plan->id, 'idempotency_key' => $key, 'voucher_code' => 'SAVE20', 'method' => 'card'])->assertCreated();
        foreach ([null, 'OTHER123', '!!!'] as $code) {
            $this->postJson('/api/v1/checkout', array_filter(['plan_id' => $this->plan->id, 'idempotency_key' => $key, 'voucher_code' => $code, 'method' => 'card']))
                ->assertStatus(409)->assertJsonPath('code', 'idempotency_key_reused');
        }
        // Case and spacing do not matter.
        $this->postJson('/api/v1/checkout', ['plan_id' => $this->plan->id, 'idempotency_key' => $key, 'voucher_code' => ' save20 ', 'method' => 'card'])->assertOk();
    }

    public function test_pending_checkout_mismatches_do_not_count_as_failed_voucher_attempts_and_expired_ones_revalidate(): void
    {
        $trainee = $this->unactivatedTrainee();
        $voucher = $this->voucher(2000, ['code' => 'SAVE20']);
        $this->as($trainee)->postJson('/api/v1/checkout', $this->body($this->plan, ['voucher_code' => 'SAVE20', 'method' => 'card']))->assertCreated();

        $this->postJson('/api/v1/checkout', $this->body($this->plan, ['voucher_code' => ' save20 ', 'method' => 'card']))->assertOk();
        $this->postJson('/api/v1/checkout', $this->body($this->plan, ['voucher_code' => 'GUESS1234', 'method' => 'card']))->assertStatus(409);
        $this->assertSame(0, RateLimiter::attempts(DiscountVoucherService::failureKey($trainee)));

        // After the checkout expires, a since-deactivated voucher is validated again and refused.
        $voucher->forceFill(['is_active' => false])->save();
        $this->travel((int) config('payments.checkout_ttl_minutes', 30) + 1)->minutes();
        $this->postJson('/api/v1/checkout', $this->body($this->plan, ['voucher_code' => 'SAVE20', 'method' => 'card']))
            ->assertStatus(422)->assertJsonPath('code', 'voucher_invalid');
    }

    public function test_a_coach_with_a_pending_checkout_never_gets_a_discount_by_sending_a_code(): void
    {
        $coach = $this->createCoach();
        $coachPlan = $this->makePlan('coach', ['created_by' => $this->admin->id, 'price_minor' => 100000]);
        $this->voucher(10000, ['code' => 'COACHFREE']);
        $this->as($coach)->postJson('/api/v1/checkout', $this->body($coachPlan, ['method' => 'card']))->assertCreated();

        $this->postJson('/api/v1/checkout', $this->body($coachPlan, ['voucher_code' => 'COACHFREE', 'method' => 'card']))
            ->assertStatus(409)->assertJsonPath('code', 'pending_checkout_differs');
        $this->assertSame(100000, Payment::query()->sole()->final_minor);
    }

    public function test_paid_checkout_answers_503_when_the_gateway_is_not_configured(): void
    {
        $this->useUnavailableGateway();
        $trainee = $this->unactivatedTrainee();
        $this->voucher(2000, ['code' => 'SAVE20']);

        $this->as($trainee)->postJson('/api/v1/checkout', $this->body($this->plan, ['voucher_code' => 'SAVE20', 'method' => 'card']))
            ->assertStatus(503)->assertJsonPath('code', 'payments_unavailable');

        $this->postJson('/api/v1/checkout/quote', ['plan_id' => $this->plan->id])->assertOk()->assertJsonPath('data.methods', []);

        $this->assertSame(0, Payment::query()->count());
        $this->assertSame(0, DiscountVoucher::query()->sum('redeemed_count'));
    }

    public function test_a_paid_checkout_needs_an_available_method_and_a_uuid_key(): void
    {
        $trainee = $this->unactivatedTrainee();

        $this->as($trainee)->postJson('/api/v1/checkout', $this->body($this->plan))->assertStatus(422)->assertJsonValidationErrors('method');
        $this->postJson('/api/v1/checkout', $this->body($this->plan, ['method' => 'cash']))->assertStatus(422)->assertJsonValidationErrors('method');
        $this->postJson('/api/v1/checkout', ['plan_id' => $this->plan->id, 'method' => 'card'])->assertStatus(422)->assertJsonValidationErrors('idempotency_key');
        $this->postJson('/api/v1/checkout', ['plan_id' => $this->plan->id, 'method' => 'card', 'idempotency_key' => 'not-a-uuid'])->assertStatus(422);

        FakePaymentGateway::$methods = ['card'];
        $this->postJson('/api/v1/checkout', $this->body($this->plan, ['method' => 'wallet']))->assertStatus(422)->assertJsonValidationErrors('method');

    }

    public function test_a_gateway_failure_fails_the_payment_and_releases_the_voucher(): void
    {
        FakePaymentGateway::$failCheckout = true;
        $trainee = $this->unactivatedTrainee();
        $voucher = $this->voucher(2000, ['code' => 'SAVE20']);

        $this->as($trainee)->postJson('/api/v1/checkout', $this->body($this->plan, ['voucher_code' => 'SAVE20', 'method' => 'card']))
            ->assertStatus(502)->assertJsonPath('code', 'gateway_error');

        $payment = Payment::query()->firstOrFail();
        $this->assertSame(PaymentStatus::FAILED, $payment->status);
        $this->assertSame('gateway_error', $payment->failure_reason);
        $this->assertSame(0, $voucher->fresh()->redeemed_count);
        $this->assertSame(DiscountVoucherRedemption::RELEASED, DiscountVoucherRedemption::query()->value('status'));

        // The voucher is usable again and a new key starts a new checkout.
        FakePaymentGateway::$failCheckout = false;
        $this->postJson('/api/v1/checkout', $this->body($this->plan, ['voucher_code' => 'SAVE20', 'method' => 'card']))->assertCreated();
        $this->assertSame(1, $voucher->fresh()->redeemed_count);
    }

    public function test_coach_pays_the_full_price_online(): void
    {
        $coach = $this->createCoach();
        $coachPlan = $this->makePlan('coach', ['created_by' => $this->admin->id, 'price_minor' => 100000]);

        $response = $this->as($coach)->postJson('/api/v1/checkout', $this->body($coachPlan, ['method' => 'card']))->assertCreated();

        $payment = Payment::query()->findOrFail($response->json('data.payment_id'));
        $this->assertSame('coach', $payment->account_type->value);
        $this->assertSame(100000, $payment->final_minor);
        $this->assertNull($payment->voucher_id);
        $this->assertSame(0, Subscription::query()->where('user_id', $coach->id)->count());
    }

    public function test_service_purchase_uses_the_coach_price_override_and_needs_the_own_relationship(): void
    {
        $trainee = $this->unactivatedTrainee();
        $coach = $this->createCoach();
        $relationship = $this->liveRelationship($coach, $trainee);
        $service = $this->servicePlan('nutrition', ['created_by' => $this->admin->id, 'price_minor' => 80000]);

        $this->as($trainee)->postJson('/api/v1/checkout', $this->body($service, ['method' => 'card']))
            ->assertStatus(422)->assertJsonValidationErrors('relationship_id');
        $this->postJson('/api/v1/checkout', $this->body($service, ['method' => 'card', 'relationship_id' => $relationship->id, 'service' => 'workout']))
            ->assertStatus(422)->assertJsonValidationErrors('service');

        $other = $this->createTrainee();
        $this->as($other)->postJson('/api/v1/checkout', $this->body($service, ['method' => 'card', 'relationship_id' => $relationship->id]))
            ->assertStatus(422)->assertJsonValidationErrors('relationship_id');

        $response = $this->as($trainee)->postJson('/api/v1/checkout', $this->body($service, ['method' => 'card', 'relationship_id' => $relationship->id, 'service' => 'nutrition']))
            ->assertCreated();

        $payment = Payment::query()->findOrFail($response->json('data.payment_id'));
        $this->assertSame($relationship->id, $payment->relationship_id);
        $this->assertSame('nutrition', $payment->service->value);
        $this->assertSame(80000, $payment->final_minor);
    }

    // --------------------------------------------------------- payment status

    public function test_the_owner_polls_the_payment_even_before_activation_and_others_get_404(): void
    {
        $trainee = $this->unactivatedTrainee();

        $id = $this->as($trainee)->postJson('/api/v1/checkout', $this->body($this->plan, ['method' => 'card']))->json('data.payment_id');

        $this->getJson("/api/v1/payments/{$id}")->assertOk()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.gateway', 'fake')
            ->assertJsonPath('data.final_minor', 50000)
            ->assertJsonPath('data.method', 'card')
            ->assertJsonPath('data.receipt_number', null);
        $this->assertNotNull($this->getJson("/api/v1/payments/{$id}")->json('data.checkout_url'));
        $this->assertArrayNotHasKey('gateway_order_id', $this->getJson("/api/v1/payments/{$id}")->json('data'));

        $this->as($this->unactivatedTrainee())->getJson("/api/v1/payments/{$id}")->assertNotFound();
        $this->as($this->createCoach())->getJson("/api/v1/payments/{$id}")->assertNotFound();

        $this->as($this->admin)->getJson("/api/v1/payments/{$id}")->assertForbidden();
        $this->as($this->admin)->getJson("/api/v1/admin/payments/{$id}")->assertOk()->assertJsonPath('data.gateway_order_id', '7001')->assertJsonPath('data.checkout_url', null);
    }

    public function test_receipts_of_other_users_are_not_visible(): void
    {
        $trainee = $this->unactivatedTrainee();
        $this->voucher(10000, ['code' => 'FREE100']);
        $this->as($trainee)->postJson('/api/v1/checkout', $this->body($this->plan, ['voucher_code' => 'FREE100']))->assertCreated();
        $receiptId = Receipt::query()->value('id');
        $this->as($trainee->refresh());

        $this->getJson("/api/v1/receipts/{$receiptId}")->assertOk()
            ->assertJsonPath('data.method', 'fully_discounted')
            ->assertJsonPath('data.total_minor', 0)
            ->assertJsonPath('data.lines.1.amount_minor', -50000);

        $this->as($this->createTrainee())->getJson("/api/v1/receipts/{$receiptId}")->assertNotFound();
    }

    // ------------------------------------------------------------------ expiry

    public function test_the_expiry_command_expires_stale_checkouts_and_releases_their_vouchers(): void
    {
        $stale = $this->unactivatedTrainee();
        $fresh = $this->unactivatedTrainee();
        $voucher = $this->voucher(2000, ['code' => 'SAVE20', 'max_redemptions' => 2]);

        $staleId = $this->as($stale)->postJson('/api/v1/checkout', $this->body($this->plan, ['voucher_code' => 'SAVE20', 'method' => 'card']))->json('data.payment_id');
        $freshId = $this->as($fresh)->postJson('/api/v1/checkout', $this->body($this->plan, ['voucher_code' => 'SAVE20', 'method' => 'card']))->json('data.payment_id');
        $this->assertSame(2, $voucher->fresh()->redeemed_count);

        Payment::query()->whereKey($staleId)->update(['checkout_expires_at' => now()->subMinute()]);

        $this->artisan('payments:expire-checkouts')->expectsOutputToContain('Expired 1')->assertSuccessful();

        $this->assertSame(PaymentStatus::EXPIRED, Payment::query()->findOrFail($staleId)->status);
        $this->assertSame(PaymentStatus::PENDING, Payment::query()->findOrFail($freshId)->status);
        $this->assertSame(1, $voucher->fresh()->redeemed_count);
        $this->assertSame(DiscountVoucherRedemption::RELEASED, DiscountVoucherRedemption::query()->where('payment_id', $staleId)->value('status'));
        $this->assertTrue(AuditLog::query()->where('action', 'payment.gateway_expired')->exists());

        // Idempotent: nothing left to expire.
        $this->artisan('payments:expire-checkouts')->expectsOutputToContain('Expired 0')->assertSuccessful();
    }

    // ------------------------------------------------- review hardening (S5, S8, S9, D1)

    public function test_a_partial_voucher_never_rounds_down_to_a_free_purchase(): void
    {
        $tiny = $this->makePlan('trainee', ['price_minor' => 50, 'created_by' => $this->admin->id]);
        $trainee = $this->unactivatedTrainee();
        $this->voucher(9999, ['code' => 'ALMOSTFREE']);

        $this->as($trainee)->postJson('/api/v1/checkout/quote', ['plan_id' => $tiny->id, 'voucher_code' => 'ALMOSTFREE'])
            ->assertOk()
            ->assertJsonPath('data.final_minor', 1)
            ->assertJsonPath('data.discount_minor', 49)
            ->assertJsonPath('data.payment_required', true);

        // It goes through the gateway, not the zero-value path.
        $this->postJson('/api/v1/checkout', $this->body($tiny, ['voucher_code' => 'ALMOSTFREE', 'method' => 'card']))
            ->assertCreated()->assertJsonPath('data.status', 'pending');
        $this->assertSame(1, FakePaymentGateway::$created);
        $this->assertSame(1, Payment::query()->value('final_minor'));
        $this->assertSame(0, Subscription::query()->count());
    }

    public function test_a_pending_checkout_past_its_expiry_is_closed_inline_and_never_handed_out_again(): void
    {
        $trainee = $this->unactivatedTrainee();
        $voucher = $this->voucher(2000, ['code' => 'SAVE20']);
        $key = (string) Str::uuid();

        $old = $this->as($trainee)->postJson('/api/v1/checkout', ['plan_id' => $this->plan->id, 'voucher_code' => 'SAVE20', 'method' => 'card', 'idempotency_key' => $key])->assertCreated();
        $oldId = $old->json('data.payment_id');
        Payment::query()->whereKey($oldId)->update(['checkout_expires_at' => now()->subMinute()]); // the cron has not run yet

        // Replaying the old key reports it closed, without the expired checkout_url.
        $replay = $this->postJson('/api/v1/checkout', ['plan_id' => $this->plan->id, 'voucher_code' => 'SAVE20', 'method' => 'card', 'idempotency_key' => $key])->assertOk();
        $replay->assertJsonPath('data.status', 'expired')->assertJsonMissingPath('data.checkout_url');
        $this->assertSame(0, $voucher->fresh()->redeemed_count);
        $this->assertNull(Payment::query()->findOrFail($oldId)->checkout_url);

        // A second stale pending checkout is closed inline when a new key asks for the same purchase.
        $second = $this->postJson('/api/v1/checkout', $this->body($this->plan, ['method' => 'card']))->assertCreated();
        Payment::query()->whereKey($second->json('data.payment_id'))->update(['checkout_expires_at' => now()->subMinute()]);

        $third = $this->postJson('/api/v1/checkout', $this->body($this->plan, ['method' => 'card']))->assertCreated();
        $this->assertNotSame($second->json('data.payment_id'), $third->json('data.payment_id'));
        $this->assertSame(PaymentStatus::EXPIRED, Payment::query()->findOrFail($second->json('data.payment_id'))->status);
        $this->assertSame(PaymentStatus::PENDING, Payment::query()->findOrFail($third->json('data.payment_id'))->status);
    }

    public function test_another_user_replaying_an_idempotency_key_gets_their_own_checkout_and_nothing_of_the_first(): void
    {
        $alice = $this->unactivatedTrainee();
        $bob = $this->unactivatedTrainee();
        $key = (string) Str::uuid();

        $a = $this->as($alice)->postJson('/api/v1/checkout', ['plan_id' => $this->plan->id, 'method' => 'card', 'idempotency_key' => $key])->assertCreated();
        $b = $this->as($bob)->postJson('/api/v1/checkout', ['plan_id' => $this->plan->id, 'method' => 'card', 'idempotency_key' => $key])->assertCreated();

        $this->assertNotSame($a->json('data.payment_id'), $b->json('data.payment_id'));
        $this->assertNotSame($a->json('data.checkout_url'), $b->json('data.checkout_url'));
        $this->assertSame($bob->id, Payment::query()->findOrFail($b->json('data.payment_id'))->user_id);
        $this->assertSame($alice->id, Payment::query()->findOrFail($a->json('data.payment_id'))->user_id);

        // Bob cannot read Alice's payment, with or without the key.
        $this->getJson('/api/v1/payments/'.$a->json('data.payment_id'))->assertNotFound();
        // The same key by the same user for another purchase is refused.
        $other = $this->makePlan('trainee', ['created_by' => $this->admin->id]);
        $this->postJson('/api/v1/checkout', ['plan_id' => $other->id, 'method' => 'card', 'idempotency_key' => $key])->assertStatus(409)->assertJsonPath('code', 'idempotency_key_reused');
    }

    public function test_an_unactivated_trainee_reads_only_their_own_payment(): void
    {
        $alice = $this->unactivatedTrainee();
        $bob = $this->unactivatedTrainee();

        $aliceId = $this->as($alice)->postJson('/api/v1/checkout', $this->body($this->plan, ['method' => 'card']))->json('data.payment_id');
        $bobId = $this->as($bob)->postJson('/api/v1/checkout', $this->body($this->plan, ['method' => 'wallet']))->json('data.payment_id');

        $this->getJson("/api/v1/payments/{$bobId}")->assertOk()->assertJsonPath('data.method', 'wallet');
        $this->getJson("/api/v1/payments/{$aliceId}")->assertNotFound();
        $this->getJson('/api/v1/payments')->assertForbidden(); // the history list stays behind the activation gate
    }

    public function test_an_account_with_an_open_checkout_cannot_be_deleted_until_it_is_closed(): void
    {
        $trainee = $this->unactivatedTrainee();
        $voucher = $this->voucher(2000, ['code' => 'SAVE20']);
        $paymentId = $this->as($trainee)->postJson('/api/v1/checkout', $this->body($this->plan, ['voucher_code' => 'SAVE20', 'method' => 'card']))->json('data.payment_id');

        $this->postJson('/api/v1/auth/account/delete', ['password' => 'Password123', 'confirm' => true])
            ->assertStatus(409)->assertJsonPath('code', 'account_deletion_blocked_pending_payment');
        $this->assertNull($trainee->fresh()->account_deleted_at);
        $this->assertSame(PaymentStatus::PENDING, Payment::query()->findOrFail($paymentId)->status);
        $this->assertSame(1, $voucher->fresh()->redeemed_count);

        Payment::query()->whereKey($paymentId)->update(['checkout_expires_at' => now()->subMinute()]);
        $this->artisan('payments:expire-checkouts')->assertSuccessful();

        $this->postJson('/api/v1/auth/account/delete', ['password' => 'Password123', 'confirm' => true])->assertOk();
        $this->assertNotNull($trainee->fresh()->account_deleted_at);
        // The payment history is retained, the voucher slot was already given back.
        $this->assertSame(PaymentStatus::EXPIRED, Payment::query()->findOrFail($paymentId)->status);
        $this->assertSame(0, $voucher->fresh()->redeemed_count);
    }

    public function test_deleting_an_account_releases_a_stray_reserved_voucher_slot(): void
    {
        $trainee = $this->unactivatedTrainee();
        $voucher = $this->voucher(2000, ['code' => 'SAVE20']);
        // A reservation without a pending payment cannot happen normally; it must never lock the voucher forever.
        $voucher->forceFill(['redeemed_count' => 1])->save();
        DB::table('discount_voucher_redemptions')->insert([
            'voucher_id' => $voucher->id, 'user_id' => $trainee->id, 'payment_id' => null, 'status' => 'reserved',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->as($trainee)->postJson('/api/v1/auth/account/delete', ['password' => 'Password123', 'confirm' => true])->assertOk();

        $this->assertSame(0, $voucher->fresh()->redeemed_count);
        $this->assertSame('released', DiscountVoucherRedemption::query()->value('status'));
    }

    public function test_a_payment_closed_while_the_gateway_call_was_in_flight_never_gets_a_checkout_url(): void
    {
        FakePaymentGateway::$onCreate = function (): void {
            // The checkout closed (expired) between the commit and the gateway answer.
            Payment::query()->update(['status' => 'expired']);
        };
        $trainee = $this->unactivatedTrainee();

        $this->as($trainee)->postJson('/api/v1/checkout', $this->body($this->plan, ['method' => 'card']))->assertCreated();

        $payment = Payment::query()->sole();
        $this->assertSame(PaymentStatus::EXPIRED, $payment->status);
        $this->assertNull($payment->checkout_url);
        $this->assertSame('7001', $payment->gateway_order_id);
        $this->assertFalse(AuditLog::query()->where('action', 'payment.gateway_checkout_created')->exists());
    }
}
