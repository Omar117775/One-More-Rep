<?php

namespace Tests\Feature;

use App\Enums\Enums\CoachService;
use App\Models\ActivationCode;
use App\Models\AuditLog;
use App\Models\Payment;
use App\Models\Role;
use App\Models\ServiceEntitlement;
use App\Models\User;
use App\Services\Coaching\CoachServiceAccess;
use App\Services\Payments\DiscountService;
use App\Services\Payments\ReceiptService;
use App\Services\Relationships\RelationshipService;
use App\Support\RequestMemo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesPayments;
use Tests\Concerns\CreatesSubscriptions;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;

/** Security review round for P2-B. */
class P2BReviewTest extends FeatureTestCase
{
    use CreatesPayments;
    use CreatesSubscriptions;
    use CreatesTrainingData;
    use CreatesUsers;

    private function addRole(User $user, string $role): User
    {
        $user->roles()->syncWithoutDetaching([Role::firstOrCreate(['name' => $role])->id]);

        return $user->fresh(['roles']);
    }

    private function amount($plan): string
    {
        return number_format($plan->price_minor / 100, 2, '.', '');
    }

    // ---- reference conflicts: approved payments and auto-rejection -------------------------------

    public function test_a_late_duplicate_of_an_approved_payment_cannot_be_approved_even_with_confirmation(): void
    {
        $admin = $this->createSuperAdmin();
        $plan = $this->makePlan('trainee');
        $first = $this->createTrainee();
        $second = $this->createTrainee();

        $firstId = $this->submitAndApprove($admin, $first, $plan, ['transaction_reference' => 'REAL-TRANSFER-1'])->assertOk()->json('data.payment.id');
        $lateId = $this->submitPayment($second, $plan, ['transaction_reference' => 'real transfer 1'])->assertCreated()->json('data.id');

        Sanctum::actingAs($admin);
        $this->getJson("/api/v1/admin/payments/{$lateId}")
            ->assertJsonPath('data.reference_conflict', true)
            ->assertJsonPath('data.reference_conflict_approved_payment_id', $firstId);

        $this->postJson("/api/v1/admin/payments/{$lateId}/approve", [
            'amount' => $this->amount($plan), 'confirm_conflict' => true, 'conflict_reason' => 'I checked',
        ])->assertStatus(409)->assertJsonPath('code', 'reference_already_approved');

        $this->assertSame('submitted', Payment::query()->findOrFail($lateId)->status->value);
    }

    public function test_a_confirmed_approval_rejects_the_siblings_and_releases_their_discounts(): void
    {
        $admin = $this->createSuperAdmin();
        $plan = $this->makePlan('trainee');
        $winner = $this->createTrainee();
        $loser = $this->createTrainee();
        $discount = $this->createDiscount($admin, $loser, ['amount_minor' => 5000]);

        $winnerId = $this->submitPayment($winner, $plan, ['transaction_reference' => 'SHARED-REF-9'])->assertCreated()->json('data.id');
        $loserId = $this->submitPayment($loser, $plan, ['transaction_reference' => 'shared ref 9', 'discount_id' => $discount->id, 'amount' => number_format(($plan->price_minor - 5000) / 100, 2, '.', '')])->assertCreated()->json('data.id');

        $this->assertFalse(app(DiscountService::class)->availableFor($loser)->whereKey($discount->id)->exists(), 'reserved by the submitted payment');

        Sanctum::actingAs($admin);
        $this->postJson("/api/v1/admin/payments/{$winnerId}/approve", [
            'amount' => $this->amount($plan), 'confirm_conflict' => true, 'conflict_reason' => 'Payer phone verified', 'confirmed_payer_contact' => '01012345678',
        ])->assertOk();

        $rejected = Payment::query()->findOrFail($loserId);
        $this->assertSame('rejected', $rejected->status->value);
        $this->assertSame("Reference conflict resolved in favour of payment #{$winnerId}", $rejected->rejection_reason);
        $this->assertTrue(app(DiscountService::class)->availableFor($loser)->whereKey($discount->id)->exists(), 'reservation released');

        $this->assertTrue(AuditLog::query()->where('action', 'payment.rejected')->where('entity_id', $loserId)->exists());
        $approval = AuditLog::query()->where('action', 'payment.approved')->where('entity_id', $winnerId)->firstOrFail();
        $this->assertSame([$loserId], $approval->metadata['auto_rejected_payment_ids']);
        $this->assertSame('01012345678', $approval->metadata['confirmed_payer_contact']);
    }

