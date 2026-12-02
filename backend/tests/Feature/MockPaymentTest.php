<?php

namespace Tests\Feature;

use App\Enums\Enums\PaymentStatus;
use App\Models\AuditLog;
use App\Models\DiscountVoucher;
use App\Models\DiscountVoucherRedemption;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Providers\AppServiceProvider;
use App\Services\Payments\CheckoutService;
use App\Services\Payments\Contracts\PaymentGateway;
use App\Services\Payments\Mock\MockPaymentGateway;
use App\Services\Payments\UnavailablePaymentGateway;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesActivationData;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;
use Tests\Concerns\FakesPaymentGateway;
use Tests\Support\FakePaymentGateway;

/** The mock gateway (PAYMENTS_GATEWAY=mock): checkout, completion by API and by the signed page, vouchers on top of it. */
class MockPaymentTest extends FeatureTestCase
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
        $this->useMockGateway();
    }

    private function voucher(int $percentBp, string $code, array $attributes = []): DiscountVoucher
    {
        $voucher = new DiscountVoucher;
        $voucher->code = $code;
        $voucher->percent_bp = $percentBp;
        $voucher->trainee_id = $attributes['trainee_id'] ?? null;
        $voucher->max_redemptions = $attributes['max_redemptions'] ?? 1;
        $voucher->redeemed_count = 0;
        $voucher->is_active = true;
        $voucher->created_by = $this->admin->id;
        $voucher->save();

        return $voucher;
    }

    private function complete(Payment $payment, string $outcome, ?User $as = null)
    {
        Sanctum::actingAs($as ?? User::query()->findOrFail($payment->user_id));

        return $this->postJson("/api/v1/payments/{$payment->id}/mock/complete", ['outcome' => $outcome]);
    }

    private function signedShow(Payment $payment): string
    {
        return URL::temporarySignedRoute('payments.mock.show', now()->addMinutes(30), ['payment' => $payment->id]);
    }

    private function signedAction(Payment $payment, string $outcome): string
    {
        return URL::temporarySignedRoute('payments.mock.complete', now()->addMinutes(30), ['payment' => $payment->id, 'outcome' => $outcome]);
    }

    // ------------------------------------------------------------------ gateway and checkout

    public function test_the_mock_gateway_is_bound_only_when_configured_and_offers_the_card_method(): void
    {
        $this->assertInstanceOf(MockPaymentGateway::class, app(PaymentGateway::class));
        $this->assertSame(['card'], app(PaymentGateway::class)->availableMethods());

        config(['payments.gateway' => 'none']);
        $this->app->bind(PaymentGateway::class, fn () => config('payments.gateway') === 'mock' ? new MockPaymentGateway : new UnavailablePaymentGateway);
        $this->assertSame('none', app(PaymentGateway::class)->name());
    }

    public function test_quote_and_checkout_carry_test_mode_and_a_signed_checkout_url(): void
    {
        $trainee = $this->unactivatedTrainee();
        Sanctum::actingAs($trainee);

        $this->postJson('/api/v1/checkout/quote', ['plan_id' => $this->plan->id])->assertOk()
            ->assertJsonPath('data.test_mode', true)->assertJsonPath('data.methods', ['card']);

        $response = $this->postJson('/api/v1/checkout', ['plan_id' => $this->plan->id, 'method' => 'card', 'idempotency_key' => (string) Str::uuid()])
            ->assertCreated()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.test_mode', true);

        $payment = Payment::query()->findOrFail($response->json('data.payment_id'));
        $this->assertSame('mock', $payment->gateway);
        $this->assertSame('mock_int_'.$payment->id, $payment->gateway_intention_id);
        $this->assertSame('mock_'.$payment->id, $payment->gateway_order_id);
        $this->assertSame(50000, $payment->final_minor);
        $this->assertSame($payment->checkout_url, $response->json('data.checkout_url'));
        $this->assertStringContainsString("/payments/mock/{$payment->id}", $payment->checkout_url);
        $this->assertStringContainsString('signature=', $payment->checkout_url);

        // Route controllers are cached per request cycle in tests: ask a freshly built service for the other binding.
        $this->assertTrue(app(CheckoutService::class)->testMode());
        $this->useUnavailableGateway();
        $this->assertFalse(app(CheckoutService::class)->testMode());
        $this->useFakeGateway();
        $this->assertFalse(app(CheckoutService::class)->testMode());
    }

    // ------------------------------------------------------------------ API completion

    public function test_a_successful_completion_pays_activates_once_and_issues_one_receipt(): void
    {
        $trainee = $this->unactivatedTrainee();
        $voucher = $this->voucher(2000, 'SAVE20XX');
        $payment = $this->checkoutFor($trainee, $this->plan, ['voucher_code' => 'SAVE20XX']);
        $this->assertSame(40000, $payment->final_minor);

        $this->complete($payment, 'success')->assertOk()
            ->assertJsonPath('data.status', 'paid')->assertJsonPath('data.test_mode', true)->assertJsonPath('data.checkout_url', null);

        $payment->refresh();
        $this->assertSame(PaymentStatus::PAID, $payment->status);
        $this->assertNotNull($payment->paid_at);
        $this->assertSame('mock_txn_'.$payment->id, $payment->gateway_transaction_id);
        $this->assertNull($payment->checkout_url);
        $this->assertSame(40000, $payment->final_minor);
        $this->assertNotNull($trainee->fresh()->activated_at);
        $this->assertSame(1, Subscription::query()->where('payment_id', $payment->id)->count());
        $this->assertSame(1, Receipt::query()->where('payment_id', $payment->id)->count());
        $this->assertSame(DiscountVoucherRedemption::REDEEMED, DiscountVoucherRedemption::query()->where('payment_id', $payment->id)->value('status'));
        $this->assertSame(1, AuditLog::query()->where('action', 'payment.gateway_paid')->count());

        // Idempotent: a second success never delivers twice.
        $this->complete($payment, 'success')->assertOk()->assertJsonPath('data.status', 'paid');
        $this->assertSame(1, Subscription::query()->where('payment_id', $payment->id)->count());
        $this->assertSame(1, Receipt::query()->where('payment_id', $payment->id)->count());
        $this->assertSame(1, $voucher->fresh()->redeemed_count);

        // A decline on a paid payment is a conflict.
        $this->complete($payment, 'decline')->assertStatus(409)->assertJsonPath('code', 'payment_not_pending');
    }

    public function test_a_decline_keeps_the_payment_pending_and_it_can_still_succeed(): void
    {
        $payment = $this->checkoutFor($this->unactivatedTrainee(), $this->plan);

        $this->complete($payment, 'decline')->assertOk()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.failure_reason', 'last_attempt_declined');
        $this->assertSame(0, Subscription::query()->count());
        $this->assertSame(0, Receipt::query()->count());

        $this->complete($payment, 'success')->assertOk()->assertJsonPath('data.status', 'paid')->assertJsonPath('data.failure_reason', null);
        $this->assertSame(1, Subscription::query()->count());
    }

    public function test_only_the_owner_can_complete_their_own_payment_and_the_amount_is_never_client_input(): void
    {
        $owner = $this->unactivatedTrainee();
        $payment = $this->checkoutFor($owner, $this->plan);

        $this->complete($payment, 'success', $this->createTrainee())->assertNotFound();
        $this->complete($payment, 'success', $this->createCoach())->assertNotFound();
        $this->complete($payment, 'success', $this->admin)->assertForbidden();
        $this->assertSame(PaymentStatus::PENDING, $payment->fresh()->status);

        Sanctum::actingAs($owner);
        $this->postJson("/api/v1/payments/{$payment->id}/mock/complete", ['outcome' => 'success', 'amount' => 1, 'final_minor' => 1, 'status' => 'paid'])->assertOk();
        $this->assertSame(50000, $payment->fresh()->final_minor);

        $this->postJson("/api/v1/payments/{$payment->id}/mock/complete", ['outcome' => 'maybe'])->assertStatus(422);
        $this->postJson("/api/v1/payments/{$payment->id}/mock/complete", [])->assertStatus(422);
        $this->app->make('auth')->forgetGuards();
    }

    public function test_unauthenticated_requests_are_refused(): void
    {
        $payment = $this->checkoutFor($this->unactivatedTrainee(), $this->plan);
        $this->app->make('auth')->forgetGuards();

        $this->postJson("/api/v1/payments/{$payment->id}/mock/complete", ['outcome' => 'success'])->assertUnauthorized();
    }

    public function test_it_is_404_for_a_non_mock_payment_and_when_the_bound_gateway_is_not_mock(): void
    {
        $this->useFakeGateway();
        $fake = $this->checkoutFor($this->unactivatedTrainee(), $this->plan);
        $this->assertSame('fake', $fake->gateway);
        $this->complete($fake, 'success')->assertNotFound();
        $this->assertSame(PaymentStatus::PENDING, $fake->fresh()->status);

        $this->useMockGateway();
        $mock = $this->checkoutFor($this->unactivatedTrainee(), $this->plan);
        $this->useUnavailableGateway();
        $this->complete($mock, 'success')->assertNotFound();
        $this->assertSame(PaymentStatus::PENDING, $mock->fresh()->status);
    }

    public function test_an_expired_checkout_is_closed_and_answers_409_and_releases_the_voucher(): void
    {
        $trainee = $this->unactivatedTrainee();
        $voucher = $this->voucher(2000, 'EXPIRE20X');
        $payment = $this->checkoutFor($trainee, $this->plan, ['voucher_code' => 'EXPIRE20X']);
        $this->assertSame(1, $voucher->fresh()->redeemed_count);

        Payment::query()->whereKey($payment->id)->update(['checkout_expires_at' => now()->subMinute()]);

        $this->complete($payment, 'success')->assertStatus(409)->assertJsonPath('code', 'checkout_expired');

        $payment->refresh();
        $this->assertSame(PaymentStatus::EXPIRED, $payment->status);
        $this->assertNull($payment->checkout_url);
        $this->assertSame(0, $voucher->fresh()->redeemed_count);
        $this->assertSame(0, Subscription::query()->count());
    }

    public function test_a_canceled_payment_cannot_be_completed(): void
    {
        $payment = $this->checkoutFor($this->unactivatedTrainee(), $this->plan);
        $this->postJson("/api/v1/payments/{$payment->id}/cancel")->assertOk();

        $this->complete($payment, 'success')->assertStatus(409)->assertJsonPath('code', 'payment_not_pending');
        $this->assertSame(0, Subscription::query()->count());
    }

    public function test_a_coach_checkout_completes_and_starts_the_coach_subscription(): void
    {
        $coach = $this->createCoach();
        $coachPlan = $this->makePlan('coach', ['created_by' => $this->admin->id, 'price_minor' => 100000]);

        $payment = $this->checkoutFor($coach, $coachPlan);
        $this->complete($payment, 'success')->assertOk()->assertJsonPath('data.status', 'paid');

        $this->assertSame(1, Subscription::query()->where('user_id', $coach->id)->count());
    }

    // ------------------------------------------------------------------ signed web page

    public function test_the_signed_page_shows_only_plan_amount_voucher_and_the_test_mode_banner(): void
    {
        $trainee = $this->unactivatedTrainee();
        $this->voucher(2000, 'WEBSAVE20');
        $payment = $this->checkoutFor($trainee, $this->plan, ['voucher_code' => 'WEBSAVE20']);
        $this->app->make('auth')->forgetGuards();

        $this->get($payment->checkout_url)->assertOk()
            ->assertSee('TEST MODE')
            ->assertSee($this->plan->name)
            ->assertSee('400.00 EGP')
            ->assertDontSee('WEBSAVE20')
            ->assertSee('Simulate success')->assertSee('Simulate decline')
            ->assertDontSee($trainee->email)->assertDontSee($payment->reference);

        // Unsigned or tampered links are refused.
        $this->get("/payments/mock/{$payment->id}")->assertForbidden();
        $this->get($payment->checkout_url.'x')->assertForbidden();
        $this->post("/payments/mock/{$payment->id}/success")->assertForbidden();
    }

    public function test_the_signed_page_decline_returns_to_the_page_and_success_activates_once(): void
    {
        $trainee = $this->unactivatedTrainee();
        $payment = $this->checkoutFor($trainee, $this->plan);
        $this->app->make('auth')->forgetGuards();

        $this->post($this->signedAction($payment, 'decline'))->assertRedirect()->assertSessionHas('error');
        $this->assertSame('last_attempt_declined', $payment->fresh()->failure_reason);
        $this->assertSame(PaymentStatus::PENDING, $payment->fresh()->status);

        $this->post($this->signedAction($payment, 'success'))->assertOk()->assertSee('Test payment completed');
        $this->assertSame(PaymentStatus::PAID, $payment->fresh()->status);
        $this->assertNotNull($trainee->fresh()->activated_at);

        // The page is only for a pending mock payment.
        $this->get($this->signedShow($payment))->assertNotFound();
        $this->post($this->signedAction($payment, 'success'))->assertNotFound();
        $this->assertSame(1, Subscription::query()->count());
    }

    public function test_the_mock_gateway_is_never_bound_in_production_even_if_configured(): void
    {
        config(['payments.gateway' => 'mock']);
        $this->app['env'] = 'production';
        (new AppServiceProvider($this->app))->register();

        $this->assertSame('none', app(PaymentGateway::class)->name());
        $this->assertFalse(app(PaymentGateway::class)->isConfigured());

        $this->app['env'] = 'testing';
    }

    public function test_signed_links_cannot_be_moved_to_another_payment_or_used_after_they_expire(): void
    {
        $a = $this->checkoutFor($this->unactivatedTrainee(), $this->plan);
        $b = $this->checkoutFor($this->unactivatedTrainee(), $this->plan);
        $this->app->make('auth')->forgetGuards();

        // A signature for payment A replayed against payment B.
        $swapped = str_replace("/payments/mock/{$a->id}/", "/payments/mock/{$b->id}/", $this->signedAction($a, 'success'));
        $this->post($swapped)->assertForbidden();
        $this->assertSame(PaymentStatus::PENDING, $b->fresh()->status);

        // An expired signed link is refused although the checkout itself is still open.
        $expired = URL::temporarySignedRoute('payments.mock.complete', now()->subMinute(), ['payment' => $a->id, 'outcome' => 'success']);
        $this->post($expired)->assertForbidden();
        $this->get(URL::temporarySignedRoute('payments.mock.show', now()->subMinute(), ['payment' => $a->id]))->assertForbidden();
        $this->assertSame(PaymentStatus::PENDING, $a->fresh()->status);
    }

    public function test_signed_page_completions_are_audited_without_claiming_the_payer_as_actor(): void
    {
        $payment = $this->checkoutFor($this->unactivatedTrainee(), $this->plan);
        $this->app->make('auth')->forgetGuards();

        $this->post($this->signedAction($payment, 'decline'))->assertRedirect();
        $this->post($this->signedAction($payment, 'success'))->assertOk();

        $paid = AuditLog::query()->where('action', 'payment.gateway_paid')->latest('id')->firstOrFail();
        $declined = AuditLog::query()->where('action', 'payment.gateway_failed')->latest('id')->firstOrFail();
        $this->assertNull($paid->actor_user_id);
        $this->assertNull($declined->actor_user_id);
        $this->assertSame('signed_page', $paid->metadata['via'] ?? null);
    }

    public function test_the_signed_page_is_404_for_expired_non_mock_payments_and_when_the_gateway_is_not_mock(): void
    {
        $payment = $this->checkoutFor($this->unactivatedTrainee(), $this->plan);
        $this->app->make('auth')->forgetGuards();

        Payment::query()->whereKey($payment->id)->update(['checkout_expires_at' => now()->subMinute()]);
        $this->get($this->signedShow($payment))->assertNotFound();
        Payment::query()->whereKey($payment->id)->update(['checkout_expires_at' => now()->addMinutes(5), 'gateway' => 'fake']);
        $this->get($this->signedShow($payment))->assertNotFound();
    }

    public function test_the_signed_page_is_404_when_the_bound_gateway_is_not_mock(): void
    {
        $payment = $this->checkoutFor($this->unactivatedTrainee(), $this->plan);
        $this->app->make('auth')->forgetGuards();

        $this->useUnavailableGateway();
        $this->get($this->signedShow($payment))->assertNotFound();
        $this->post($this->signedAction($payment, 'success'))->assertNotFound();
        $this->assertSame(PaymentStatus::PENDING, $payment->fresh()->status);
    }

    public function test_the_page_is_localized_and_rtl_in_arabic(): void
    {
        $payment = $this->checkoutFor($this->unactivatedTrainee(), $this->plan);
        $this->app->make('auth')->forgetGuards();

        $this->withUnencryptedCookie('omr_locale', 'ar')->get($this->signedShow($payment))->assertOk()
            ->assertSee('dir="rtl"', false)
            ->assertSee('وضع تجريبي')
            ->assertSee('محاكاة نجاح الدفع')
            ->assertSee('محاكاة رفض الدفع')
            ->assertDontSee('Simulate success');
    }

    // ------------------------------------------------------------------ coach dashboard and badges

    public function test_the_coach_dashboard_checkout_goes_through_the_signed_page_and_shows_the_test_badge(): void
    {
        $coach = $this->createCoach();
        $coachPlan = $this->makePlan('coach', ['created_by' => $this->admin->id, 'price_minor' => 100000]);

        $this->actingAs($coach)->get(route('coach.subscription'))->assertOk()->assertSee('TEST MODE');

        $this->actingAs($coach)->post(route('coach.subscription.checkout'), ['plan_id' => $coachPlan->id, 'method' => 'card', 'idempotency_key' => (string) Str::uuid()])
            ->assertRedirect();
        $payment = Payment::query()->where('user_id', $coach->id)->firstOrFail();

        $this->actingAs($coach)->get(route('coach.subscription.checkout.continue', $payment->id))->assertRedirect($payment->checkout_url);
        $this->post($this->signedAction($payment, 'success'))->assertOk();

        $this->assertSame(1, Subscription::query()->where('user_id', $coach->id)->count());
        $this->actingAs($coach)->get(route('coach.subscription'))->assertOk()->assertSee('Test payment');

        $this->actingAs($this->admin)->get('/admin/payments')->assertOk()->assertSee('Test payment');
        $this->actingAs($this->admin)->get("/admin/payments/{$payment->id}")->assertOk()->assertSee('Test payment');
    }

    // ------------------------------------------------------------------ vouchers on top of the gateways

    public function test_a_100_percent_voucher_activates_without_touching_any_gateway_and_needs_no_method(): void
    {
        $this->useFakeGateway();
        $this->voucher(10000, 'FREEALL100');
        $trainee = $this->unactivatedTrainee();
        Sanctum::actingAs($trainee);

        $this->postJson('/api/v1/checkout', ['plan_id' => $this->plan->id, 'voucher_code' => 'FREEALL100', 'idempotency_key' => (string) Str::uuid()])
            ->assertCreated()->assertJsonPath('data.status', 'activated');

        $this->assertSame(0, FakePaymentGateway::$created);
        $payment = Payment::query()->sole();
        $this->assertSame(PaymentStatus::FULLY_DISCOUNTED, $payment->status);
        $this->assertSame(0, $payment->final_minor);
        $this->assertNull($payment->gateway);

        // Also with the mock gateway bound: no checkout, no mock payment page.
        $this->useMockGateway();
        $other = $this->unactivatedTrainee();
        $this->voucher(10000, 'FREEALL101');
        Sanctum::actingAs($other);
        $this->postJson('/api/v1/checkout', ['plan_id' => $this->plan->id, 'voucher_code' => 'FREEALL101', 'idempotency_key' => (string) Str::uuid()])
            ->assertCreated()->assertJsonPath('data.status', 'activated')->assertJsonMissingPath('data.checkout_url');
        $this->assertSame(0, Payment::query()->where('gateway', 'mock')->count());
    }

    public function test_a_partial_voucher_charges_the_discounted_amount_through_the_mock_gateway_and_is_never_zero(): void
    {
        $this->voucher(1500, 'FIFTEEN15X');
        $tiny = $this->makePlan('trainee', ['price_minor' => 1, 'created_by' => $this->admin->id]);
        $almost = $this->makePlan('trainee', ['price_minor' => 10000, 'created_by' => $this->admin->id]);
        $this->voucher(9999, 'NINETY9999');

        $a = $this->unactivatedTrainee();
        $paymentA = $this->checkoutFor($a, $this->plan, ['voucher_code' => 'FIFTEEN15X']);
        $this->assertSame(42500, $paymentA->final_minor);
        $this->assertSame(7500, $paymentA->discount_minor);

        // 15 % of 1 minor unit rounds to 0 discount: the amount stays 1, never negative or free by rounding.
        $b = $this->unactivatedTrainee();
        $this->voucher(1500, 'FIFTEEN15Y');
        $paymentB = $this->checkoutFor($b, $tiny, ['voucher_code' => 'FIFTEEN15Y']);
        $this->assertSame(1, $paymentB->final_minor);

        // 99.99 % never produces a zero amount: it stays a payable checkout.
        $c = $this->unactivatedTrainee();
        $paymentC = $this->checkoutFor($c, $almost, ['voucher_code' => 'NINETY9999']);
        $this->assertGreaterThan(0, $paymentC->final_minor);
        $this->assertSame(PaymentStatus::PENDING, $paymentC->status);

        $this->complete($paymentC, 'success')->assertOk()->assertJsonPath('data.status', 'paid');
        $this->assertSame($paymentC->final_minor, $paymentC->fresh()->final_minor);
    }

    public function test_only_super_admins_create_or_update_vouchers_on_the_web_dashboard_too(): void
    {
        $voucher = $this->voucher(2000, 'WEBMANAGED');

        foreach ([$this->createCoach(), $this->createTrainee()] as $user) {
            $this->actingAs($user)->get('/admin/vouchers')->assertForbidden();
            $this->actingAs($user)->post('/admin/vouchers', ['percent_bp' => 2000])->assertForbidden();
            $this->actingAs($user)->put("/admin/vouchers/{$voucher->id}", ['max_redemptions' => 9])->assertForbidden();
            $this->actingAs($user)->post("/admin/vouchers/{$voucher->id}/deactivate", ['reason' => 'nope'])->assertForbidden();
        }

        $this->assertSame(1, DiscountVoucher::query()->count());
        $this->assertTrue($voucher->fresh()->is_active);
    }
}
