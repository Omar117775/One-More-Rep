<?php

namespace Tests\Feature;

use App\Enums\Enums\DiscountType;
use App\Models\ActivationCode;
use App\Models\AuditLog;
use App\Models\Discount;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\Subscription;
use Carbon\CarbonImmutable;
use Laravel\Sanctum\Sanctum;
use LogicException;
use Tests\Concerns\CreatesPayments;
use Tests\Concerns\CreatesUsers;

/**
 * PRODUCT_DECISIONS_R1 #11, #12, #13, #14, I-1, I-4, I-6: approval, receipts, numbering and voids.
 */
class PaymentApprovalTest extends FeatureTestCase
{
    use CreatesPayments;
    use CreatesUsers;

    protected bool $autoSubscribe = false;

    public function test_trainee_approval_issues_receipt_and_a_one_time_activation_code(): void
    {
        $admin = $this->createSuperAdmin();
        $trainee = $this->createTrainee();
        $plan = $this->makePlan('trainee', ['price_minor' => 65000]);

        $response = $this->submitAndApprove($admin, $trainee, $plan)->assertOk();

        $year = now(config('app.business_timezone'))->year;
        $response->assertJsonPath('data.payment.status', 'approved')
            ->assertJsonPath('data.receipt.number', sprintf('OMR-%d-000001', $year))
            ->assertJsonPath('data.receipt.total_minor', 65000)
            ->assertJsonCount(1, 'data.receipt.lines')
            ->assertJsonPath('data.receipt.lines.0.kind', 'price')
            ->assertJsonPath('data.subscription', null)
            ->assertHeader('Cache-Control', 'no-store, private');

        $plain = $response->json('data.activation_code.code');
        $this->assertMatchesRegularExpression('/^OMR-/', $plain);
        $this->assertSame(substr($plain, 4, 4), $response->json('data.activation_code.prefix'));

        // Trainee gets no subscription until the code is redeemed; the code is stored only as a hash.
        $this->assertSame(0, Subscription::query()->where('user_id', $trainee->id)->count());
        $code = ActivationCode::query()->firstOrFail();
        $this->assertNotSame($plain, $code->code_hash);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $code->code_hash);
        $this->assertEqualsWithDelta(now()->addDays(30)->timestamp, $code->expires_at->timestamp, 5);

        $dump = json_encode([AuditLog::query()->get()->toArray(), ActivationCode::query()->get()->makeVisible('code_hash')->toArray()]);
        $this->assertStringNotContainsString($plain, $dump);
        $this->assertStringNotContainsString(str_replace('-', '', $plain), $dump);