    public function test_prefix_references_are_not_conflicts(): void
    {
        $admin = $this->createSuperAdmin();
        $plan = $this->makePlan('trainee');
        $a = $this->createTrainee();
        $b = $this->createTrainee();

        $this->submitPayment($a, $plan, ['transaction_reference' => 'ABC-123'])->assertCreated();
        $id = $this->submitPayment($b, $plan, ['transaction_reference' => 'ABC-1234'])->assertCreated()->json('data.id');

        Sanctum::actingAs($admin);
        $this->getJson("/api/v1/admin/payments/{$id}")->assertJsonPath('data.reference_conflict', false);
    }

    // ---- redeem after refund ---------------------------------------------------------------------

    public function test_redeeming_a_code_whose_receipt_was_voided_fails_generically(): void
    {
        $admin = $this->createSuperAdmin();
        $trainee = $this->createTrainee();
        $plan = $this->makePlan('trainee');
        $response = $this->submitAndApprove($admin, $trainee, $plan)->assertOk();
        $plain = $response->json('data.activation_code.code');
        $paymentId = $response->json('data.payment.id');

        app(ReceiptService::class)->void($admin, Payment::query()->findOrFail($paymentId)->receipt, 'refunded');

        Sanctum::actingAs($trainee);
        $this->postJson('/api/v1/activation-codes/redeem', ['code' => $plain])
            ->assertStatus(422)->assertJsonValidationErrors('code');

        $this->assertNull(ActivationCode::query()->where('payment_id', $paymentId)->firstOrFail()->redeemed_at);
        $this->assertTrue(AuditLog::query()->where('action', 'activation_code.redeem_failed')->exists());
    }

    // ---- login limiter counts failures only --------------------------------------------------------

    public function test_successful_logins_do_not_count_towards_the_account_limit(): void
    {
        $this->createTrainee(['email' => 'legit@example.com']);

        for ($i = 1; $i <= 25; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.2.0.{$i}"])
                ->postJson('/api/v1/auth/login', ['email' => 'legit@example.com', 'password' => 'Password123'])->assertOk();
        }

        for ($i = 1; $i <= 20; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.3.0.{$i}"])
                ->postJson('/api/v1/auth/login', ['email' => 'legit@example.com', 'password' => 'wrong-password'])->assertStatus(422);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.4.0.1'])
            ->postJson('/api/v1/auth/login', ['email' => 'legit@example.com', 'password' => 'Password123'])->assertStatus(429);
    }

    // ---- extend endpoint ---------------------------------------------------------------------------

    private function extendFixture(array $services = ['workout'], int $days = 10): array
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $relationship = $this->linkCoach($coach, $trainee, 'active', 'primary', []);
        $this->grantServices($relationship, $services, now()->addDays($days));

        return [$coach, $trainee, $relationship, ServiceEntitlement::query()->where('relationship_id', $relationship->id)->firstOrFail()];
    }

    public function test_extend_is_admin_only_and_refuses_self_dealing_admins(): void
    {
        $admin = $this->createSuperAdmin();
        [$coach, $trainee, $relationship, $entitlement] = $this->extendFixture();
        $url = "/api/v1/admin/relationship-services/{$entitlement->id}/extend";
        $payload = ['ends_at' => now()->addDays(40)->toIso8601String(), 'reason' => 'goodwill'];

        Sanctum::actingAs($coach);
        $this->postJson($url, $payload)->assertForbidden();
        Sanctum::actingAs($trainee);
        $this->postJson($url, $payload)->assertForbidden();

        $adminCoach = $this->addRole($coach, 'super_admin');
        Sanctum::actingAs($adminCoach);
        $this->postJson($url, $payload)->assertForbidden();

        $adminTrainee = $this->addRole($trainee, 'super_admin');
        Sanctum::actingAs($adminTrainee);
        $this->postJson($url, $payload)->assertForbidden();

        Sanctum::actingAs($admin);
        $this->postJson($url, $payload)->assertOk();
    }

