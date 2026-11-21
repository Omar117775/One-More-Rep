<?php

namespace Tests\Integration;

use App\Models\ActivationCode;
use App\Models\AuditLog;
use App\Models\Payment;
use App\Models\ServiceEntitlement;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Payments\ActivationCodeService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Payment -> approval -> receipt -> activation code -> redemption through the real API on PostgreSQL. */
class PaymentCodeFlowTest extends FlowTestCase
{
    private function redeem(User $user, string $code)
    {
        return $this->as($user)->postJson('/api/v1/activation-codes/redeem', ['code' => $code]);
    }

    /** @return array{0: int, 1: string, 2: int} payment id, plain code, receipt id */
    private function approved(User $admin, User $trainee, $plan, array $extra = []): array
    {
        $json = $this->submitAndApprove($admin, $trainee, $plan, $extra)->assertOk()->json('data');

        return [$json['payment']['id'], $json['activation_code']['code'], $json['receipt']['id']];
    }

    public function test_platform_flow_submit_approve_redeem_and_generic_second_redeem(): void
    {
        $admin = $this->createSuperAdmin();
        $trainee = $this->createTrainee();
        $other = $this->createTrainee();
        $plan = $this->pgPlan($admin->id);

        [$paymentId, $code] = $this->approved($admin, $trainee, $plan);

        $this->assertDatabaseHas('receipts', ['payment_id' => $paymentId]);

        $this->redeem($trainee, $code)->assertCreated();
        $row = ActivationCode::query()->firstOrFail();
        $this->assertNotNull($row->redeemed_at);
        $this->assertNotNull($row->redeemed_subscription_id);
        $this->assertSame(1, Subscription::query()->where('user_id', $trainee->id)->count());

        $again = $this->redeem($trainee, $code)->assertStatus(422);
        $this->assertSame(ActivationCodeService::INVALID_MESSAGE, $again->json('errors.code.0'));
        $stranger = $this->redeem($other, $code)->assertStatus(422);
        $this->assertSame($again->getContent(), $stranger->getContent());
        $this->assertSame(1, Subscription::query()->where('user_id', $trainee->id)->count());
    }

    public function test_service_flow_creates_entitlement_through_the_redeemed_target_check(): void
    {
        $admin = $this->createSuperAdmin();
        $trainee = $this->createTrainee();
        $coach = $this->createCoach();
        $relationship = $this->adminLink($admin, $coach, $trainee);
        $plan = $this->servicePlan($admin->id, 'nutrition');

        $json = $this->submitAndApprove($admin, $trainee, $plan, ['relationship_id' => $relationship])->assertOk()->json('data');
        $this->assertNull($json['subscription']);
        $this->assertSame(0, ServiceEntitlement::query()->count());

        $this->redeem($trainee, $json['activation_code']['code'])->assertCreated()->assertJsonPath('data.service', 'nutrition');

        $entitlement = ServiceEntitlement::query()->firstOrFail();
        $code = ActivationCode::query()->firstOrFail();
        $this->assertSame($entitlement->id, $code->redeemed_relationship_service_id);
        $this->assertNull($code->redeemed_subscription_id);
        $this->assertSame(0, Subscription::query()->where('user_id', $trainee->id)->count());

        $this->redeem($trainee, $json['activation_code']['code'])->assertStatus(422);
        $this->assertSame(1, ServiceEntitlement::query()->count());
    }

    public function test_revoked_expired_and_reissued_codes(): void
    {
        $admin = $this->createSuperAdmin();
        $trainee = $this->createTrainee();
        [, $plain] = $this->approved($admin, $trainee, $this->pgPlan($admin->id));
        $code = ActivationCode::query()->firstOrFail();

        $new = $this->as($admin)->postJson("/api/v1/admin/activation-codes/{$code->id}/reissue", ['reason' => 'Lost'])->assertCreated();
        $this->assertSame($new->json('data.id'), $code->fresh()->replaced_by_id);
        $this->redeem($trainee, $plain)->assertStatus(422);

        $newId = $new->json('data.id');
        $this->as($admin)->postJson("/api/v1/admin/activation-codes/{$newId}/revoke", ['reason' => 'Fraud'])->assertOk();
        $this->redeem($trainee, $new->json('data.code'))->assertStatus(422);
        $this->assertSame(0, Subscription::query()->where('user_id', $trainee->id)->count());

        $again = $this->as($admin)->postJson("/api/v1/admin/activation-codes/{$newId}/reissue", ['reason' => 'Mistake'])->assertCreated();
        $this->redeem($trainee, $again->json('data.code'))->assertCreated();

        $other = $this->createTrainee();
        [, $expiring] = $this->approved($admin, $other, $this->pgPlan($admin->id));
        $this->travel(31)->days();
        $this->redeem($other, $expiring)->assertStatus(422);
        $this->assertSame(0, Subscription::query()->where('user_id', $other->id)->count());
        $this->as($admin)->getJson('/api/v1/admin/activation-codes?status=expired')->assertOk();
    }

    public function test_open_payment_indexes_for_platform_and_service(): void
    {
        $admin = $this->createSuperAdmin();
        $trainee = $this->createTrainee();
        $a = $this->adminLink($admin, $this->createCoach(), $trainee);
        $b = $this->adminLink($admin, $this->createCoach(), $trainee);
        $service = $this->servicePlan($admin->id);
        $platform = $this->pgPlan($admin->id);

        $this->submitPayment($trainee, $platform)->assertCreated();
        $this->submitPayment($trainee, $platform)->assertStatus(422);
        $this->submitPayment($trainee, $service, ['relationship_id' => $a])->assertCreated();
        $this->submitPayment($trainee, $service, ['relationship_id' => $a])->assertStatus(422);
        $this->submitPayment($trainee, $service, ['relationship_id' => $b])->assertCreated();
        $this->assertSame(3, Payment::query()->count());
    }

