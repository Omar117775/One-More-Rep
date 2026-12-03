<?php

namespace Tests\Feature;

use App\Models\DiscountVoucher;
use Tests\Concerns\CreatesUsers;

/** E2E 2026-12-03: deactivating a voucher with a blank reason was explained only in the top banner. */
class AdminVoucherDeactivateReasonErrorTest extends FeatureTestCase
{
    use CreatesUsers;

    public function test_a_blank_reason_is_explained_under_the_field_and_the_voucher_stays_active(): void
    {
        $admin = $this->createSuperAdmin();
        $voucher = new DiscountVoucher;
        $voucher->code = 'KEEPACTIVE30';
        $voucher->percent_bp = 3000;
        $voucher->max_redemptions = 1;
        $voucher->redeemed_count = 0;
        $voucher->is_active = true;
        $voucher->created_by = $admin->id;
        $voucher->save();

        $html = $this->actingAs($admin)->from("/admin/vouchers/{$voucher->id}")->followingRedirects()
            ->post("/admin/vouchers/{$voucher->id}/deactivate", ['reason' => '   '])
            ->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<p id="voucher-deactivate-reason-error" class="form-error"[^>]*>\s*The reason field is required\./', $html);
        $this->assertMatchesRegularExpression('/<input[^>]*name="reason"[^>]*aria-invalid="true"|<input[^>]*aria-invalid="true"[^>]*name="reason"/s', $html);
        $this->assertTrue($voucher->refresh()->is_active);
    }
}
