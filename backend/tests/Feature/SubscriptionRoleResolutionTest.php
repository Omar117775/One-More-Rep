<?php

namespace Tests\Feature;

use App\Enums\Enums\SubscriptionAccountResolution;
use App\Enums\Enums\SubscriptionAccountType;
use App\Enums\Enums\SubscriptionSource;
use App\Models\ActivationCode;
use App\Models\AuditLog;
use App\Models\Payment;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Payments\PaymentService;
use App\Services\Subscriptions\SubscriptionAccountTypeResolver;
use App\Services\Subscriptions\SubscriptionService;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesPayments;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;

/**
 * Multi-role policy: one fail-closed resolver (SubscriptionAccountTypeResolver). Coach+trainee is
 * AMBIGUOUS everywhere; it is never silently resolved to either type.
 */
class SubscriptionRoleResolutionTest extends FeatureTestCase
{
    use CreatesPayments;
    use CreatesTrainingData;
    use CreatesUsers;

    protected bool $autoSubscribe = false;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-11-04 12:00:00', 'UTC'));
        $this->admin = $this->createSuperAdmin();
    }

    private function addRole(User $user, string $role): User
    {
        $user->roles()->attach(Role::firstOrCreate(['name' => $role])->id);

        return $user->fresh(['roles']);
    }

    private function ambiguous(): User
    {
        return $this->addRole($this->createCoach(), 'trainee');
    }

    private function roleless(): User
    {
        return User::factory()->create()->fresh(['roles']);
    }

    private function resolver(): SubscriptionAccountTypeResolver
    {
        return app(SubscriptionAccountTypeResolver::class);
    }

    public function test_resolver_matrix_is_explicit_and_fail_closed(): void
    {
        $this->assertSame(SubscriptionAccountResolution::SUPER_ADMIN, $this->resolver()->resolve($this->admin));
        $this->assertSame(SubscriptionAccountResolution::COACH, $this->resolver()->resolve($this->createCoach()));
        $this->assertSame(SubscriptionAccountResolution::TRAINEE, $this->resolver()->resolve($this->createTrainee()));
        $this->assertSame(SubscriptionAccountResolution::AMBIGUOUS, $this->resolver()->resolve($this->ambiguous()));
        $this->assertSame(SubscriptionAccountResolution::NONE, $this->resolver()->resolve($this->roleless()));

        $this->assertSame(SubscriptionAccountType::COACH, $this->resolver()->accountTypeFor($this->createCoach()));
        $this->assertSame(SubscriptionAccountType::TRAINEE, $this->resolver()->accountTypeFor($this->createTrainee()));
        $this->assertNull($this->resolver()->accountTypeFor($this->ambiguous()));
        $this->assertNull($this->resolver()->accountTypeFor($this->admin));
        $this->assertNull($this->resolver()->accountTypeFor($this->roleless()));

        // super_admin combined with coach and/or trainee is fail-closed too; only a pure super_admin is exempt.
        foreach (['createCoach', 'createTrainee'] as $factory) {
            $combo = $this->addRole($this->$factory(), 'super_admin');
            $this->assertSame(SubscriptionAccountResolution::AMBIGUOUS, $this->resolver()->resolve($combo));
            $this->assertNull($this->resolver()->accountTypeFor($combo));
        }
    }

    public function test_has_access_never_applies_to_an_ambiguous_account_even_with_subscription_rows(): void
    {
        $user = $this->ambiguous();
        $this->giveSubscription($user, 'active', null, 3650);
        $service = app(SubscriptionService::class);

        $this->assertFalse($service->hasAccess($user, SubscriptionAccountType::COACH));
        $this->assertFalse($service->hasAccess($user, SubscriptionAccountType::TRAINEE));
        $this->assertFalse($service->hasAccess($this->roleless(), SubscriptionAccountType::TRAINEE));
        $this->assertTrue($service->hasAccess($this->admin, SubscriptionAccountType::COACH), 'super admin needs no subscription');
        $this->assertFalse($service->hasAccess($this->createCoach(), SubscriptionAccountType::TRAINEE), 'type must match the role');
    }

    public function test_self_endpoints_return_409_for_ambiguous_accounts(): void
    {
        Sanctum::actingAs($this->ambiguous());

        foreach (['/api/v1/subscription', '/api/v1/subscription-plans'] as $uri) {
            $this->getJson($uri)->assertStatus(409)->assertJsonPath('code', 'account_type_ambiguous');
        }
    }

    public function test_self_endpoints_still_resolve_single_roles_and_refuse_others(): void
    {
        Sanctum::actingAs($this->createCoach());
        $this->getJson('/api/v1/subscription')->assertOk()->assertJsonPath('data.account_type', 'coach');

        Sanctum::actingAs($this->createTrainee());
        $this->getJson('/api/v1/subscription')->assertOk()->assertJsonPath('data.account_type', 'trainee');

        Sanctum::actingAs($this->admin);
        $this->getJson('/api/v1/subscription')->assertForbidden();
        $this->getJson('/api/v1/subscription-plans')->assertForbidden();

        Sanctum::actingAs($this->roleless());
        $this->getJson('/api/v1/subscription')->assertForbidden();
    }

    public function test_middleware_returns_403_account_type_ambiguous_on_both_protected_families(): void
    {
        $user = $this->ambiguous();
        // A subscription row must not unlock anything for an ambiguous account.
        $this->giveSubscription($user, 'active', null, 3650);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/coach/programs', [])->assertForbidden()->assertJsonPath('code', 'account_type_ambiguous');
        $this->postJson('/api/v1/trainee/sessions', [])->assertForbidden()->assertJsonPath('code', 'account_type_ambiguous');
    }

    public function test_middleware_web_redirects_ambiguous_accounts_with_a_flash(): void
    {
        $this->actingAs($this->ambiguous())
            ->post('/coach/exercise-requests', [])
            ->assertRedirect()
            ->assertSessionHas('error', SubscriptionAccountTypeResolver::AMBIGUOUS_MESSAGE);
    }

    public function test_ambiguity_check_is_skipped_only_when_enforcement_is_disabled_by_config(): void
    {
        config(['subscriptions.enforce' => false]);
        Sanctum::actingAs($this->ambiguous());

        $response = $this->postJson('/api/v1/coach/programs', []);
        $this->assertNotSame('account_type_ambiguous', $response->json('code'));
        $this->assertSame(422, $response->status());
    }

    public function test_middleware_keeps_the_expired_code_for_a_single_role_without_access(): void
    {
        Sanctum::actingAs($this->createCoach());
        $this->postJson('/api/v1/coach/programs', [])->assertForbidden()->assertJsonPath('code', 'subscription_expired');
    }

    public function test_admin_grant_refuses_ambiguous_super_admin_roleless_and_mismatched_targets(): void
    {
        $coachPlan = $this->makePlan('coach', ['created_by' => $this->admin->id]);
        $traineePlan = $this->makePlan('trainee', ['created_by' => $this->admin->id]);
        Sanctum::actingAs($this->admin);

        $ambiguous = $this->ambiguous();
        foreach ([$coachPlan, $traineePlan] as $plan) {
            $this->postJson("/api/v1/admin/users/{$ambiguous->id}/subscriptions", ['plan_id' => $plan->id, 'reason' => 'Test grant'])
                ->assertStatus(422)->assertJsonValidationErrors('user');
        }

        $this->postJson("/api/v1/admin/users/{$this->admin->id}/subscriptions", ['plan_id' => $coachPlan->id, 'reason' => 'Test grant'])
            ->assertStatus(422)->assertJsonValidationErrors('plan_id');

        $none = $this->roleless();
        $this->postJson("/api/v1/admin/users/{$none->id}/subscriptions", ['plan_id' => $coachPlan->id, 'reason' => 'Test grant'])
            ->assertStatus(422)->assertJsonValidationErrors('plan_id');

        $coach = $this->createCoach();
        $this->postJson("/api/v1/admin/users/{$coach->id}/subscriptions", ['plan_id' => $traineePlan->id, 'reason' => 'Test grant'])
            ->assertStatus(422)->assertJsonValidationErrors('plan_id');

        $this->assertSame(0, Subscription::count());
    }

    public function test_admin_web_grant_refuses_ambiguous_accounts(): void
    {
        $plan = $this->makePlan('coach', ['created_by' => $this->admin->id]);
        $user = $this->ambiguous();

        $this->actingAs($this->admin)
            ->post("/admin/users/{$user->id}/subscriptions", ['plan_id' => $plan->id, 'reason' => 'Test grant'])
            ->assertSessionHasErrors('user');

        $this->assertSame(0, Subscription::count());
    }

    public function test_admin_user_page_warns_on_ambiguous_accounts_and_offers_no_grant_form(): void
    {
        $this->makePlan('coach', ['created_by' => $this->admin->id]);
        $user = $this->ambiguous();

        $this->actingAs($this->admin)->get("/admin/users/{$user->id}")
            ->assertOk()
            ->assertSee('Ambiguous account')
            ->assertDontSee('Grant subscription');

        $this->actingAs($this->admin)->get('/admin/users/'.$this->createCoach()->id)
            ->assertOk()
            ->assertDontSee('Ambiguous account')
            ->assertSee('Grant subscription');
    }

    public function test_payment_submission_is_refused_for_ambiguous_accounts(): void
    {
        $plan = $this->makePlan('coach', ['created_by' => $this->admin->id]);

        $user = $this->ambiguous();
        $this->submitPayment($user, $plan)->assertForbidden();
        $this->submitPayment($this->admin, $plan)->assertForbidden();
        $this->assertSame(0, Payment::count());

        // The service refuses too (defence in depth if a caller skips the policy).
        $this->expectException(ValidationException::class);
        app(PaymentService::class)->submit($user, $this->paymentPayload($plan));
    }

    public function test_payment_approval_refuses_a_payer_who_became_ambiguous_and_stays_submitted(): void
    {
        $plan = $this->makePlan('coach', ['price_minor' => 65000, 'created_by' => $this->admin->id]);
        $coach = $this->createCoach();
        $payment = $this->submitPayment($coach, $plan)->assertCreated()->json('data');
        $this->addRole($coach, 'trainee');

        Sanctum::actingAs($this->admin);
        $this->postJson("/api/v1/admin/payments/{$payment['id']}/approve", ['amount' => '650.00'])->assertStatus(409);

        $this->assertSame('submitted', Payment::findOrFail($payment['id'])->status->value);
        $this->assertSame(0, Subscription::count());
    }

    public function test_payment_approval_still_creates_the_subscription_for_a_single_role_coach(): void
    {
        $plan = $this->makePlan('coach', ['price_minor' => 65000, 'created_by' => $this->admin->id]);
        $coach = $this->createCoach();

        $this->submitAndApprove($this->admin, $coach, $plan)->assertOk();

        $sub = Subscription::query()->where('user_id', $coach->id)->sole();
        $this->assertSame(SubscriptionAccountType::COACH, $sub->account_type);
        $this->assertSame(SubscriptionSource::PAYMENT_APPROVAL, $sub->source);
    }

    public function test_activation_code_redeem_is_refused_for_an_ambiguous_account_with_the_generic_error(): void
    {
        $trainee = $this->createTrainee();
        $plan = $this->makePlan('trainee', ['price_minor' => 65000, 'created_by' => $this->admin->id]);
        $plain = $this->submitAndApprove($this->admin, $trainee, $plan)->assertOk()->json('data.activation_code.code');
        $this->addRole($trainee, 'coach');

        Sanctum::actingAs($trainee->fresh());
        $this->postJson('/api/v1/activation-codes/redeem', ['code' => $plain])
            ->assertStatus(422)->assertJsonValidationErrors('code');

        $this->assertSame(0, Subscription::count());
        $this->assertNull(ActivationCode::query()->firstOrFail()->redeemed_at, 'code stays unredeemed');
    }

    public function test_create_from_payment_refuses_an_account_type_that_does_not_match_the_role(): void
    {
        $coach = $this->createCoach();
        $plan = $this->makePlan('coach', ['created_by' => $this->admin->id]);
        $payment = Payment::findOrFail($this->submitPayment($coach, $plan)->assertCreated()->json('data.id'));

        $this->addRole($coach, 'trainee');
        $this->expectException(ValidationException::class);
        app(SubscriptionService::class)->createFromPayment($payment, SubscriptionSource::PAYMENT_APPROVAL);
    }

    public function test_admin_created_accounts_always_have_exactly_one_role(): void
    {
        Notification::fake();
        Sanctum::actingAs($this->admin);

        foreach (['coach', 'trainee'] as $role) {
            $email = "new-{$role}@example.com";
            $this->postJson('/api/v1/admin/users', [
                'name' => 'New Person', 'email' => $email, 'email_confirmation' => $email, 'role' => $role,
            ])->assertCreated();

            $user = User::where('email', $email)->firstOrFail();
            $this->assertSame([$role], $user->roles->pluck('name')->all());
            Notification::assertSentTo($user, ResetPassword::class);
        }
    }

    public function test_admin_create_rejects_multi_role_or_role_smuggling(): void
    {
        Notification::fake();
        Sanctum::actingAs($this->admin);
        $base = ['name' => 'New Person', 'email' => 'both@example.com', 'email_confirmation' => 'both@example.com'];

        $this->postJson('/api/v1/admin/users', $base + ['role' => 'coach', 'roles' => ['coach', 'trainee']])->assertStatus(422);
        $this->postJson('/api/v1/admin/users', $base + ['role' => ['coach', 'trainee']])->assertStatus(422);
        $this->postJson('/api/v1/admin/users', $base + ['role' => 'coach,trainee'])->assertStatus(422);
        $this->postJson('/api/v1/admin/users', $base + ['role' => 'super_admin'])->assertStatus(422);

        $this->assertNull(User::where('email', 'both@example.com')->first());
    }

    public function test_super_admin_combined_with_a_subscription_role_is_ambiguous_and_has_no_access(): void
    {
        $service = app(SubscriptionService::class);

        foreach (['createCoach', 'createTrainee'] as $factory) {
            $combo = $this->addRole($this->$factory(), 'super_admin');
            $this->giveSubscription($combo, 'active', null, 3650);

            $this->assertFalse($service->hasAccess($combo, SubscriptionAccountType::COACH));
            $this->assertFalse($service->hasAccess($combo, SubscriptionAccountType::TRAINEE));

            Sanctum::actingAs($combo);
            $this->getJson('/api/v1/subscription')->assertStatus(409)->assertJsonPath('code', 'account_type_ambiguous');

            $plan = $this->makePlan($combo->isCoach() ? 'coach' : 'trainee', ['created_by' => $this->admin->id]);
            Sanctum::actingAs($this->admin);
            $this->postJson("/api/v1/admin/users/{$combo->id}/subscriptions", ['plan_id' => $plan->id, 'reason' => 'Test grant'])
                ->assertStatus(422)->assertJsonValidationErrors('user');
        }

        $this->assertTrue($service->hasAccess($this->admin, SubscriptionAccountType::COACH), 'pure super admin stays exempt');
    }

    public function test_super_admin_coach_cannot_reach_an_unassigned_trainee_via_coach_api_or_web(): void
    {
        $combo = $this->addRole($this->createCoach(), 'super_admin');
        $mine = $this->createTrainee();
        $unassigned = $this->createTrainee();
        $this->linkCoach($combo, $mine);
        Sanctum::actingAs($combo);

        foreach (['', '/progress', '/workouts', '/cardio', '/analytics', '/personal-records', '/schedule?from=2026-11-01&to=2026-11-30'] as $suffix) {
            $response = $this->getJson("/api/v1/coach/trainees/{$unassigned->id}{$suffix}");
            $suffix === '' ? $response->assertNotFound() : $response->assertForbidden();
        }

        $this->postJson("/api/v1/coach/trainees/{$unassigned->id}/schedule/generate", [])->assertForbidden();

        $this->actingAs($combo)->get("/coach/trainees/{$unassigned->id}")->assertNotFound();
    }

    public function test_the_access_trainee_gate_keeps_the_assignment_check_for_coaches(): void
    {
        $coach = $this->createCoach();
        $mine = $this->createTrainee();
        $other = $this->createTrainee();
        $this->linkCoach($coach, $mine);
        Sanctum::actingAs($coach);

        $this->getJson("/api/v1/coach/trainees/{$mine->id}")->assertOk();
        $this->getJson("/api/v1/coach/trainees/{$other->id}")->assertNotFound();

        $this->assertTrue(Gate::forUser($this->admin)->allows('access-trainee', $mine), 'pure super admin shortcut unchanged');
        $combo = $this->addRole($this->createCoach(), 'super_admin');
        $this->assertFalse(Gate::forUser($combo)->allows('access-trainee', $mine));
    }

    public function test_super_admin_trainee_sees_only_own_data_and_no_coach_routes(): void
    {
        $combo = $this->addRole($this->createTrainee(), 'super_admin');
        $other = $this->createTrainee();
        Sanctum::actingAs($combo);

        $this->getJson("/api/v1/coach/trainees/{$other->id}")->assertForbidden();
        $this->assertFalse(Gate::forUser($combo)->allows('access-trainee', $other));
        $this->postJson('/api/v1/trainee/cardio', [])->assertForbidden()->assertJsonPath('code', 'account_type_ambiguous');
    }

    public function test_admin_user_page_warns_for_super_admin_combinations(): void
    {
        foreach (['createCoach', 'createTrainee'] as $factory) {
            $combo = $this->addRole($this->$factory(), 'super_admin');

            $this->actingAs($this->admin)->get("/admin/users/{$combo->id}")
                ->assertOk()->assertSee('Ambiguous account')->assertDontSee('Grant subscription');
        }

        $this->actingAs($this->admin)->get("/admin/users/{$this->admin->id}")->assertOk()->assertDontSee('Ambiguous account');
    }

    public function test_discounts_are_refused_for_ambiguous_and_super_admin_combination_accounts(): void
    {
        Sanctum::actingAs($this->admin);
        $targets = [
            $this->ambiguous(),
            $this->addRole($this->createTrainee(), 'super_admin'),
            $this->addRole($this->createTrainee(), 'coach'),
        ];

        foreach ($targets as $target) {
            $this->postJson('/api/v1/admin/discounts', ['trainee_id' => $target->id, 'type' => 'fixed', 'amount' => '10.00'])
                ->assertStatus(422)->assertJsonValidationErrors('trainee_id');
        }

        $ok = $this->createTrainee();
        $this->postJson('/api/v1/admin/discounts', ['trainee_id' => $ok->id, 'type' => 'fixed', 'amount' => '10.00'])->assertCreated();
    }

    public function test_web_payment_approval_refuses_an_ambiguous_payer_and_the_payment_stays_submitted(): void
    {
        $plan = $this->makePlan('coach', ['price_minor' => 65000, 'created_by' => $this->admin->id]);
        $coach = $this->createCoach();
        $paymentId = $this->submitPayment($coach, $plan)->assertCreated()->json('data.id');
        $this->addRole($coach, 'trainee');

        $this->actingAs($this->admin)->post("/admin/payments/{$paymentId}/approve", ['amount' => '650.00'])
            ->assertRedirect("/admin/payments/{$paymentId}")
            ->assertSessionHas('error');

        $this->assertSame('submitted', Payment::findOrFail($paymentId)->status->value);
        $this->assertSame(0, Subscription::count());
    }

    public function test_redeem_fails_generically_with_audit_and_rollback_when_the_role_changes_mid_transaction(): void
    {
        $trainee = $this->createTrainee();
        $plan = $this->makePlan('trainee', ['price_minor' => 65000, 'created_by' => $this->admin->id]);
        $plain = $this->submitAndApprove($this->admin, $trainee, $plan)->assertOk()->json('data.activation_code.code');

        // After the code row is locked (claimed) and before createFromPayment, the account gains a role.
        $fired = false;
        DB::listen(function ($query) use (&$fired, $trainee): void {
            if (! $fired && str_starts_with(strtolower($query->sql), 'select * from "activation_codes"')) {
                $fired = true;
                $trainee->roles()->attach(Role::firstOrCreate(['name' => 'coach'])->id);
            }
        });

        Sanctum::actingAs($trainee->fresh());
        $this->postJson('/api/v1/activation-codes/redeem', ['code' => $plain])
            ->assertStatus(422)->assertJsonValidationErrors('code');

        $this->assertTrue($fired);
        $this->assertSame(0, Subscription::count());
        $this->assertNull(ActivationCode::query()->firstOrFail()->redeemed_at, 'claim rolled back');
        $this->assertTrue(AuditLog::where('action', 'activation_code.redeem_failed')->exists());
        $this->assertFalse(AuditLog::where('action', 'activation_code.redeemed')->exists());
    }
}
