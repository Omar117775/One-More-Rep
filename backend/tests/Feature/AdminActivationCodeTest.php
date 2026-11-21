<?php

namespace Tests\Feature;

use App\Models\ActivationCode;
use App\Models\ActivationRequest;
use App\Models\AuditLog;
use App\Models\CoachTraineeRelationship;
use App\Models\ServiceEntitlement;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Payments\ActivationCodeService;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesActivationData;
use Tests\Concerns\CreatesPayments;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;

/** Admin-issued, user-bound, multi-item activation codes and their atomic redemption. */
class AdminActivationCodeTest extends FeatureTestCase
{
    use CreatesActivationData;
    use CreatesPayments;
    use CreatesTrainingData;
    use CreatesUsers;

    protected bool $autoSubscribe = false;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->createSuperAdmin();
    }

    /** @return array{0: User, 1: CoachTraineeRelationship} */
    private function traineeWithCoach(): array
    {
        $trainee = $this->unactivatedTrainee();
        $coach = $this->createCoach();

        return [$trainee, $this->liveRelationship($coach, $trainee)];
    }

    public function test_platform_and_service_items_are_delivered_and_the_account_is_activated(): void
    {
        [$trainee, $relationship] = $this->traineeWithCoach();
        $platform = $this->makePlan('trainee', ['name' => 'Gold month', 'price_minor' => 70000]);
        $service = $this->servicePlan('workout', ['name' => 'Workout coaching', 'price_minor' => 40000]);

        Sanctum::actingAs($trainee);
        $requestId = $this->postJson('/api/v1/activation/requests', [])->assertCreated()->json('data.pending_request.id');

        $issued = $this->issueAdminCode($this->admin, $trainee, [
            ['type' => 'platform', 'plan_id' => $platform->id],
            ['type' => 'service', 'plan_id' => $service->id, 'relationship_id' => $relationship->id],
        ], ['activation_request_id' => $requestId])->assertCreated();

        $plain = $issued->json('data.code');
        $this->assertMatchesRegularExpression('/^OMR-/', $plain);
        $issued->assertJsonPath('data.source', 'admin_issue')->assertJsonCount(2, 'data.items')->assertJsonPath('data.items.1.price_minor', 40000);
        $this->assertSame('no-store', explode(',', $issued->headers->get('Cache-Control'))[0] === 'no-store' ? 'no-store' : $issued->headers->get('Cache-Control'));

        $response = $this->redeemCode($trainee, $plain)->assertCreated()
            ->assertJsonPath('data.type', 'admin_code')
            ->assertJsonPath('activation.status', 'active')
            ->assertJsonCount(2, 'data.items')
            ->assertJsonCount(1, 'data.entitlements');
        $this->assertNotNull($response->json('data.subscription.id'));

        $fresh = $trainee->fresh();
        $this->assertSame('code', $fresh->activation_source->value);
        $this->assertSame(1, Subscription::query()->where('user_id', $trainee->id)->count());
        $subscription = Subscription::query()->where('user_id', $trainee->id)->firstOrFail();
        $this->assertSame('Gold month', $subscription->plan_name);
        $this->assertSame('admin_grant', $subscription->source->value);
        $this->assertSame($this->admin->id, $subscription->granted_by);
        $this->assertSame(1, ServiceEntitlement::query()->where('relationship_id', $relationship->id)->count());

        $request = ActivationRequest::query()->findOrFail($requestId);
        $this->assertSame('fulfilled', $request->status->value);
        $this->assertNotNull($request->fulfilled_code_id);

        // Audit rows carry ids only, never the code or its hash.
        $dump = json_encode(AuditLog::query()->get()->toArray());
        $this->assertStringNotContainsString($plain, $dump);
        $this->assertStringNotContainsString(ActivationCode::query()->value('code_hash'), $dump);
        $this->assertTrue(AuditLog::query()->where('action', 'activation_code.redeemed')->exists());
    }

    public function test_service_only_code_activates_but_grants_no_platform_write_access(): void
    {
        [$trainee, $relationship] = $this->traineeWithCoach();
        $service = $this->servicePlan('nutrition');
        $plain = $this->issueAdminCode($this->admin, $trainee, [['type' => 'service', 'plan_id' => $service->id, 'relationship_id' => $relationship->id]])->assertCreated()->json('data.code');

        $this->redeemCode($trainee, $plain)->assertCreated()->assertJsonPath('data.subscription', null);

        $this->assertNotNull($trainee->fresh()->activated_at);
        $this->assertSame(0, Subscription::query()->where('user_id', $trainee->id)->count());
        // Activated, so reads pass; but writes still need the platform subscription.
        Sanctum::actingAs($trainee->fresh()); // a real request loads the user again
        $this->getJson('/api/v1/trainee/sessions')->assertOk();
        $this->postJson('/api/v1/trainee/progress', [])->assertStatus(403)->assertJsonPath('code', 'subscription_expired');
    }

    public function test_prices_and_privileged_fields_cannot_be_supplied_and_only_admins_issue(): void
    {
        [$trainee] = $this->traineeWithCoach();
        $platform = $this->makePlan('trainee');

        $this->issueAdminCode($this->admin, $trainee, [['type' => 'platform', 'plan_id' => $platform->id, 'price_minor' => 1]])->assertStatus(422);
        $this->issueAdminCode($this->admin, $trainee, [['type' => 'platform', 'plan_id' => $platform->id]], ['price_minor' => 1])->assertStatus(422);
        $this->issueAdminCode($this->admin, $trainee, [['type' => 'platform', 'plan_id' => $platform->id]], ['expires_in_days' => 91])->assertStatus(422);
        $this->issueAdminCode($this->admin, $trainee, [['type' => 'platform', 'plan_id' => $platform->id]], ['expires_in_days' => 0])->assertStatus(422);
        $this->issueAdminCode($this->admin, $trainee, [['type' => 'platform', 'plan_id' => $platform->id]], ['note' => ''])->assertStatus(422);
        $this->issueAdminCode($this->admin, $trainee, [])->assertStatus(422);

        $this->issueAdminCode($this->createCoach(), $trainee, [['type' => 'platform', 'plan_id' => $platform->id]])->assertStatus(403);
        $this->issueAdminCode($trainee, $trainee, [['type' => 'platform', 'plan_id' => $platform->id]])->assertStatus(403);
        $this->assertSame(0, ActivationCode::query()->count());
    }

    public function test_item_validation_rejects_foreign_relationships_coach_plans_and_duplicates(): void
    {
        [$trainee, $relationship] = $this->traineeWithCoach();
        [, $otherRelationship] = $this->traineeWithCoach();
        $platform = $this->makePlan('trainee');
        $coachPlan = $this->makePlan('coach');
        $service = $this->servicePlan('workout');

        $bad = [
            [['type' => 'platform', 'plan_id' => $coachPlan->id]],
            [['type' => 'platform', 'plan_id' => $service->id]],
            [['type' => 'service', 'plan_id' => $platform->id, 'relationship_id' => $relationship->id]],
            [['type' => 'service', 'plan_id' => $service->id, 'relationship_id' => $otherRelationship->id]],
            [['type' => 'service', 'plan_id' => $service->id]],
            [['type' => 'platform', 'plan_id' => $platform->id], ['type' => 'platform', 'plan_id' => $platform->id]],
            [['type' => 'service', 'plan_id' => $service->id, 'relationship_id' => $relationship->id], ['type' => 'service', 'plan_id' => $service->id, 'relationship_id' => $relationship->id]],
        ];

        foreach ($bad as $items) {
            $this->issueAdminCode($this->admin, $trainee, $items)->assertStatus(422);
        }

        // A coach is not a valid code owner.
        $this->issueAdminCode($this->admin, $this->createCoach(), [['type' => 'platform', 'plan_id' => $platform->id]])->assertStatus(422);
        $this->assertSame(0, ActivationCode::query()->count());
    }

    public function test_code_is_bound_to_one_user_single_use_and_replay_fails(): void
    {
        [$trainee] = $this->traineeWithCoach();
        $other = $this->unactivatedTrainee();
        $platform = $this->makePlan('trainee');
        $plain = $this->issueAdminCode($this->admin, $trainee, [['type' => 'platform', 'plan_id' => $platform->id]])->assertCreated()->json('data.code');

        // Another user gets the same generic failure as an unknown code, and stays unactivated.
        $generic = $this->redeemCode($other, 'OMR-0000-0000-0000-0000-0000-0000-00')->assertStatus(422)->json();
        $this->assertEquals($generic, $this->redeemCode($other, $plain)->assertStatus(422)->json());
        $this->assertNull($other->fresh()->activated_at);

        $this->redeemCode($trainee, $plain)->assertCreated();
        $this->assertEquals($generic, $this->redeemCode($trainee, $plain)->assertStatus(422)->json());
        $this->assertSame(1, Subscription::query()->where('user_id', $trainee->id)->count());
    }

    public function test_expired_and_revoked_codes_fail_generically(): void
    {
        [$trainee] = $this->traineeWithCoach();
        $platform = $this->makePlan('trainee');

        $expired = $this->issueAdminCode($this->admin, $trainee, [['type' => 'platform', 'plan_id' => $platform->id]])->assertCreated();
        ActivationCode::query()->whereKey($expired->json('data.id'))->update(['expires_at' => now()->subMinute()]);
        $this->redeemCode($trainee, $expired->json('data.code'))->assertStatus(422);

        $revoked = $this->issueAdminCode($this->admin, $trainee, [['type' => 'platform', 'plan_id' => $platform->id]])->assertCreated();
        Sanctum::actingAs($this->admin);
        $this->postJson('/api/v1/admin/activation-codes/'.$revoked->json('data.id').'/revoke', ['reason' => 'Wrong person'])->assertOk();
        $this->redeemCode($trainee, $revoked->json('data.code'))->assertStatus(422);

        $this->assertNull($trainee->fresh()->activated_at);
        $this->assertSame(0, Subscription::query()->count());

        // An admin code cannot be "reissued" (it is replaced by issuing a new one).
        Sanctum::actingAs($this->admin);
        $this->postJson('/api/v1/admin/activation-codes/'.$expired->json('data.id').'/reissue', ['reason' => 'again'])->assertStatus(422);
    }

    public function test_a_failing_item_rolls_back_the_whole_redemption(): void
    {
        [$trainee, $relationship] = $this->traineeWithCoach();
        $platform = $this->makePlan('trainee');
        $service = $this->servicePlan('workout');
        $plain = $this->issueAdminCode($this->admin, $trainee, [
            ['type' => 'platform', 'plan_id' => $platform->id],
            ['type' => 'service', 'plan_id' => $service->id, 'relationship_id' => $relationship->id],
        ])->assertCreated()->json('data.code');

        // The relationship ends after issue: the service item cannot be delivered.
        $relationship->forceFill(['status' => 'ended', 'ended_at' => now()])->save();

        $this->redeemCode($trainee, $plain)->assertStatus(422)->assertJsonPath('errors.code.0', ActivationCodeService::INVALID_MESSAGE);

        $this->assertSame(0, Subscription::query()->count(), 'the platform item must be rolled back');
        $this->assertSame(0, ServiceEntitlement::query()->count());
        $this->assertNull($trainee->fresh()->activated_at);
        $code = ActivationCode::query()->firstOrFail();
        $this->assertNull($code->redeemed_at);
        $this->assertSame(0, DB::table('activation_code_items')->whereNotNull('redeemed_at')->count());
    }

    public function test_failed_attempts_lock_the_user_out_even_with_the_right_code(): void
    {
        [$trainee] = $this->traineeWithCoach();
        $platform = $this->makePlan('trainee');
        $plain = $this->issueAdminCode($this->admin, $trainee, [['type' => 'platform', 'plan_id' => $platform->id]])->assertCreated()->json('data.code');
        $this->withoutMiddleware(ThrottleRequests::class);

        for ($i = 0; $i < 10; $i++) {
            $this->redeemCode($trainee, 'OMR-1111-1111-1111-1111-1111-1111-11')->assertStatus(422);
        }

        $this->redeemCode($trainee, $plain)->assertStatus(429);
        $this->assertNull($trainee->fresh()->activated_at);
    }

    public function test_redemption_needs_a_verified_email(): void
    {
        $trainee = $this->unactivatedTrainee(['email_verified_at' => null]);
        $platform = $this->makePlan('trainee');
        $plain = $this->issueAdminCode($this->admin, $trainee, [['type' => 'platform', 'plan_id' => $platform->id]])->assertCreated()->json('data.code');

        // The `verified` middleware answers before the service; the activation REQUEST still works.
        $this->redeemCode($trainee, $plain)->assertStatus(403);
        Sanctum::actingAs($trainee);
        $this->postJson('/api/v1/activation/requests', [])->assertCreated();
    }

    public function test_only_one_live_code_per_request_and_a_foreign_request_is_refused(): void
    {
        [$trainee] = $this->traineeWithCoach();
        $other = $this->unactivatedTrainee();
        $platform = $this->makePlan('trainee');
        Sanctum::actingAs($trainee);
        $requestId = $this->postJson('/api/v1/activation/requests', [])->json('data.pending_request.id');

        $items = [['type' => 'platform', 'plan_id' => $platform->id]];
        $this->issueAdminCode($this->admin, $other, $items, ['activation_request_id' => $requestId])->assertStatus(422);
        $this->issueAdminCode($this->admin, $trainee, $items, ['activation_request_id' => $requestId])->assertCreated();
        $this->issueAdminCode($this->admin, $trainee, $items, ['activation_request_id' => $requestId])->assertStatus(422);

        // The pending request cannot be canceled while a live code exists for it.
        Sanctum::actingAs($this->admin);
        $this->postJson("/api/v1/admin/activation-requests/{$requestId}/cancel", ['reason' => 'x y z'])->assertStatus(422);
    }

    public function test_admin_listing_filters_by_source_and_shows_items_without_secrets(): void
    {
        [$trainee] = $this->traineeWithCoach();
        $platform = $this->makePlan('trainee');
        $this->issueAdminCode($this->admin, $trainee, [['type' => 'platform', 'plan_id' => $platform->id]])->assertCreated();

        Sanctum::actingAs($this->admin);
        $list = $this->getJson('/api/v1/admin/activation-codes?source=admin_issue')->assertOk()->assertJsonCount(1, 'data');
        $this->assertArrayNotHasKey('code', $list->json('data.0'));
        $this->assertArrayNotHasKey('code_hash', $list->json('data.0'));
        $this->getJson('/api/v1/admin/activation-codes?source=payment')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_web_admin_pages_render_and_issue_a_code_once(): void
    {
        [$trainee] = $this->traineeWithCoach();
        $platform = $this->makePlan('trainee', ['name' => 'Web plan']);
        $this->actingAs($this->admin);

        $this->get('/admin/activation-codes')->assertOk()->assertSee('Issue an activation code');
        $this->get('/admin/activation-requests')->assertOk();
        $this->get('/admin/coach-prices')->assertOk();
        $this->get("/admin/users/{$trainee->id}/activation")->assertOk();

        $response = $this->post('/admin/activation-codes', [
            'user_id' => $trainee->id,
            'expires_in_days' => 7,
            'note' => 'Verified by phone call',
            'items' => [['type' => 'platform', 'plan_id' => $platform->id], ['type' => 'service', 'relationship_id' => '', 'plan_id' => '']],
        ])->assertOk()->assertSee('Activation code (shown once)');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertSame(1, ActivationCode::query()->count());
    }
}