    public function test_extend_refuses_revoked_entitlements_ended_relationships_and_overlaps(): void
    {
        $admin = $this->createSuperAdmin();
        [, , $relationship, $entitlement] = $this->extendFixture();
        $url = "/api/v1/admin/relationship-services/{$entitlement->id}/extend";
        $payload = ['ends_at' => now()->addDays(20)->toIso8601String(), 'reason' => 'goodwill'];
        Sanctum::actingAs($admin);

        // Overlap with a later entitlement of the same service.
        (new ServiceEntitlement)->forceFill([
            'relationship_id' => $relationship->id, 'service' => 'workout', 'starts_at' => now()->addDays(15), 'ends_at' => now()->addDays(25),
            'source' => 'admin_grant', 'granted_by' => $admin->id, 'grant_reason' => 'later period',
        ])->save();
        $this->postJson($url, $payload)->assertStatus(422);
        $this->assertTrue($entitlement->fresh()->ends_at->lessThan(now()->addDays(11)));

        // Revoked.
        app(RelationshipService::class)->revokeService($admin, $entitlement->fresh(), 'revoked for test');
        $this->postJson($url, ['ends_at' => now()->addDays(12)->toIso8601String(), 'reason' => 'x y z'])->assertStatus(422);

        // Ended relationship.
        [, , $otherRelationship, $other] = $this->extendFixture();
        app(RelationshipService::class)->end($admin, $otherRelationship);
        $this->postJson("/api/v1/admin/relationship-services/{$other->id}/extend", $payload)->assertStatus(422);
    }

    public function test_extend_followed_by_an_access_check_in_the_same_request_sees_the_new_value(): void
    {
        $admin = $this->createSuperAdmin();
        [$coach, $trainee, , $entitlement] = $this->extendFixture(['workout'], 0);
        $entitlement->forceFill(['ends_at' => now()->addMinute()])->save();

        $request = Request::create('/probe');
        app()->instance('request', $request);
        RequestMemo::activate($request);
        $access = app(CoachServiceAccess::class);

        $this->travelTo(now()->addMinutes(2));
        $this->assertFalse($access->allows($coach, $trainee, CoachService::WORKOUT), 'entitlement lapsed');

        app(RelationshipService::class)->extendService($admin, $entitlement->fresh(), now()->addHour(), 'renewal');

        $this->assertTrue($access->allows($coach, $trainee, CoachService::WORKOUT), 'memo flushed by the write');
        RequestMemo::deactivate($request);
    }

    public function test_extend_requires_a_reason_in_the_service(): void
    {
        $admin = $this->createSuperAdmin();
        [, , , $entitlement] = $this->extendFixture();

        $this->expectException(ValidationException::class);
        app(RelationshipService::class)->extendService($admin, $entitlement, now()->addDays(30), null);
    }

    // ---- request memo -------------------------------------------------------------------------------

    public function test_memo_follows_revoke_and_grant_within_one_request_and_is_off_in_console(): void
    {
        $admin = $this->createSuperAdmin();
        [$coach, $trainee, $relationship, $entitlement] = $this->extendFixture(['workout'], 30);
        $access = app(CoachServiceAccess::class);
        $service = app(RelationshipService::class);

        $request = Request::create('/probe');
        app()->instance('request', $request);
        RequestMemo::activate($request);

        $this->assertTrue($access->allows($coach, $trainee, CoachService::WORKOUT));
        $service->revokeService($admin, $entitlement, 'revoking in test');
        $this->assertFalse($access->allows($coach, $trainee, CoachService::WORKOUT));
        $service->grantService($admin, $relationship, CoachService::WORKOUT, null, null, 'granting again');
        $this->assertTrue($access->allows($coach, $trainee, CoachService::WORKOUT));
        RequestMemo::deactivate($request);

        // Not activated (console, queue, direct calls): every check hits the database.
        $queries = 0;
        DB::listen(function () use (&$queries): void {
            $queries++;
        });
        $access->allows($coach, $trainee, CoachService::WORKOUT);
        $access->allows($coach, $trainee, CoachService::WORKOUT);
        $this->assertSame(2, $queries);
    }

    public function test_flush_after_write_clears_the_prefixed_keys(): void
    {
        $request = Request::create('/probe');
        app()->instance('request', $request);
        RequestMemo::activate($request);

        RequestMemo::remember('sub:probe', fn () => 'stale');
        RequestMemo::flushAfterWrite('sub:');

        $this->assertSame('fresh', RequestMemo::remember('sub:probe', fn () => 'fresh'));
        RequestMemo::deactivate($request);
    }
}
