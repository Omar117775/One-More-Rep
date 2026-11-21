<?php

namespace Tests\Feature;

use App\Exceptions\ApiException;
use App\Models\ActivationCode;
use App\Models\AuditLog;
use App\Models\CoachTraineeRelationship;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Account\AccountDeletionService;
use App\Services\Auth\LoginService;
use App\Services\Payments\ActivationCodeService;
use App\Services\Payments\PaymentService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\AssertionFailedError;
use Tests\Concerns\CreatesFoods;
use Tests\Concerns\CreatesPayments;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;
use Tests\Concerns\PopulatesUserData;

/** Security-review follow-ups for account deletion: timing, shared lockout, retained PII list, row-lock guards, audit ids. */
class AccountDeletionHardeningTest extends FeatureTestCase
{
    use CreatesFoods;
    use CreatesPayments;
    use CreatesTrainingData;
    use CreatesUsers;
    use PopulatesUserData;

    public function test_unknown_email_costs_one_check_and_never_a_make(): void
    {
        Hash::shouldReceive('make')->never();
        Hash::shouldReceive('check')->once()->with('Whatever123', LoginService::DUMMY_HASH)->andReturn(false);

        $this->assertNull(app(LoginService::class)->attempt('nobody@example.com', 'Whatever123'));
    }

    public function test_web_unknown_email_costs_one_check_and_never_a_make(): void
    {
        Hash::shouldReceive('make')->never();
        Hash::shouldReceive('check')->once()->with('Whatever123', LoginService::DUMMY_HASH)->andReturn(false);

        $this->post('/account/delete', ['email' => 'nobody@example.com', 'password' => 'Whatever123', 'confirm' => '1'])->assertSessionHasErrors('account');
    }

    public function test_wrong_api_passwords_feed_the_shared_lockout(): void
    {
        $trainee = $this->createTrainee(['email' => 'lock@example.com']);
        Auth::forgetGuards();
        Sanctum::actingAs($trainee);

        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/api/v1/auth/account/delete', ['password' => 'WrongPassword1', 'confirm' => true])->assertStatus(422);
        }

        // Recorded as failed attempts (audited with the channel), not only throttled.
        $this->assertSame(3, AuditLog::query()->where('action', 'auth.login_failed')->count());
        $this->assertSame('api_account_deletion', AuditLog::query()->where('action', 'auth.login_failed')->first()->metadata['channel']);

        // Reach the shared per-account budget: even the CORRECT password is now refused with 429 and nothing is deleted.
        for ($i = 0; $i < LoginService::MAX_FAILED_PER_ACCOUNT; $i++) {
            app(LoginService::class)->recordFailure('lock@example.com', $trainee, 'api');
        }
        RateLimiter::clear('account-deletion');

        $this->postJson('/api/v1/auth/account/delete', ['password' => 'Password123', 'confirm' => true])->assertStatus(429);
        $this->assertNull($trainee->fresh()->account_deleted_at);