    public function test_reference_conflict_suffix_respects_payments_reference_unique(): void
    {
        $admin = $this->createSuperAdmin();
        $plan = $this->pgPlan($admin->id);

        $id1 = $this->submitPayment($this->createTrainee(), $plan, ['transaction_reference' => 'ABC-123'])->assertCreated()->json('data.id');
        $id2 = $this->submitPayment($this->createTrainee(), $plan, ['transaction_reference' => 'abc 123'])->assertCreated()->json('data.id');
        $id3 = $this->submitPayment($this->createTrainee(), $plan, ['transaction_reference' => 'ABC-123'])->assertCreated()->json('data.id');

        $normalized = DB::table('payments')->orderBy('id')->pluck('transaction_reference_normalized')->all();
        $this->assertCount(3, array_unique($normalized));
        $this->assertStringContainsString('#', $normalized[1]);
        $this->assertStringContainsString('#', $normalized[2]);

        $this->as($admin)->getJson("/api/v1/admin/payments/{$id1}")->assertJsonPath('data.reference_conflict', true);

        $amount = number_format($plan->price_minor / 100, 2, '.', '');
        $this->postJson("/api/v1/admin/payments/{$id2}/approve", ['amount' => $amount])->assertStatus(422);
        $this->postJson("/api/v1/admin/payments/{$id2}/approve", ['amount' => $amount, 'confirm_conflict' => true, 'conflict_reason' => 'Checked statement'])->assertOk();
        // A confirmed approval resolves the conflict: the sibling submissions are auto-rejected
        // (P2 security fix), so a second approval or a manual reject of them now conflicts.
        foreach ([$id1, $id3] as $sibling) {
            $this->assertSame('rejected', DB::table('payments')->where('id', $sibling)->value('status'));
        }
        $this->postJson("/api/v1/admin/payments/{$id3}/reject", ['reason' => 'No transfer'])->assertStatus(409);
        $this->postJson("/api/v1/admin/payments/{$id1}/approve", ['amount' => $amount, 'confirm_conflict' => true, 'conflict_reason' => 'Retry'])->assertStatus(409);
    }

    public function test_discount_is_consumed_on_approval(): void
    {
        $admin = $this->createSuperAdmin();
        $trainee = $this->createTrainee();
        $plan = $this->pgPlan($admin->id);
        $discount = $this->createDiscount($admin, $trainee, ['amount_minor' => 15000]);

        $id = $this->submitPayment($trainee, $plan, ['discount_id' => $discount->id, 'amount' => '500.00'])
            ->assertCreated()->assertJsonPath('data.final_minor', 50000)->json('data.id');
        $this->assertNull($discount->fresh()->consumed_at);
        $json = $this->as($admin)->postJson("/api/v1/admin/payments/{$id}/approve", ['amount' => '500.00'])->assertOk()->json('data');
        $this->assertNotNull($discount->fresh()->consumed_at);
        $this->assertContains(-15000, array_column($json['receipt']['lines'], 'amount_minor'));
    }

    public function test_void_then_reissue_needs_override_and_audits_it(): void
    {
        $admin = $this->createSuperAdmin();
        [, , $receiptId] = $this->approved($admin, $this->createTrainee(), $this->pgPlan($admin->id));
        $code = ActivationCode::query()->firstOrFail();

        $this->as($admin)->postJson("/api/v1/admin/receipts/{$receiptId}/void", ['reason' => 'Refunded'])->assertOk();
        $this->postJson("/api/v1/admin/receipts/{$receiptId}/void", ['reason' => 'again'])->assertStatus(409);

        $this->postJson("/api/v1/admin/activation-codes/{$code->id}/reissue", ['reason' => 'Retry'])
            ->assertStatus(422)->assertJsonValidationErrors('override_reason');
        $this->assertSame(1, ActivationCode::query()->count());

        $this->postJson("/api/v1/admin/activation-codes/{$code->id}/reissue", ['reason' => 'Retry', 'override_reason' => 'Admin error'])->assertCreated();
        $this->assertSame(2, ActivationCode::query()->count());
        $this->assertTrue(AuditLog::query()->where('action', 'activation_code.reissued')->exists());
    }

    public function test_receipt_numbers_are_sequential_per_business_year(): void
    {
        $admin = $this->createSuperAdmin();
        $plan = $this->pgPlan($admin->id);

        $this->travelTo(CarbonImmutable::parse('2027-12-31 21:30:00', 'UTC'));
        $this->submitAndApprove($admin, $this->createTrainee(), $plan)->assertOk()->assertJsonPath('data.receipt.number', 'OMR-2027-000001');
        $this->travelTo(CarbonImmutable::parse('2027-12-31 22:30:00', 'UTC'));
        $this->submitAndApprove($admin, $this->createTrainee(), $plan)->assertOk()->assertJsonPath('data.receipt.number', 'OMR-2028-000001');
        $this->submitAndApprove($admin, $this->createTrainee(), $plan)->assertOk()->assertJsonPath('data.receipt.number', 'OMR-2028-000002');
    }
}
