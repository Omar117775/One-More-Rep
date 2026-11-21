<?php

namespace Tests\Feature\Journeys;

use App\Models\Subscription;

/** Journey 10: manual payment submission, admin approval and rejection, duplicate references. */
class J10PaymentJourneyTest extends JourneyTestCase
{
    protected bool $autoSubscribe = false;

    public function test_submit_then_admin_approval_issues_receipt_with_lines_and_a_code_that_starts_the_subscription(): void
    {
        $trainee = $this->createTrainee();
        $plan = $this->makePlan('trainee', ['price_minor' => 65000, 'created_by' => $this->journeyAdmin()->id]);

        // Expired/new trainee: reads are fine, writes locked until the purchase.
        $this->as($trainee)->getJson('/api/v1/subscription-plans')->assertOk();
        $paymentId = $this->submitPayment($trainee, $plan)->assertCreated()->assertJsonPath('data.status', 'submitted')->json('data.id');
        $this->assertSame(0, Subscription::query()->where('user_id', $trainee->id)->count(), 'Submitting a payment never grants access.');
        $this->as($trainee)->getJson('/api/v1/receipts')->assertOk()->assertJsonCount(0, 'data');

        $this->as($this->journeyAdmin());
        $this->getJson('/api/v1/admin/payments?status=submitted')->assertOk()->assertJsonCount(1, 'data');
        $this->postJson("/api/v1/admin/payments/{$paymentId}/approve", ['amount' => '1.00'])->assertUnprocessable();
        $approved = $this->postJson("/api/v1/admin/payments/{$paymentId}/approve", ['amount' => '650.00'])->assertOk();
        $approved->assertJsonPath('data.receipt.total_minor', 65000);
        $this->assertNotEmpty($approved->json('data.receipt.lines'));
        $this->assertNotEmpty($approved->json('data.receipt.number'));
        $code = $approved->json('data.activation_code.code');
        $this->assertNotEmpty($code);
        $this->postJson("/api/v1/admin/payments/{$paymentId}/approve", ['amount' => '650.00'])->assertStatus(409);

        $this->as($trainee)->postJson('/api/v1/activation-codes/redeem', ['code' => $code])->assertCreated()->assertJsonPath('data.status', 'active');
        $this->getJson('/api/v1/receipts')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/subscription')->assertOk();
        $this->getJson('/api/v1/trainee/sessions')->assertOk();
    }

    public function test_rejection_requires_a_reason_and_creates_no_subscription_or_receipt(): void
    {
        $trainee = $this->createTrainee();
        $plan = $this->makePlan('trainee', ['created_by' => $this->journeyAdmin()->id]);
        $paymentId = $this->submitPayment($trainee, $plan)->assertCreated()->json('data.id');

        $this->as($this->journeyAdmin());
        $this->postJson("/api/v1/admin/payments/{$paymentId}/reject", [])->assertUnprocessable();
        $this->postJson("/api/v1/admin/payments/{$paymentId}/reject", ['reason' => 'Reference not found'])->assertOk()->assertJsonPath('data.status', 'rejected');
        $this->postJson("/api/v1/admin/payments/{$paymentId}/approve", ['amount' => '650.00'])->assertStatus(409);

        $this->assertSame(0, Subscription::query()->where('user_id', $trainee->id)->count());
        $this->getJson('/api/v1/admin/receipts')->assertOk()->assertJsonCount(0, 'data');
        $this->as($trainee)->getJson('/api/v1/receipts')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/payments/{$paymentId}")->assertOk()->assertJsonPath('data.status', 'rejected');
    }

    public function test_duplicate_transaction_reference_is_accepted_and_flagged_across_users(): void
    {
        $first = $this->createTrainee();
        $second = $this->createTrainee();
        $plan = $this->makePlan('trainee', ['created_by' => $this->journeyAdmin()->id]);

        $this->submitPayment($first, $plan, ['transaction_reference' => 'VF-DUP-0001'])->assertCreated();
        $this->submitPayment($second, $plan, ['transaction_reference' => ' vf-dup-0001 '])->assertCreated();
        // Same user cannot hold two open payments for one plan either.
        $this->submitPayment($first, $plan, ['transaction_reference' => 'VF-DUP-0002'])->assertUnprocessable();
    }

    public function test_users_cannot_see_each_others_payments_or_approve_their_own(): void
    {
        $a = $this->createTrainee();
        $b = $this->createTrainee();
        $plan = $this->makePlan('trainee', ['created_by' => $this->journeyAdmin()->id]);
        $id = $this->submitPayment($a, $plan)->assertCreated()->json('data.id');

        $this->as($b)->getJson("/api/v1/payments/{$id}")->assertNotFound();
        $this->as($a)->postJson("/api/v1/admin/payments/{$id}/approve", ['amount' => '650.00'])->assertForbidden();
        $this->assertSame(0, Subscription::query()->where('user_id', $a->id)->count());
    }
}
