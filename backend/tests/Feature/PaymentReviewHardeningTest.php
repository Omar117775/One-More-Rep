<?php

namespace Tests\Feature;

use App\Models\ActivationCode;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\Role;
use App\Models\Subscription;
use App\Services\Payments\ActivationCodeService;
use App\Support\Payments\ActivationCodeFormat;
use Illuminate\Database\QueryException;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\Concerns\CreatesPayments;
use Tests\Concerns\CreatesUsers;

/**
 * M5 security review follow-ups: one-time code never in the session, production pepper, per-IP
 * redeem limit, payer re-check on approval, verified email, no bindings in errors.
 */
class PaymentReviewHardeningTest extends FeatureTestCase
{
    use CreatesPayments;
    use CreatesUsers;

    protected bool $autoSubscribe = false;

    public function test_web_approval_renders_the_code_from_the_post_response_without_storing_it(): void
    {
        $admin = $this->createSuperAdmin();
        $trainee = $this->createTrainee();
        $plan = $this->makePlan('trainee');
        $id = $this->submitPayment($trainee, $plan)->assertCreated()->json('data.id');

        $this->app['auth']->forgetGuards();
        $response = $this->actingAs($admin)->post("/admin/payments/{$id}/approve", ['amount' => '650'])->assertOk();

        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('max-age=0', $response->headers->get('Cache-Control'));
        $this->assertSame('no-cache', $response->headers->get('Pragma'));
        $this->assertNull(session('activation_code'));
        $this->assertArrayNotHasKey('activation_code', session()->all());

        $row = ActivationCode::query()->firstOrFail();
        $response->assertSee('Activation code (shown once)');
        $this->assertSame(1, preg_match_all('/OMR-'.$row->prefix.'(-[0-9A-Z]{4}){5}-[0-9A-Z]{2}/', $response->getContent(), $m));

        $follow = $this->actingAs($admin)->get("/admin/payments/{$id}")->assertOk();
        $this->assertSame(0, preg_match('/OMR-'.$row->prefix.'-/', $follow->getContent()));
        $follow->assertDontSee('Activation code (shown once)');
        $this->actingAs($admin)->get('/admin/activation-codes')->assertOk()->assertDontSee('Activation code (shown once)');
    }

    public function test_web_reissue_renders_the_code_from_the_post_response_without_storing_it(): void
    {
        $admin = $this->createSuperAdmin();
        $trainee = $this->createTrainee();
        $plan = $this->makePlan('trainee');
        $this->submitAndApprove($admin, $trainee, $plan)->assertOk();
        $old = ActivationCode::query()->firstOrFail();

        $this->app['auth']->forgetGuards();
        $response = $this->actingAs($admin)->post("/admin/activation-codes/{$old->id}/reissue", ['reason' => 'Lost the code'])->assertOk();

        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertSame('no-cache', $response->headers->get('Pragma'));
        $this->assertArrayNotHasKey('activation_code', session()->all());
        $response->assertSee('Activation code (shown once)');

        $this->actingAs($admin)->get('/admin/activation-codes')->assertOk()->assertDontSee('Activation code (shown once)');
    }

