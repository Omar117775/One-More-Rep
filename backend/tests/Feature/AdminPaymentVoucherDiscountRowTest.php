<?php

namespace Tests\Feature;

use App\Models\DiscountVoucher;
use Tests\Concerns\CreatesActivationData;
use Tests\Concerns\CreatesPayments;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;
use Tests\Concerns\FakesPaymentGateway;

/** E2E 2026-12-03: a 50% voucher payment showed "Discount: none" directly above the voucher's − 150.00 line. */
class AdminPaymentVoucherDiscountRowTest extends FeatureTestCase
{
    use CreatesActivationData;
    use CreatesPayments;
    use CreatesTrainingData;
    use CreatesUsers;
    use FakesPaymentGateway;

    protected bool $autoSubscribe = false;

    public function test_a_voucher_payment_shows_the_voucher_discount_and_no_contradicting_row(): void
    {
        $admin = $this->createSuperAdmin();
        $this->useMockGateway();
        $plan = $this->makePlan('trainee', ['price_minor' => 30000, 'created_by' => $admin->id]);

        $voucher = new DiscountVoucher;
        $voucher->code = 'HALFOFF2026';
        $voucher->percent_bp = 5000;
        $voucher->max_redemptions = 1;
        $voucher->redeemed_count = 0;
        $voucher->is_active = true;
        $voucher->created_by = $admin->id;
        $voucher->save();

        $payment = $this->paidMockCheckout($this->unactivatedTrainee(), $plan, ['voucher_code' => 'HALFOFF2026']);
        $this->assertSame('HALFOFF2026', $payment->voucher_code);

        $html = $this->actingAs($admin)->withUnencryptedCookie('omr_locale', 'ar')->get("/admin/payments/{$payment->id}")->assertOk()->getContent();

        $this->assertStringContainsString('<th>'.__('Voucher', [], 'ar').'</th>', $html);
        $this->assertStringContainsString('HALFOFF2026', $html);
        $this->assertStringNotContainsString('<th>'.__('Discount', [], 'ar').'</th>', $html);
    }

    public function test_a_payment_without_a_voucher_keeps_the_discount_row(): void
    {
        $admin = $this->createSuperAdmin();
        $this->useMockGateway();
        $plan = $this->makePlan('trainee', ['price_minor' => 30000, 'created_by' => $admin->id]);
        $payment = $this->paidMockCheckout($this->unactivatedTrainee(), $plan);

        $this->actingAs($admin)->get("/admin/payments/{$payment->id}")->assertOk()
            ->assertSee('<th>Discount</th><td>None</td>', false)->assertDontSee('<th>Voucher</th>', false);
    }
}
