<?php

namespace Tests\Feature;

use App\Enums\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesActivationData;
use Tests\Concerns\CreatesPayments;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;
use Tests\Concerns\FakesPaymentGateway;

/**
 * Regression (final release QA 2026-11-20): /admin/payments returned HTTP 500 ("Undefined array key
 * fully_discounted") as soon as an online or zero-value payment existed, because the status badge map in
 * resources/views/admin/payments/index.blade.php only knew the legacy statuses.
 */
class AdminPaymentListStatusesTest extends FeatureTestCase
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
        $this->useFakeGateway();
    }

    private function fullyDiscounted(): Payment
    {
        $trainee = $this->unactivatedTrainee();
        Sanctum::actingAs($this->admin);
        $code = $this->postJson('/api/v1/admin/discount-vouchers', ['percent_bp' => 10000, 'trainee_id' => $trainee->id])
            ->assertCreated()->json('data.code');

        Sanctum::actingAs($trainee);
        $id = $this->postJson('/api/v1/checkout', [
            'plan_id' => $this->plan->id, 'voucher_code' => $code, 'idempotency_key' => (string) Str::uuid(),
        ])->assertCreated()->assertJsonPath('data.status', 'activated')->json('data.payment_id');

        return Payment::query()->findOrFail($id);
    }

    public function test_admin_payment_list_and_detail_render_every_online_payment_status(): void
    {
        $zero = $this->fullyDiscounted();
        $paid = $this->markPaidForHistory($this->checkoutFor($this->unactivatedTrainee(), $this->plan));
        $pending = $this->checkoutFor($this->unactivatedTrainee(), $this->plan);
        $expired = $this->checkoutFor($this->unactivatedTrainee(), $this->plan);
        $expired->forceFill(['status' => PaymentStatus::EXPIRED, 'checkout_url' => null])->save();

        $this->assertSame(PaymentStatus::FULLY_DISCOUNTED, $zero->status);
        $this->assertSame(PaymentStatus::PAID, $paid->status);
        $this->assertSame(PaymentStatus::PENDING, $pending->status);

        $this->actingAs($this->admin);
        $this->get('/admin/payments')->assertOk()
            ->assertSee('Fully discounted')->assertSee('Paid')->assertSee('Pending')->assertSee('Expired');

        foreach ([$zero, $paid, $pending, $expired] as $payment) {
            $this->get("/admin/payments/{$payment->id}")->assertOk();
        }

        foreach (['fully_discounted', 'paid', 'pending', 'expired'] as $status) {
            $this->get('/admin/payments?status='.$status)->assertOk();
        }
    }

    /** E2E 2026-12-03: the payment detail showed the plan duration as "(1 months)" in English on the Arabic page. */
    public function test_payment_detail_shows_the_plan_duration_unit_in_arabic(): void
    {
        $payment = $this->fullyDiscounted();

        $html = $this->actingAs($this->admin)->withUnencryptedCookie('omr_locale', 'ar')->get("/admin/payments/{$payment->id}")->assertOk()->getContent();

        $this->assertStringContainsString('('.$payment->duration_value.' '.__('months', [], 'ar').')', $html);
        $this->assertStringNotContainsString(' months)', $html);
    }

    /** E2E 2026-12-03: the coach subscription page passed the raw unit ("months") into an Arabic sentence. */
    public function test_coach_subscription_plans_show_the_duration_unit_in_arabic(): void
    {
        $this->makePlan('coach', ['price_minor' => 20000, 'created_by' => $this->admin->id]);

        $html = $this->actingAs($this->createCoach())->withUnencryptedCookie('omr_locale', 'ar')->get('/coach/subscription')->assertOk()->getContent();

        $this->assertStringContainsString(__('months', [], 'ar'), $html);
        $this->assertDoesNotMatchRegularExpression('/\d+ months/', $html);
    }

    /** E2E 2026-12-03: the coach subscription page mixed English into Arabic ("التمرين included", "التمرين and التغذية"). */
    public function test_coach_subscription_features_and_plan_includes_are_fully_arabic(): void
    {
        $this->makePlan('coach', ['price_minor' => 20000, 'created_by' => $this->admin->id, 'includes_workout' => true, 'includes_nutrition' => true]);

        $coach = $this->createCoach();
        $this->giveSubscription($coach, 'active', null, 30);

        $html = $this->actingAs($coach)->withUnencryptedCookie('omr_locale', 'ar')->get('/coach/subscription')->assertOk()->getContent();

        $this->assertStringContainsString('يشمل التمرين والتغذية', $html);
        $this->assertStringContainsString('الميزات: التمرين مشمول', $html);
        $this->assertDoesNotMatchRegularExpression('/(التمرين|التغذية) (included|not included|and)/u', $html);
    }
}