        foreach (['payment.approved', 'receipt.issued', 'activation_code.issued'] as $action) {
            $this->assertTrue(AuditLog::query()->where('action', $action)->exists(), $action);
        }
    }

    public function test_approval_with_discount_has_separate_negative_line_and_consumes_the_discount(): void
    {
        $admin = $this->createSuperAdmin();
        $trainee = $this->createTrainee();
        $plan = $this->makePlan('trainee', ['price_minor' => 65000]);
        $discount = $this->createDiscount($admin, $trainee, ['amount_minor' => 15000]);

        $response = $this->submitAndApprove($admin, $trainee, $plan, ['discount_id' => $discount->id])->assertOk();

        $response->assertJsonPath('data.receipt.lines.0.amount_minor', 65000)
            ->assertJsonPath('data.receipt.lines.1.kind', 'discount')
            ->assertJsonPath('data.receipt.lines.1.amount_minor', -15000)
            ->assertJsonPath('data.receipt.total_minor', 50000);

        $this->assertNotNull(Discount::query()->findOrFail($discount->id)->consumed_at);

        // A consumed discount can no longer be used.
        $plan2 = $this->makePlan('trainee', ['name' => 'Second']);
        $this->submitPayment($trainee, $plan2, ['discount_id' => $discount->id])->assertStatus(422);
    }

    public function test_approval_requires_the_confirmed_amount_to_equal_the_amount_due(): void
    {
        $admin = $this->createSuperAdmin();
        $trainee = $this->createTrainee();
        $plan = $this->makePlan('trainee', ['price_minor' => 65000]);
        $id = $this->submitPayment($trainee, $plan)->assertCreated()->json('data.id');

        Sanctum::actingAs($admin);
        $this->postJson("/api/v1/admin/payments/{$id}/approve", [])->assertStatus(422)->assertJsonValidationErrors('amount');
        $this->postJson("/api/v1/admin/payments/{$id}/approve", ['amount' => '649.99'])->assertStatus(422)->assertJsonValidationErrors('amount');
        $this->postJson("/api/v1/admin/payments/{$id}/approve", ['amount' => '650.01'])->assertStatus(422);

        $this->assertSame('submitted', Payment::query()->findOrFail($id)->status->value);
        $this->assertSame(0, Receipt::query()->count());

        $this->postJson("/api/v1/admin/payments/{$id}/approve", ['amount' => '650'])->assertOk();
    }

    public function test_double_approval_returns_409_and_creates_a_single_receipt(): void
    {
        $admin = $this->createSuperAdmin();
        $trainee = $this->createTrainee();
        $plan = $this->makePlan('trainee');
        $id = $this->submitPayment($trainee, $plan)->assertCreated()->json('data.id');

        Sanctum::actingAs($admin);
        $this->postJson("/api/v1/admin/payments/{$id}/approve", ['amount' => '650'])->assertOk();
        $this->postJson("/api/v1/admin/payments/{$id}/approve", ['amount' => '650'])->assertStatus(409);
        $this->postJson("/api/v1/admin/payments/{$id}/reject", ['reason' => 'too late'])->assertStatus(409);

        $this->assertSame(1, Receipt::query()->count());
        $this->assertSame(1, ActivationCode::query()->count());
    }

    public function test_coach_approval_creates_the_subscription_directly_without_a_code(): void
    {
        $admin = $this->createSuperAdmin();
        $coach = $this->createCoach();
        $plan = $this->makePlan('coach', ['price_minor' => 120000]);

        $response = $this->submitAndApprove($admin, $coach, $plan)->assertOk();

        $response->assertJsonPath('data.activation_code', null)
            ->assertJsonPath('data.subscription.source', 'payment_approval')
            ->assertJsonPath('data.subscription.status', 'active');

        $subscription = Subscription::query()->where('user_id', $coach->id)->firstOrFail();
        $this->assertSame(Payment::query()->firstOrFail()->id, $subscription->payment_id);
        $this->assertSame($plan->name, $subscription->plan_name);
        $this->assertSame(0, ActivationCode::query()->count());
        $this->assertSame(1, Receipt::query()->count());
    }

    public function test_zero_final_payment_is_approved_without_an_amount(): void
    {
        $admin = $this->createSuperAdmin();
        $trainee = $this->createTrainee();
        $plan = $this->makePlan('trainee', ['price_minor' => 65000]);
        $discount = $this->createDiscount($admin, $trainee, ['type' => DiscountType::PERCENT, 'percent_bp' => 10000]);

        Sanctum::actingAs($trainee);
        $id = $this->postJson('/api/v1/payments', ['plan_id' => $plan->id, 'discount_id' => $discount->id])->assertCreated()->json('data.id');

        Sanctum::actingAs($admin);
        $this->postJson("/api/v1/admin/payments/{$id}/approve", [])
            ->assertOk()
            ->assertJsonPath('data.receipt.total_minor', 0)
            ->assertJsonPath('data.receipt.lines.1.amount_minor', -65000);
    }

    public function test_rejection_requires_a_reason_and_releases_the_discount(): void
    {
        $admin = $this->createSuperAdmin();
        $trainee = $this->createTrainee();
        $plan = $this->makePlan('trainee', ['price_minor' => 65000]);
        $discount = $this->createDiscount($admin, $trainee);
        $id = $this->submitPayment($trainee, $plan, ['discount_id' => $discount->id, 'amount' => '550'])->assertCreated()->json('data.id');

        Sanctum::actingAs($trainee);
        $this->getJson('/api/v1/discounts')->assertOk()->assertJsonCount(0, 'data');

        Sanctum::actingAs($admin);
        $this->postJson("/api/v1/admin/payments/{$id}/reject", [])->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->postJson("/api/v1/admin/payments/{$id}/reject", ['reason' => 'Reference not found'])
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('data.rejection_reason', 'Reference not found');

        Sanctum::actingAs($trainee);
        $this->getJson('/api/v1/discounts')->assertOk()->assertJsonCount(1, 'data');
        $this->submitPayment($trainee, $plan, ['discount_id' => $discount->id, 'amount' => '550'])->assertCreated();
    }

    public function test_only_super_admins_can_review_payments(): void
    {
        $admin = $this->createSuperAdmin();
        $trainee = $this->createTrainee();
        $coach = $this->createCoach();
        $plan = $this->makePlan('trainee');
        $id = $this->submitPayment($trainee, $plan)->assertCreated()->json('data.id');

        foreach ([$trainee, $coach] as $user) {
            Sanctum::actingAs($user);
            $this->getJson('/api/v1/admin/payments')->assertForbidden();
            $this->getJson("/api/v1/admin/payments/{$id}")->assertForbidden();
            $this->postJson("/api/v1/admin/payments/{$id}/approve", ['amount' => '650'])->assertForbidden();
            $this->postJson("/api/v1/admin/payments/{$id}/reject", ['reason' => 'nope'])->assertForbidden();
        }

        $this->assertSame('submitted', Payment::query()->findOrFail($id)->status->value);

        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/admin/payments?status=submitted&method=vodafone_cash')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/admin/payments?status=approved')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/admin/payments?status=bogus')->assertStatus(422);
    }

    public function test_receipt_numbers_are_sequential_within_a_year(): void
    {
        $admin = $this->createSuperAdmin();
        $plan = $this->makePlan('trainee');
        $year = now(config('app.business_timezone'))->year;

        foreach ([1, 2, 3] as $n) {
            $trainee = $this->createTrainee();
            $this->submitAndApprove($admin, $trainee, $plan)->assertOk()
                ->assertJsonPath('data.receipt.number', sprintf('OMR-%d-%06d', $year, $n));
        }
    }

    public function test_receipt_year_comes_from_the_business_timezone_not_utc(): void
    {
        $admin = $this->createSuperAdmin();
        $plan = $this->makePlan('trainee');

        // 21:30 UTC on Dec 31 is 23:30 in Cairo (UTC+2): still the old year.
        $this->travelTo(CarbonImmutable::parse('2027-12-31 21:30:00', 'UTC'));
        $this->submitAndApprove($admin, $this->createTrainee(), $plan)->assertOk()->assertJsonPath('data.receipt.number', 'OMR-2027-000001');

        // 22:30 UTC on Dec 31 is 00:30 on Jan 1 in Cairo: the new year restarts at 1.
        $this->travelTo(CarbonImmutable::parse('2027-12-31 22:30:00', 'UTC'));
        $this->submitAndApprove($admin, $this->createTrainee(), $plan)->assertOk()->assertJsonPath('data.receipt.number', 'OMR-2028-000001');

        $this->travelTo(CarbonImmutable::parse('2027-12-31 22:45:00', 'UTC'));
        $this->submitAndApprove($admin, $this->createTrainee(), $plan)->assertOk()->assertJsonPath('data.receipt.number', 'OMR-2028-000002');
    }

    public function test_void_keeps_the_receipt_and_numbers_are_never_reused(): void
    {
        $admin = $this->createSuperAdmin();
        $trainee = $this->createTrainee();
        $plan = $this->makePlan('trainee');
        $year = now(config('app.business_timezone'))->year;

        $first = $this->submitAndApprove($admin, $trainee, $plan)->assertOk();
        $receiptId = $first->json('data.receipt.id');
        $original = Receipt::query()->findOrFail($receiptId)->getAttributes();

        Sanctum::actingAs($admin);
        $this->postJson("/api/v1/admin/receipts/{$receiptId}/void", [])->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->postJson("/api/v1/admin/receipts/{$receiptId}/void", ['reason' => 'Issued by mistake'])
            ->assertOk()
            ->assertJsonPath('data.is_void', true)
            ->assertJsonPath('data.void_reason', 'Issued by mistake');
        $this->postJson("/api/v1/admin/receipts/{$receiptId}/void", ['reason' => 'again'])->assertStatus(409);

        // The original is unchanged, the code is still live (I-4) and the number is not reused.
        $this->assertSame($original, Receipt::query()->findOrFail($receiptId)->getAttributes());
        $this->assertSame('active', ActivationCode::query()->firstOrFail()->status());
        $this->submitAndApprove($admin, $this->createTrainee(), $plan)->assertOk()
            ->assertJsonPath('data.receipt.number', sprintf('OMR-%d-000002', $year));

        $this->assertTrue(AuditLog::query()->where('action', 'receipt.voided')->exists());
    }

    public function test_receipts_cannot_be_modified_or_deleted_through_the_model(): void
    {
        $admin = $this->createSuperAdmin();
        $this->submitAndApprove($admin, $this->createTrainee(), $this->makePlan('trainee'))->assertOk();
        $receipt = Receipt::query()->firstOrFail();

        $this->expectException(LogicException::class);
        $receipt->customer_name = 'Someone Else';
        $receipt->save();
    }

    public function test_receipt_lines_cannot_be_deleted_through_the_model(): void
    {
        $admin = $this->createSuperAdmin();
        $this->submitAndApprove($admin, $this->createTrainee(), $this->makePlan('trainee'))->assertOk();

        $this->expectException(LogicException::class);
        Receipt::query()->firstOrFail()->lines()->firstOrFail()->delete();
    }

    public function test_users_see_only_their_own_receipts(): void
    {
        $admin = $this->createSuperAdmin();
        $a = $this->createTrainee();
        $b = $this->createTrainee();
        $plan = $this->makePlan('trainee');
        $receiptId = $this->submitAndApprove($admin, $a, $plan)->assertOk()->json('data.receipt.id');

        Sanctum::actingAs($a);
        $this->getJson('/api/v1/receipts')->assertOk()->assertJsonCount(1, 'data')->assertJsonMissingPath('data.0.void_reason');
        $this->getJson("/api/v1/receipts/{$receiptId}")->assertOk()->assertJsonPath('data.lines.0.kind', 'price');
        $this->getJson("/api/v1/admin/receipts/{$receiptId}")->assertForbidden();
        $this->postJson("/api/v1/admin/receipts/{$receiptId}/void", ['reason' => 'nope'])->assertForbidden();

        Sanctum::actingAs($b);
        $this->getJson('/api/v1/receipts')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/receipts/{$receiptId}")->assertNotFound();
    }
}
