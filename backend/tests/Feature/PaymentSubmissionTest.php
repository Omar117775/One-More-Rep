<?php

namespace Tests\Feature;

use App\Enums\Enums\DiscountType;
use App\Models\AuditLog;
use App\Models\Payment;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesPayments;
use Tests\Concerns\CreatesUsers;

/**
 * PRODUCT_DECISIONS_R1 #10, #12, I-2, I-3: manual payment submission, evidence and discounts.
 */
class PaymentSubmissionTest extends FeatureTestCase
{
    use CreatesPayments;
    use CreatesUsers;

    protected bool $autoSubscribe = false;

    public function test_trainee_submits_a_payment_and_the_server_computes_amounts(): void
    {
        $admin = $this->createSuperAdmin();
        $trainee = $this->createTrainee();
        $plan = $this->makePlan('trainee', ['price_minor' => 65000]);

        $this->submitPayment($trainee, $plan, ['amount' => '650'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'submitted')
            ->assertJsonPath('data.price_minor', 65000)
            ->assertJsonPath('data.discount_minor', 0)
            ->assertJsonPath('data.final_minor', 65000)
            ->assertJsonPath('data.reported_amount_minor', 65000)
            ->assertJsonPath('data.plan_name', $plan->name)
            ->assertJsonMissingPath('data.evidence_path');

        $this->assertSame(1, Payment::query()->where('user_id', $trainee->id)->count());
        $this->assertNotNull($admin->id);
    }

    public function test_client_cannot_supply_prices_status_or_user(): void
    {
        $this->createSuperAdmin();
        $trainee = $this->createTrainee();
        $plan = $this->makePlan('trainee');

        foreach (['final_minor' => 1, 'price_minor' => 1, 'discount_minor' => 1, 'status' => 'approved', 'user_id' => 1] as $field => $value) {
            $this->submitPayment($trainee, $plan, [$field => $value])->assertStatus(422)->assertJsonValidationErrors($field);
        }
    }

    public function test_amount_must_be_a_plain_decimal_with_at_most_two_places(): void
    {
        $this->createSuperAdmin();
        $trainee = $this->createTrainee();
        $plan = $this->makePlan('trainee');

        foreach (['650.005', '-1', 'abc', '1e3', '6,50'] as $bad) {
            $this->submitPayment($trainee, $plan, ['amount' => $bad])->assertStatus(422)->assertJsonValidationErrors('amount');
        }
    }

    public function test_plan_must_be_active_and_match_the_account_type(): void
    {
        $this->createSuperAdmin();
        $trainee = $this->createTrainee();
        $coach = $this->createCoach();
        $traineePlan = $this->makePlan('trainee');
        $coachPlan = $this->makePlan('coach');
        $inactive = $this->makePlan('trainee', ['name' => 'Old', 'is_active' => false]);

        $this->submitPayment($trainee, $coachPlan)->assertStatus(422)->assertJsonValidationErrors('plan_id');
        $this->submitPayment($coach, $traineePlan)->assertStatus(422)->assertJsonValidationErrors('plan_id');
        $this->submitPayment($trainee, $inactive)->assertStatus(422)->assertJsonValidationErrors('plan_id');
        $this->submitPayment($coach, $coachPlan)->assertCreated();
    }

    public function test_expired_users_can_submit_a_payment_to_renew(): void
    {
        $this->createSuperAdmin();
        $trainee = $this->createTrainee();
        $this->giveSubscription($trainee, 'expired');
        $plan = $this->makePlan('trainee');

        $this->submitPayment($trainee, $plan)->assertCreated();
    }

    public function test_transaction_date_cannot_be_in_the_future_or_older_than_90_days(): void
    {
        $this->createSuperAdmin();
        $trainee = $this->createTrainee();
        $plan = $this->makePlan('trainee');
        $tz = config('app.business_timezone');

        $this->submitPayment($trainee, $plan, ['transaction_date' => now($tz)->addDay()->toDateString()])->assertStatus(422)->assertJsonValidationErrors('transaction_date');
        $this->submitPayment($trainee, $plan, ['transaction_date' => now($tz)->subDays(91)->toDateString()])->assertStatus(422)->assertJsonValidationErrors('transaction_date');
        $this->submitPayment($trainee, $plan, ['transaction_date' => now($tz)->subDays(90)->toDateString()])->assertCreated();
    }

    public function test_required_fields_and_method_enum(): void
    {
        $this->createSuperAdmin();
        $trainee = $this->createTrainee();
        $plan = $this->makePlan('trainee');

        Sanctum::actingAs($trainee);
        $this->postJson('/api/v1/payments', ['plan_id' => $plan->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['method', 'payer_identifier', 'transaction_reference', 'amount', 'transaction_date']);

        $this->submitPayment($trainee, $plan, ['method' => 'paypal'])->assertStatus(422)->assertJsonValidationErrors('method');
    }

    public function test_zero_final_amount_needs_no_method_reference_or_evidence(): void
    {
        $admin = $this->createSuperAdmin();
        $trainee = $this->createTrainee();
        $plan = $this->makePlan('trainee', ['price_minor' => 65000]);
        $discount = $this->createDiscount($admin, $trainee, ['type' => DiscountType::PERCENT, 'percent_bp' => 10000]);

        Sanctum::actingAs($trainee);
        $this->postJson('/api/v1/payments', ['plan_id' => $plan->id, 'discount_id' => $discount->id])
            ->assertCreated()
            ->assertJsonPath('data.final_minor', 0)
            ->assertJsonPath('data.discount_minor', 65000)
            ->assertJsonPath('data.method', null)
            ->assertJsonPath('data.transaction_reference', null);
    }

    public function test_discount_is_applied_server_side_and_reserved(): void
    {
        $admin = $this->createSuperAdmin();
        $trainee = $this->createTrainee();
        $planA = $this->makePlan('trainee', ['name' => 'A', 'price_minor' => 65000]);
        $planB = $this->makePlan('trainee', ['name' => 'B', 'price_minor' => 65000]);
        $discount = $this->createDiscount($admin, $trainee, ['amount_minor' => 10000]);

        $this->submitPayment($trainee, $planA, ['discount_id' => $discount->id, 'amount' => '550'])
            ->assertCreated()
            ->assertJsonPath('data.discount_minor', 10000)
            ->assertJsonPath('data.final_minor', 55000);

        // Reserved by the first submitted payment: cannot be reused for a second purchase.
        $this->submitPayment($trainee, $planB, ['discount_id' => $discount->id])
            ->assertStatus(422)->assertJsonValidationErrors('discount_id');
    }

    public function test_discount_eligibility_rules(): void
    {
        $admin = $this->createSuperAdmin();
        $trainee = $this->createTrainee();
        $other = $this->createTrainee();
        $planA = $this->makePlan('trainee', ['name' => 'A']);
        $planB = $this->makePlan('trainee', ['name' => 'B']);

        $others = $this->createDiscount($admin, $other);
        $expired = $this->createDiscount($admin, $trainee, ['valid_until' => now()->subDay()]);
        $future = $this->createDiscount($admin, $trainee, ['valid_from' => now()->addDay()]);
        $wrongPlan = $this->createDiscount($admin, $trainee, ['plan_id' => $planB->id]);
        $revoked = $this->createDiscount($admin, $trainee);
        $revoked->revoked_at = now();
        $revoked->revoked_by = $admin->id;
        $revoked->revoke_reason = 'test';
        $revoked->save();

        foreach ([$others, $expired, $future, $wrongPlan, $revoked] as $discount) {
            $this->submitPayment($trainee, $planA, ['discount_id' => $discount->id])
                ->assertStatus(422)->assertJsonValidationErrors('discount_id');
        }

        $this->submitPayment($trainee, $planB, ['discount_id' => $wrongPlan->id, 'amount' => '550'])->assertCreated();
    }

    public function test_coaches_cannot_use_discounts(): void
    {
        $admin = $this->createSuperAdmin();
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $plan = $this->makePlan('coach');
        $discount = $this->createDiscount($admin, $trainee);

        $this->submitPayment($coach, $plan, ['discount_id' => $discount->id])->assertStatus(422)->assertJsonValidationErrors('discount_id');
    }

    public function test_duplicate_reference_is_accepted_flagged_for_both_and_released_on_rejection(): void
    {
        $admin = $this->createSuperAdmin();
        $first = $this->createTrainee();
        $second = $this->createTrainee();
        $plan = $this->makePlan('trainee');

        $id = $this->submitPayment($first, $plan, ['transaction_reference' => 'ABC-123'])->assertCreated()->json('data.id');

        // Case and punctuation variants are accepted with the same generic response; no distinct error.
        $id2 = $this->submitPayment($second, $plan, ['transaction_reference' => 'abc 123'])->assertCreated()->json('data.id');

        Sanctum::actingAs($admin);
        $this->getJson("/api/v1/admin/payments/{$id}")->assertJsonPath('data.reference_conflict', true);
        $this->getJson("/api/v1/admin/payments/{$id2}")->assertJsonPath('data.reference_conflict', true)
            ->assertJsonPath('data.transaction_reference', 'abc 123');
        $this->assertTrue(collect($this->getJson('/api/v1/admin/payments')->json('data'))->every(fn ($p) => $p['reference_conflict'] === true));

        $this->postJson("/api/v1/admin/payments/{$id}/reject", ['reason' => 'No matching transfer'])->assertOk();

        // Once the other is rejected the remaining payment is no longer in conflict.
        $this->getJson("/api/v1/admin/payments/{$id2}")->assertJsonPath('data.reference_conflict', false);
        $this->submitPayment($first, $plan, ['transaction_reference' => 'abc 123'])->assertCreated();
    }

    public function test_conflicting_payment_needs_confirmation_and_reason_to_approve(): void
    {
        $admin = $this->createSuperAdmin();
        $first = $this->createTrainee();
        $second = $this->createTrainee();
        $plan = $this->makePlan('trainee');

        $this->submitPayment($first, $plan, ['transaction_reference' => 'REF-APPROVED'])->assertCreated();
        $id = $this->submitPayment($second, $plan, ['transaction_reference' => 'REF-APPROVED'])->assertCreated()->json('data.id');
        $amount = number_format($plan->price_minor / 100, 2, '.', '');

        Sanctum::actingAs($admin);
        $this->postJson("/api/v1/admin/payments/{$id}/approve", ['amount' => $amount])
            ->assertStatus(422)->assertJsonValidationErrors('confirm_conflict');
        $this->postJson("/api/v1/admin/payments/{$id}/approve", ['amount' => $amount, 'confirm_conflict' => true])
            ->assertStatus(422)->assertJsonValidationErrors('confirm_conflict');
        $this->postJson("/api/v1/admin/payments/{$id}/approve", ['amount' => $amount, 'confirm_conflict' => true, 'conflict_reason' => 'Payer phone matches the verified profile'])
            ->assertOk();

        $log = AuditLog::query()->where('action', 'payment.approved')->where('entity_id', $id)->firstOrFail();
        $this->assertTrue($log->metadata['reference_conflict']);
    }

    public function test_image_evidence_has_exif_stripped(): void
    {
        Storage::fake('local');
        $this->createSuperAdmin();
        $trainee = $this->createTrainee();
        $plan = $this->makePlan('trainee');

        // Minimal JPEG with an APP1 (Exif) segment carrying a marker string.
        $jpeg = "\xFF\xD8"."\xFF\xE1\x00\x0EExif\x00\x00SECRET"."\xFF\xDA\x00\x02\x00"."\xFF\xD9";
        $file = UploadedFile::fake()->createWithContent('proof.jpg', $jpeg);

        Sanctum::actingAs($trainee);
        $id = $this->postJson('/api/v1/payments', [...$this->paymentPayload($plan), 'evidence' => $file])->assertCreated()->json('data.id');

        $stored = Storage::disk('local')->get(Payment::query()->findOrFail($id)->evidence_path);
        $this->assertStringNotContainsString('SECRET', $stored);
    }

    public function test_only_one_open_payment_per_plan(): void
    {
        $this->createSuperAdmin();
        $trainee = $this->createTrainee();
        $plan = $this->makePlan('trainee');

        $this->submitPayment($trainee, $plan)->assertCreated();
        $this->submitPayment($trainee, $plan)->assertStatus(422)->assertJsonValidationErrors('plan_id');
    }

    public function test_evidence_upload_stores_a_private_randomly_named_file(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $this->createSuperAdmin();
        $trainee = $this->createTrainee();
        $plan = $this->makePlan('trainee');

        $response = $this->submitPayment($trainee, $plan, ['evidence' => $this->pngFile('my-secret-name.png')])->assertCreated();
        $payment = Payment::query()->findOrFail($response->json('data.id'));

        $this->assertTrue($payment->hasEvidence());
        $this->assertStringStartsWith('payment-evidence/', $payment->evidence_path);
        $this->assertStringNotContainsString('my-secret-name', $payment->evidence_path);
        Storage::disk('local')->assertExists($payment->evidence_path);
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertStringNotContainsString($payment->evidence_path, $response->getContent());
        $response->assertJsonPath('data.evidence_url', url("/api/v1/payments/{$payment->id}/evidence"));
    }

    public function test_evidence_type_and_size_are_validated_by_content(): void
    {
        Storage::fake('local');
        $this->createSuperAdmin();
        $trainee = $this->createTrainee();
        $plan = $this->makePlan('trainee');

        $disguised = $this->realUpload('<?php echo "pwned"; ?>', 'shell.jpg');
        $this->submitPayment($trainee, $plan, ['evidence' => $disguised])->assertStatus(422)->assertJsonValidationErrors('evidence');

        $exe = $this->realUpload("MZ\x90\x00\x03", 'proof.exe');
        $this->submitPayment($trainee, $plan, ['evidence' => $exe])->assertStatus(422)->assertJsonValidationErrors('evidence');

        $tooBig = $this->realUpload("%PDF-1.4\n".str_repeat('A', 5121 * 1024), 'big.pdf');
        $this->submitPayment($trainee, $plan, ['evidence' => $tooBig])->assertStatus(422)->assertJsonValidationErrors('evidence');

        $this->assertSame(0, Payment::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles());

        $this->submitPayment($trainee, $plan, ['evidence' => $this->pdfFile()])->assertCreated();
    }

    public function test_evidence_is_only_downloadable_by_the_owner_and_super_admins(): void
    {
        Storage::fake('local');
        $admin = $this->createSuperAdmin();
        $owner = $this->createTrainee();
        $other = $this->createTrainee();
        $coach = $this->createCoach();
        $plan = $this->makePlan('trainee');

        $id = $this->submitPayment($owner, $plan, ['evidence' => $this->pngFile()])->assertCreated()->json('data.id');
        $path = Payment::query()->findOrFail($id)->evidence_path;

        Sanctum::actingAs($owner);
        $this->get("/api/v1/payments/{$id}/evidence")
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Type', 'image/png');

        Sanctum::actingAs($other);
        $this->getJson("/api/v1/payments/{$id}/evidence")->assertNotFound();
        $this->getJson("/api/v1/payments/{$id}")->assertNotFound();

        Sanctum::actingAs($coach);
        $this->getJson("/api/v1/payments/{$id}/evidence")->assertNotFound();
        $this->getJson("/api/v1/admin/payments/{$id}/evidence")->assertForbidden();

        Sanctum::actingAs($admin);
        $this->get("/api/v1/admin/payments/{$id}/evidence")->assertOk();
        $this->assertTrue(AuditLog::query()->where('action', 'payment.evidence_viewed')->where('actor_user_id', $admin->id)->exists());

        // No public route exposes the file.
        $this->get('/storage/'.$path)->assertNotFound();
        $this->get('/'.$path)->assertNotFound();

        $this->app['auth']->forgetGuards();
        $this->getJson("/api/v1/payments/{$id}/evidence")->assertUnauthorized();
    }

    public function test_users_only_see_their_own_payments(): void
    {
        $this->createSuperAdmin();
        $a = $this->createTrainee();
        $b = $this->createTrainee();
        $plan = $this->makePlan('trainee');
        $this->submitPayment($a, $plan)->assertCreated();

        Sanctum::actingAs($b);
        $this->getJson('/api/v1/payments')->assertOk()->assertJsonCount(0, 'data');

        Sanctum::actingAs($a);
        $this->getJson('/api/v1/payments')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_super_admin_and_unauthenticated_cannot_submit(): void
    {
        $admin = $this->createSuperAdmin();
        $plan = $this->makePlan('trainee');

        $this->submitPayment($admin, $plan)->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/payments', [])->assertUnauthorized();
    }

    public function test_audit_log_never_contains_payer_data_or_references(): void
    {
        $admin = $this->createSuperAdmin();
        $trainee = $this->createTrainee();
        $plan = $this->makePlan('trainee');

        $this->submitAndApprove($admin, $trainee, $plan, [
            'payer_identifier' => '01099887766',
            'transaction_reference' => 'SECRET-REF-9911',
            'evidence' => $this->pngFile(),
        ])->assertOk();

        $dump = json_encode(AuditLog::query()->get()->toArray());
        $this->assertStringNotContainsString('01099887766', $dump);
        $this->assertStringNotContainsString('SECRET-REF-9911', $dump);
        $this->assertStringNotContainsString('payment-evidence', $dump);
        $this->assertTrue(AuditLog::query()->where('action', 'payment.submitted')->exists());
    }

    public function test_payment_submission_is_rate_limited(): void
    {
        $this->createSuperAdmin();
        $trainee = $this->createTrainee();
        Sanctum::actingAs($trainee);

        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/v1/payments', [])->assertStatus(422);
        }

        $this->postJson('/api/v1/payments', [])->assertStatus(429);
    }
}