    public function test_api_approve_and_reissue_responses_are_no_store(): void
    {
        $admin = $this->createSuperAdmin();
        $trainee = $this->createTrainee();
        $this->submitAndApprove($admin, $trainee, $this->makePlan('trainee'))->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');
        $code = ActivationCode::query()->firstOrFail();

        Sanctum::actingAs($admin);
        $this->postJson("/api/v1/admin/activation-codes/{$code->id}/reissue", ['reason' => 'Replace it'])
            ->assertCreated()->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_production_requires_an_explicit_pepper(): void
    {
        config(['activation_codes.pepper' => '']);
        $code = ActivationCodeFormat::generate();

        // Local/testing falls back to the application key.
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', ActivationCodeFormat::hash($code));

        $this->app['env'] = 'production';
        try {
            ActivationCodeFormat::hash($code);
            $this->fail('Expected an exception without a pepper in production.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('ACTIVATION_CODE_PEPPER', $e->getMessage());
        }

        config(['activation_codes.pepper' => 'prod-pepper']);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', ActivationCodeFormat::hash($code));

        $this->app['env'] = 'testing';
        config(['activation_codes.pepper' => '', 'app.key' => '']);
        $this->expectException(RuntimeException::class);
        ActivationCodeFormat::hash($code);
    }

    public function test_redeem_has_a_per_ip_limit_across_users(): void
    {
        $bad = 'OMR-0000-0000-0000-0000-0000-0000-00';

        // 12 users x 5 attempts stay under the per-user limits; the 61st request from the IP is blocked.
        for ($u = 0; $u < 12; $u++) {
            $trainee = $this->createTrainee();
            Sanctum::actingAs($trainee);
            for ($i = 0; $i < 5; $i++) {
                $this->postJson('/api/v1/activation-codes/redeem', ['code' => $bad])->assertStatus(422);
            }
        }

        Sanctum::actingAs($this->createTrainee());
        $this->postJson('/api/v1/activation-codes/redeem', ['code' => $bad])->assertStatus(429);
    }

    public function test_approval_rechecks_the_payer_account(): void
    {
        $admin = $this->createSuperAdmin();
        $inactive = $this->createTrainee();
        $roleless = $this->createCoach();
        $plan = $this->makePlan('trainee');
        $coachPlan = $this->makePlan('coach');
        $a = $this->submitPayment($inactive, $plan)->assertCreated()->json('data.id');
        $b = $this->submitPayment($roleless, $coachPlan)->assertCreated()->json('data.id');

        $inactive->forceFill(['is_active' => false])->save();
        $roleless->roles()->detach(Role::query()->where('name', 'coach')->value('id'));

        Sanctum::actingAs($admin);
        $this->postJson("/api/v1/admin/payments/{$a}/approve", ['amount' => '650'])->assertStatus(409);
        $this->postJson("/api/v1/admin/payments/{$b}/approve", ['amount' => '650'])->assertStatus(409);

        foreach ([$a, $b] as $id) {
            $this->assertSame('submitted', Payment::query()->findOrFail($id)->status->value);
        }
        $this->assertSame(0, Receipt::query()->count());
        $this->assertSame(0, ActivationCode::query()->count());
    }

    public function test_unverified_users_cannot_use_purchase_routes(): void
    {
        $this->createSuperAdmin();
        $trainee = $this->createTrainee();
        $trainee->forceFill(['email_verified_at' => null])->save();
        $plan = $this->makePlan('trainee');

        Sanctum::actingAs($trainee);
        $this->postJson('/api/v1/payments', $this->paymentPayload($plan))->assertForbidden();
        $this->getJson('/api/v1/payments')->assertForbidden();
        $this->getJson('/api/v1/receipts')->assertForbidden();
        $this->getJson('/api/v1/discounts')->assertForbidden();
        $this->postJson('/api/v1/activation-codes/redeem', ['code' => 'x'])->assertForbidden();
        $this->assertSame(0, Payment::query()->count());
    }

    public function test_database_errors_do_not_leak_bindings(): void
    {
        $this->createSuperAdmin();
        $trainee = $this->createTrainee();
        $plan = $this->makePlan('trainee');

        Payment::creating(function (): void {
            throw new QueryException('sqlite', 'insert into payments (payer_identifier) values (?)', ['01055554444'], new \Exception('boom'));
        });

        Sanctum::actingAs($trainee);
        $this->withoutExceptionHandling();
        try {
            $this->postJson('/api/v1/payments', $this->paymentPayload($plan, ['payer_identifier' => '01055554444']));
            $this->fail('Expected an exception.');
        } catch (RuntimeException $e) {
            $this->assertSame('The payment could not be saved.', $e->getMessage());
            $this->assertNotInstanceOf(QueryException::class, $e);
            $this->assertStringNotContainsString('01055554444', $e->getMessage());
        }
    }

    public function test_other_trainees_code_and_discount_stay_untouched(): void
    {
        $admin = $this->createSuperAdmin();
        $a = $this->createTrainee();
        $b = $this->createTrainee();
        $plan = $this->makePlan('trainee');
        $plain = $this->submitAndApprove($admin, $a, $plan)->assertOk()->json('data.activation_code.code');
        $discount = $this->createDiscount($admin, $a);

        Sanctum::actingAs($b);
        $this->postJson('/api/v1/activation-codes/redeem', ['code' => $plain])
            ->assertStatus(422)->assertJsonPath('errors.code.0', ActivationCodeService::INVALID_MESSAGE);
        $code = ActivationCode::query()->firstOrFail();
        $this->assertNull($code->redeemed_at);
        $this->assertSame(0, Subscription::query()->where('user_id', $b->id)->count());

        $plan2 = $this->makePlan('trainee', ['name' => 'Other']);
        $this->submitPayment($b, $plan2, ['discount_id' => $discount->id])->assertStatus(422)->assertJsonValidationErrors('discount_id');

        // The rightful owner can still redeem.
        Sanctum::actingAs($a);
        $this->postJson('/api/v1/activation-codes/redeem', ['code' => $plain])->assertCreated();
    }

    public function test_approve_after_reject_and_reject_after_approve_conflict(): void
    {
        $admin = $this->createSuperAdmin();
        $plan = $this->makePlan('trainee');
        $rejected = $this->submitPayment($this->createTrainee(), $plan)->assertCreated()->json('data.id');
        $approved = $this->submitPayment($this->createTrainee(), $plan)->assertCreated()->json('data.id');

        Sanctum::actingAs($admin);
        $this->postJson("/api/v1/admin/payments/{$rejected}/reject", ['reason' => 'No transfer found'])->assertOk();
        $this->postJson("/api/v1/admin/payments/{$rejected}/approve", ['amount' => '650'])->assertStatus(409);
        $this->postJson("/api/v1/admin/payments/{$approved}/approve", ['amount' => '650'])->assertOk();
        $this->postJson("/api/v1/admin/payments/{$approved}/reject", ['reason' => 'Changed my mind'])->assertStatus(409);

        $this->assertSame(1, Receipt::query()->count());
    }
}