        // The same budget locks the login endpoint too (shared, per account).
        $this->postJson('/api/v1/auth/login', ['email' => 'lock@example.com', 'password' => 'Password123'])->assertStatus(429);
    }

    public function test_exactly_the_documented_pii_columns_are_retained(): void
    {
        $admin = $this->createSuperAdmin();
        $coach = $this->createCoach();
        $trainee = $this->createTrainee(['email' => 'retained@example.com', 'name' => 'Retained Person']);
        $data = $this->populateTrainee($trainee, $coach);
        $plan = $this->makePlan('trainee', ['created_by' => $admin->id]);
        $this->submitAndApprove($admin, $trainee, $plan, ['payer_identifier' => '01099998888'])->assertOk();
        DB::table('payments')->where('user_id', $trainee->id)->update(['evidence_path' => 'evidence/test-proof.png']);
        DB::table('workout_set_revisions')->insert([
            'original_set_id' => $data['setA']->id, 'workout_session_id' => $data['sessionA']->id, 'trainee_id' => $trainee->id,
            'exercise_id' => $data['exercise']->id, 'edit_batch_id' => (string) Str::uuid(), 'change_type' => 'added', 'before' => null,
            'after' => json_encode(['reps' => 1]), 'reason' => 'free text reason', 'changed_by' => $trainee->id, 'changed_at' => now(),
        ]);

        Auth::forgetGuards();
        Sanctum::actingAs($trainee);
        $this->postJson('/api/v1/auth/account/delete', ['password' => 'Password123', 'confirm' => true])->assertOk();

        // Retained on purpose (D-R11): exactly these columns.
        $receipt = DB::table('receipts')->where('user_id', $trainee->id)->first();
        $this->assertSame('Retained Person', $receipt->customer_name);
        $this->assertSame('retained@example.com', $receipt->customer_email);
        $payment = DB::table('payments')->where('user_id', $trainee->id)->first();
        $this->assertSame('01099998888', $payment->payer_identifier);
        $this->assertSame('evidence/test-proof.png', $payment->evidence_path);
        $this->assertSame(['free text reason'], DB::table('workout_set_revisions')->where('trainee_id', $trainee->id)->whereNotNull('reason')->pluck('reason')->all());

        // Everything else naming the person is gone from the account row and the profile tables.
        $user = DB::table('users')->where('id', $trainee->id)->first();
        $this->assertSame('Deleted user', $user->name);
        $this->assertStringEndsWith('@deleted.invalid', $user->email);
        $this->assertSame(0, DB::table('trainee_profiles')->where('user_id', $trainee->id)->count());
        $this->assertSame(0, DB::table('password_reset_tokens')->where('email', 'retained@example.com')->count());
    }

    public function test_payment_submit_for_a_just_deleted_user_is_rejected(): void
    {
        $admin = $this->createSuperAdmin();
        $trainee = $this->createTrainee();
        $plan = $this->makePlan('trainee', ['created_by' => $admin->id]);
        $stale = User::query()->findOrFail($trainee->id); // loaded before the deletion, like an in-flight request

        app(AccountDeletionService::class)->delete($trainee, 'self_app');

        try {
            app(PaymentService::class)->submit($stale, $this->paymentPayload($plan));
            $this->fail('A deleted account must not submit a payment.');
        } catch (ApiException $e) {
            $this->assertSame(403, $e->getStatusCode());
            $this->assertSame('account_disabled', $e->errorCode);
        }

        $this->assertSame(0, DB::table('payments')->where('user_id', $trainee->id)->count());
    }

    public function test_code_redemption_for_a_just_deleted_user_is_rejected(): void
    {
        $admin = $this->createSuperAdmin();
        $trainee = $this->createTrainee();
        $plan = $this->makePlan('trainee', ['price_minor' => 65000]);
        $plain = $this->submitAndApprove($admin, $trainee, $plan)->assertOk()->json('data.activation_code.code');
        $subscriptions = Subscription::query()->where('user_id', $trainee->id)->count();
        $stale = User::query()->findOrFail($trainee->id);

        app(AccountDeletionService::class)->delete($trainee, 'self_app');

        try {
            app(ActivationCodeService::class)->redeem($stale, $plain);
            $this->fail('A deleted account must not redeem a code.');
        } catch (AssertionFailedError $e) {
            throw $e;
        } catch (\Throwable) {
            // Rejected (generic failure).
        }

        $this->assertSame($subscriptions, Subscription::query()->where('user_id', $trainee->id)->count());
        $this->assertNull(ActivationCode::query()->latest('id')->firstOrFail()->redeemed_at);
    }

    public function test_audit_entry_lists_the_cancelled_pending_relationship_ids(): void
    {
        $coach = $this->createCoach();
        $other = $this->createCoach();
        $trainee = $this->createTrainee();
        $first = CoachTraineeRelationship::create(['coach_id' => $coach->id, 'trainee_id' => $trainee->id, 'relationship_type' => 'primary', 'status' => 'pending']);
        $second = CoachTraineeRelationship::create(['coach_id' => $other->id, 'trainee_id' => $trainee->id, 'relationship_type' => 'secondary', 'status' => 'pending']);

        app(AccountDeletionService::class)->delete($trainee, 'self_app');

        $log = AuditLog::query()->where('action', 'account.deleted')->firstOrFail();
        $this->assertEqualsCanonicalizing([$first->id, $second->id], $log->metadata['cancelled_pending_relationship_ids']);
        $this->assertSame(['cancelled'], DB::table('coach_trainee_relationships')->whereIn('id', [$first->id, $second->id])->pluck('status')->unique()->values()->all());
    }

    public function test_no_pending_relationships_gives_an_empty_id_list(): void
    {
        $trainee = $this->createTrainee();

        app(AccountDeletionService::class)->delete($trainee, 'self_app');

        $this->assertSame([], AuditLog::query()->where('action', 'account.deleted')->firstOrFail()->metadata['cancelled_pending_relationship_ids']);
    }

    public function test_super_admin_cannot_delete_themselves_through_the_api_or_the_web_route(): void
    {
        $admin = $this->createSuperAdmin();

        Sanctum::actingAs($admin);
        $this->postJson("/api/v1/admin/users/{$admin->id}/delete", ['reason' => 'delete myself'])->assertForbidden();

        Auth::forgetGuards();
        Auth::shouldUse('web');
        $this->actingAs($admin)->post("/admin/users/{$admin->id}/delete", ['reason' => 'delete myself', 'confirm' => '1'])->assertForbidden();

        $this->assertNull($admin->fresh()->account_deleted_at);
        $this->assertTrue($admin->fresh()->is_active);
    }
}
