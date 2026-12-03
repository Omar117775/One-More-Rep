<?php

namespace Tests\Feature;

use App\Models\ActivationCode;
use App\Models\ActivationRequest;
use App\Models\DiscountVoucher;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Payments\Contracts\PaymentGateway;
use App\Services\Payments\UnavailablePaymentGateway;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesActivationData;
use Tests\Concerns\CreatesPayments;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;
use Tests\Concerns\FakesPaymentGateway;

/** The manual flows are retired (410) while existing submitted payments and unexpired codes are still honoured. */
class LegacyRetirementTest extends FeatureTestCase
{
    use CreatesActivationData;
    use CreatesPayments;
    use CreatesTrainingData;
    use CreatesUsers;
    use FakesPaymentGateway;

    protected bool $autoSubscribe = false;

    private User $admin;

    private SubscriptionPlan $traineePlan;

    private SubscriptionPlan $coachPlan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->createSuperAdmin();
        $this->traineePlan = $this->makePlan('trainee', ['created_by' => $this->admin->id]);
        $this->coachPlan = $this->makePlan('coach', ['created_by' => $this->admin->id, 'price_minor' => 100000]);
        $this->useFakeGateway();
    }

    private function retire(): void
    {
        config(['payments.legacy_manual_payments' => false, 'payments.legacy_code_issuance' => false]);
    }

    public function test_the_flags_default_to_retired(): void
    {
        $this->assertFalse((bool) (require base_path('config/payments.php'))['legacy_manual_payments']);
        $this->assertFalse((bool) (require base_path('config/payments.php'))['legacy_code_issuance']);
    }

    public function test_new_manual_payments_answer_410_for_trainees_and_coaches(): void
    {
        $this->retire();

        foreach ([[$this->createTrainee(), $this->traineePlan], [$this->createCoach(), $this->coachPlan]] as [$user, $plan]) {
            $this->submitPayment($user, $plan)->assertStatus(410)->assertJsonPath('code', 'manual_payments_retired');
        }

        $this->assertSame(0, Payment::query()->count());
    }

    public function test_the_coach_web_manual_form_is_retired_with_a_flash(): void
    {
        $this->retire();
        $coach = $this->createCoach();

        $this->actingAs($coach)->from(route('coach.subscription'))->post(route('coach.subscription.payments.store'), $this->paymentPayload($this->coachPlan))
            ->assertRedirect(route('coach.subscription'))
            ->assertSessionHas('error');

        $this->assertSame(0, Payment::query()->count());
    }

    public function test_new_code_issuance_answers_410(): void
    {
        $this->retire();
        $trainee = $this->unactivatedTrainee();

        $this->issueAdminCode($this->admin, $trainee, [['type' => 'platform', 'plan_id' => $this->traineePlan->id]])
            ->assertStatus(410)->assertJsonPath('code', 'issuance_retired');

        Sanctum::actingAs($this->admin);
        $this->postJson('/api/v1/admin/activation-batches', ['plan_id' => $this->traineePlan->id, 'quantity' => 2])
            ->assertStatus(410)->assertJsonPath('code', 'issuance_retired');

        Sanctum::actingAs($trainee);
        $this->postJson('/api/v1/activation/requests', [])->assertStatus(410)->assertJsonPath('code', 'issuance_retired');

        $this->assertSame(0, ActivationCode::query()->count());
        $this->assertSame(0, ActivationRequest::query()->count());

        // The admin web forms are retired with a flash, too.
        $this->actingAs($this->admin)->from(route('admin.activation-batches'))->post(route('admin.activation-batches.store'), ['plan_id' => $this->traineePlan->id, 'quantity' => 2])
            ->assertRedirect(route('admin.activation-batches'))->assertSessionHas('error');
        $this->actingAs($this->admin)->from(route('admin.activation-codes'))->post(route('admin.activation-codes.store'), ['user_id' => $trainee->id])
            ->assertRedirect(route('admin.activation-codes'))->assertSessionHas('error');
        $this->assertSame(0, ActivationCode::query()->count());
    }

    public function test_an_already_submitted_payment_can_still_be_approved_and_its_code_redeemed_after_retirement(): void
    {
        // Manual submission always needed an activated trainee; the approval issues a code, redeeming it delivers the plan.
        $trainee = $this->createTrainee();
        $response = $this->submitPayment($trainee, $this->traineePlan)->assertCreated();
        $paymentId = $response->json('data.id');

        $this->retire();

        Sanctum::actingAs($this->admin);
        $approved = $this->postJson("/api/v1/admin/payments/{$paymentId}/approve", ['amount' => '650.00'])->assertOk();
        $code = $approved->json('data.activation_code.code');
        $this->assertNotEmpty($code);
        $this->assertSame(1, Receipt::query()->count());

        Sanctum::actingAs($trainee);
        $this->postJson('/api/v1/activation-codes/redeem', ['code' => $code])->assertSuccessful();

        $this->assertSame('activation_code', Subscription::query()->where('user_id', $trainee->id)->value('source')->value);
    }

    public function test_an_already_submitted_payment_can_still_be_rejected_after_retirement(): void
    {
        $trainee = $this->createTrainee();
        $paymentId = $this->submitPayment($trainee, $this->traineePlan)->assertCreated()->json('data.id');

        $this->retire();

        Sanctum::actingAs($this->admin);
        $this->postJson("/api/v1/admin/payments/{$paymentId}/reject", ['reason' => 'Not received'])->assertOk()->assertJsonPath('data.status', 'rejected');
    }

    public function test_history_endpoints_stay_readable_after_retirement(): void
    {
        $trainee = $this->createTrainee();
        $this->submitPayment($trainee, $this->traineePlan)->assertCreated();
        $this->retire();

        Sanctum::actingAs($trainee);
        $this->getJson('/api/v1/payments')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/receipts')->assertOk();
        $this->getJson('/api/v1/discounts')->assertOk();
    }

    public function test_the_manual_method_list_no_longer_accepts_gateway_methods(): void
    {
        $trainee = $this->createTrainee();

        $this->submitPayment($trainee, $this->traineePlan, ['method' => 'card'])->assertStatus(422);
        $this->submitPayment($trainee, $this->traineePlan, ['method' => 'fully_discounted'])->assertStatus(422);
    }

    // ------------------------------------------------------------ coach web

    public function test_the_coach_page_shows_pay_online_and_hands_over_to_the_hosted_checkout(): void
    {
        $coach = $this->createCoach();

        $this->actingAs($coach)->get(route('coach.subscription'))->assertOk()->assertSee('Pay online')->assertDontSee('Submit a payment');

        $response = $this->actingAs($coach)->post(route('coach.subscription.checkout'), [
            'plan_id' => $this->coachPlan->id,
            'method' => 'card',
            'idempotency_key' => '6f1c9a0e-8d3b-4a57-9c1e-2b7d4f5a6c80',
        ]);

        $payment = Payment::query()->where('user_id', $coach->id)->firstOrFail();
        $response->assertRedirect(route('coach.subscription.checkout.continue', $payment->id));
        $this->assertSame(100000, $payment->final_minor);

        $this->actingAs($coach)->get(route('coach.subscription.checkout.continue', $payment->id))->assertRedirect($payment->checkout_url);
        $this->assertStringStartsWith('https://checkout.example.test/pay/', $payment->checkout_url);

        // Another user cannot continue it; the hand-over is closed once the checkout expired.
        $this->actingAs($this->createCoach())->get(route('coach.subscription.checkout.continue', $payment->id))->assertNotFound();
        Payment::query()->whereKey($payment->id)->update(['checkout_expires_at' => now()->subMinute()]);
        $this->actingAs($coach)->get(route('coach.subscription.checkout.continue', $payment->id))->assertRedirect(route('coach.subscription'))->assertSessionHas('error');
    }

    public function test_the_coach_web_checkout_shows_payments_unavailable_when_not_configured(): void
    {
        $this->app->bind(PaymentGateway::class, UnavailablePaymentGateway::class);
        $coach = $this->createCoach();

        $this->actingAs($coach)->get(route('coach.subscription'))->assertOk()->assertSee('Online payments are not available right now');
        $this->actingAs($coach)->post(route('coach.subscription.checkout'), [
            'plan_id' => $this->coachPlan->id,
            'method' => 'card',
            'idempotency_key' => '6f1c9a0e-8d3b-4a57-9c1e-2b7d4f5a6c80',
        ])->assertRedirect(route('coach.subscription'))->assertSessionHas('error');

        $this->assertSame(0, Payment::query()->count());
    }

    public function test_only_coaches_use_the_coach_checkout_page_and_trainees_get_403(): void
    {
        $this->actingAs($this->createTrainee())->post(route('coach.subscription.checkout'), ['plan_id' => $this->coachPlan->id, 'method' => 'card', 'idempotency_key' => '6f1c9a0e-8d3b-4a57-9c1e-2b7d4f5a6c80'])->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->post(route('coach.subscription.checkout'), [])->assertRedirect(route('login'));
    }

    // ----------------------------------------------------- admin voucher web

    public function test_admin_manages_vouchers_in_the_dashboard(): void
    {
        $trainee = $this->createTrainee();

        $this->actingAs($this->admin)->get(route('admin.vouchers'))->assertOk()->assertSee('No vouchers yet.');
        $this->actingAs($this->admin)->get(route('admin.vouchers.create'))->assertOk()->assertSee('New discount voucher');

        $this->actingAs($this->admin)->post(route('admin.vouchers.store'), ['code' => 'webcode1', 'percent' => '25', 'trainee_id' => $trainee->id, 'max_redemptions' => 2])
            ->assertSessionHasNoErrors();

        $voucher = DiscountVoucher::query()->where('code', 'WEBCODE1')->firstOrFail();
        $this->assertSame(2500, $voucher->percent_bp);
        $this->assertSame($trainee->id, $voucher->trainee_id);

        $this->actingAs($this->admin)->get(route('admin.vouchers'))->assertOk()->assertSee('WEBCODE1')->assertSee('25%');
        $this->actingAs($this->admin)->get(route('admin.vouchers.show', $voucher->id))->assertOk()->assertSee('No redemptions yet.')->assertSee('voucher.created');

        $this->actingAs($this->admin)->put(route('admin.vouchers.update', $voucher->id), ['percent' => '50', 'max_redemptions' => 3])->assertSessionHasNoErrors();
        $this->assertSame(5000, $voucher->fresh()->percent_bp);

        $this->actingAs($this->admin)->post(route('admin.vouchers.deactivate', $voucher->id), ['reason' => 'Campaign ended'])->assertSessionHasNoErrors();
        $this->assertFalse($voucher->fresh()->is_active);
        $this->actingAs($this->admin)->post(route('admin.vouchers.activate', $voucher->id))->assertSessionHasNoErrors();
        $this->assertTrue($voucher->fresh()->is_active);

        // The error belongs to the field the admin typed in ("percent"), with a human message, never "percent bp ... 1500".
        foreach (['', '0', '14', '14.99', '101', '100.01', 'abc'] as $bad) {
            $this->actingAs($this->admin)->post(route('admin.vouchers.store'), ['percent' => $bad])
                ->assertSessionHasErrors(['percent' => 'Enter a discount percentage from 15 to 100 (up to two decimals).'])
                ->assertSessionDoesntHaveErrors('percent_bp');
        }
        $this->actingAs($this->admin)->put(route('admin.vouchers.update', $voucher->id), ['percent' => '5'])->assertSessionHasErrors('percent');
        $this->assertSame(5000, $voucher->fresh()->percent_bp);
        $this->assertSame(1, DiscountVoucher::query()->count());
    }

    public function test_coaches_and_trainees_cannot_open_the_voucher_pages(): void
    {
        $voucher = new DiscountVoucher;
        $voucher->code = 'HIDDEN';
        $voucher->percent_bp = 2000;
        $voucher->created_by = $this->admin->id;
        $voucher->save();

        foreach ([$this->createCoach(), $this->createTrainee()] as $user) {
            $this->actingAs($user)->get(route('admin.vouchers'))->assertForbidden();
            $this->actingAs($user)->get(route('admin.vouchers.create'))->assertForbidden();
            $this->actingAs($user)->get(route('admin.vouchers.show', $voucher->id))->assertForbidden();
            $this->actingAs($user)->post(route('admin.vouchers.store'), ['percent' => '20'])->assertForbidden();
            $this->actingAs($user)->post(route('admin.vouchers.deactivate', $voucher->id), ['reason' => 'x'])->assertForbidden();
        }
    }
}
