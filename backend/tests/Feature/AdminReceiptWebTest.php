<?php

namespace Tests\Feature;

use Tests\Concerns\CreatesPayments;
use Tests\Concerns\CreatesUsers;

/** The printable admin receipt: original charge, a separate NEGATIVE discount line and the final total. */
class AdminReceiptWebTest extends FeatureTestCase
{
    use CreatesPayments;
    use CreatesUsers;

    protected bool $autoSubscribe = false;

    public function test_discounted_receipt_shows_price_negative_discount_and_final_total(): void
    {
        $admin = $this->createSuperAdmin();
        $trainee = $this->createTrainee(['email_verified_at' => now()]);
        $plan = $this->makePlan('trainee', ['price_minor' => 65000]);
        $discount = $this->createDiscount($admin, $trainee, ['amount_minor' => 15000]);

        $response = $this->submitAndApprove($admin, $trainee, $plan, ['discount_id' => $discount->id])->assertOk();
        $receiptId = $response->json('data.receipt.id');

        $this->actingAs($admin)->get(route('admin.receipts.show', $receiptId))
            ->assertOk()
            ->assertSeeInOrder(['650.00', '-150.00', 'Total', '500.00'])
            ->assertSee('Total');

        $lines = $response->json('data.receipt.lines');
        $this->assertSame(['price', 'discount'], array_column($lines, 'kind'));
        $this->assertSame(65000, $lines[0]['amount_minor']);
        $this->assertSame(-15000, $lines[1]['amount_minor']);
        $this->assertSame(50000, $response->json('data.receipt.total_minor'));
    }

    public function test_receipt_page_is_super_admin_only(): void
    {
        $admin = $this->createSuperAdmin();
        $trainee = $this->createTrainee(['email_verified_at' => now()]);
        $plan = $this->makePlan('trainee');
        $receiptId = $this->submitAndApprove($admin, $trainee, $plan)->json('data.receipt.id');

        $this->actingAs($trainee)->get(route('admin.receipts.show', $receiptId))->assertForbidden();
    }
}
