<?php

namespace Tests\Feature;

use App\Models\Receipt;
use Tests\Concerns\CreatesActivationData;
use Tests\Concerns\CreatesPayments;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;
use Tests\Concerns\FakesPaymentGateway;

/**
 * E2E 2026-12-03: the Arabic receipt page showed the plan unit as the English word "months", and a paid gateway
 * receipt said "Not required" for the payment method because the view read the legacy manual `method` column
 * instead of the gateway `payment_method` snapshot.
 */
class AdminReceiptShowLocalizationTest extends FeatureTestCase
{
    use CreatesActivationData;
    use CreatesPayments;
    use CreatesTrainingData;
    use CreatesUsers;
    use FakesPaymentGateway;

    protected bool $autoSubscribe = false;

    public function test_a_paid_gateway_receipt_shows_its_method_and_a_localized_unit(): void
    {
        $admin = $this->createSuperAdmin();
        $this->useMockGateway();
        $plan = $this->makePlan('trainee', ['price_minor' => 50000, 'created_by' => $admin->id]);
        $payment = $this->paidMockCheckout($this->unactivatedTrainee(), $plan);
        $receipt = Receipt::query()->where('payment_id', $payment->id)->firstOrFail();
        $this->assertNotNull($receipt->payment_method);
        $this->assertNull($receipt->method);

        $ar = $this->actingAs($admin)->withUnencryptedCookie('omr_locale', 'ar')->get("/admin/receipts/{$receipt->id}")->assertOk()->getContent();

        $unit = (string) $receipt->duration_unit;
        $this->assertNotSame($unit, __($unit, [], 'ar'), 'the fixture unit needs an Arabic translation');
        $this->assertStringContainsString('('.$receipt->duration_value.' '.__($unit, [], 'ar').')', $ar);
        // Only the plan row: line descriptions are an immutable snapshot written at issue time.
        $this->assertStringContainsString('<th>'.__('Plan', [], 'ar').'</th><td>'.e($receipt->plan_name).' ('.$receipt->duration_value.' '.__($unit, [], 'ar').')</td>', $ar);
        $this->assertStringNotContainsString('<td>غير مطلوب</td>', $ar);
        $this->assertStringContainsString('<td>'.__(ucfirst($receipt->payment_method), [], 'ar').'</td>', $ar);
    }
}
