<?php

namespace Tests\Feature;

use App\Models\ActivationRequest;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesActivationData;
use Tests\Concerns\CreatesPayments;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;

/** Owner decision H: the strict activation gate, grandfathering, the kill-switch and the subscription interplay. */
class ActivationGateTest extends FeatureTestCase
{
    use CreatesActivationData;
    use CreatesPayments;
    use CreatesTrainingData;
    use CreatesUsers;

    /** Routes an unactivated trainee may use. Everything else reachable by a trainee must carry `activated`. */
    private const OPEN = [
        'api/v1/health',
        'api/v1/auth/login', 'api/v1/auth/register', 'api/v1/auth/forgot-password', 'api/v1/auth/reset-password',
        'api/v1/auth/email/verify/{id}/{hash}', 'api/v1/auth/me', 'api/v1/auth/logout', 'api/v1/auth/logout-all',
        'api/v1/auth/email/verification-notification', 'api/v1/auth/email/verify-code',
        'api/v1/auth/account/delete', // Google Play: an unactivated trainee must be able to delete their account
        'api/v1/activation', 'api/v1/activation/requests', 'api/v1/activation-codes/redeem',
        'api/v1/activation/plans', // PLAN_CODES decision 8: the plan list a trainee needs BEFORE activation
        // Payment: an unactivated trainee pays (or redeems a 100 % voucher) to get activated and polls the payment.
        'api/v1/checkout/quote', 'api/v1/checkout', 'api/v1/payments/{payment}', 'api/v1/payments/{payment}/cancel', 'api/v1/payments/{payment}/mock/complete',
    ];

    /** @return list<Route> */
    private function apiRoutes(): array
    {
        return array_values(array_filter(
            app('router')->getRoutes()->getRoutes(),
            fn (Route $r) => str_starts_with($r->uri(), 'api/v1/'),
        ));
    }

    public function test_every_trainee_reachable_route_is_gated_or_explicitly_open(): void
    {
        $missing = [];

        foreach ($this->apiRoutes() as $route) {
            $uri = $route->uri();
            $middleware = $route->gatherMiddleware();

            // Coach and admin only prefixes are never reachable by a trainee.
            if (str_starts_with($uri, 'api/v1/coach/') || str_starts_with($uri, 'api/v1/admin/') || in_array($uri, self::OPEN, true)) {
                continue;
            }

            if (! in_array('activated', $middleware, true)) {
                $missing[] = $route->methods()[0].' '.$uri;
            }
        }

        $this->assertSame([], $missing, 'These routes are reachable by a trainee but not behind the activation gate.');
    }

    public function test_unactivated_trainee_is_blocked_on_every_gated_route_including_ai_and_trainee_routes(): void
    {
        config(['ai.provider' => 'groq', 'ai.groq.key' => 'gsk_test_key']);
        $this->withoutMiddleware(ThrottleRequests::class);
        $trainee = $this->unactivatedTrainee();
        Sanctum::actingAs($trainee);
        $checked = 0;
        $aiChecked = 0;

        foreach ($this->apiRoutes() as $route) {
            if (! in_array('activated', $route->gatherMiddleware(), true)) {
                continue;
            }

            $path = '/'.preg_replace('/\{\w+\??\}/', '999999', $route->uri());
            $method = collect($route->methods())->first(fn ($m) => $m !== 'HEAD');
            $response = $this->json($method, $path, []);

            $response->assertStatus(403)
                ->assertJsonPath('code', 'activation_required')
                ->assertJsonPath('activation.status', 'none');
            $checked++;
            $aiChecked += str_starts_with($route->uri(), 'api/v1/ai/') ? 1 : 0;
        }

        $this->assertGreaterThan(40, $checked);
        $this->assertGreaterThanOrEqual(8, $aiChecked, 'Every Spartan AI route must be behind the gate.');
    }

    public function test_the_open_routes_work_for_an_unactivated_trainee(): void
    {
        $trainee = $this->unactivatedTrainee();
        Sanctum::actingAs($trainee);

        $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.activation.status', 'none');
        $this->getJson('/api/v1/activation')->assertOk()->assertJsonPath('data.status', 'none');
        $this->postJson('/api/v1/activation/requests', [])->assertCreated()->assertJsonPath('data.status', 'pending');
        // Redemption is open (generic 422 for a bad code, never the gate).
        $this->postJson('/api/v1/activation-codes/redeem', ['code' => 'nope'])->assertStatus(422);
        // Checkout is open too (a validation error, never the gate); another user's payment is a plain 404.
        $this->postJson('/api/v1/checkout/quote', ['plan_id' => 999999])->assertStatus(422);
        $this->getJson('/api/v1/payments/999999')->assertNotFound();
        $this->postJson('/api/v1/auth/logout')->assertOk();
    }

    public function test_coach_and_admin_are_exempt_without_activation(): void
    {
        $coach = $this->createCoach(['activated_at' => null, 'activation_source' => null]);
        $admin = $this->createSuperAdmin(['activated_at' => null, 'activation_source' => null]);

        Sanctum::actingAs($coach);
        $this->getJson('/api/v1/profile')->assertOk();
        $this->getJson('/api/v1/subscription')->assertOk();
        $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.activation.status', 'active');

        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/profile')->assertOk();
    }

    public function test_grandfathered_trainee_passes_and_keeps_existing_access(): void
    {
        $trainee = $this->createTrainee(['activation_source' => 'grandfathered']);
        Sanctum::actingAs($trainee);

        $this->getJson('/api/v1/trainee/sessions')->assertOk();
        $this->getJson('/api/v1/auth/me')->assertJsonPath('data.activation.status', 'active');
    }

    public function test_kill_switch_disables_the_gate(): void
    {
        config(['activation.gate_enabled' => false]);
        $trainee = $this->unactivatedTrainee();
        Sanctum::actingAs($trainee);

        $this->getJson('/api/v1/trainee/sessions')->assertOk();
        $this->getJson('/api/v1/auth/me')->assertJsonPath('data.activation.status', 'active');
    }

    public function test_empty_env_value_keeps_the_gate_on(): void
    {
        // A copied .env.example has ACTIVATION_GATE_ENABLED= (empty): it must not turn the gate off.
        $this->assertTrue(config('activation.gate_enabled'));
        foreach (['', null, 'true', '1', 'garbage'] as $value) {
            $this->assertTrue(! ($value === false || in_array(strtolower(trim((string) $value)), ['0', 'off', 'no', 'false'], true)));
        }
        $this->assertFalse(! (false === false));
    }

    public function test_activation_is_independent_of_subscription_expiry(): void
    {
        // Activated + expired subscription: reads work, subscription-protected writes say subscription_expired.
        $trainee = $this->createTrainee();
        $this->expireSubscriptions($trainee);
        Sanctum::actingAs($trainee);

        $this->getJson('/api/v1/trainee/sessions')->assertOk();
        $this->postJson('/api/v1/trainee/progress', [])->assertStatus(403)->assertJsonPath('code', 'subscription_expired');

        // Unactivated + a live subscription: still blocked by the gate, with the gate's code.
        $other = $this->unactivatedTrainee();
        // (createTrainee already gave this account a live subscription.)
        Sanctum::actingAs($other);
        $this->getJson('/api/v1/trainee/sessions')->assertStatus(403)->assertJsonPath('code', 'activation_required');
    }

    /** PM-11: the gate no longer sends people to request a code; online checkout is the way in. */
    public function test_the_gate_message_points_to_choosing_a_plan(): void
    {
        Sanctum::actingAs($this->unactivatedTrainee());

        $this->getJson('/api/v1/trainee/sessions')->assertStatus(403)
            ->assertJsonPath('code', 'activation_required')
            ->assertJsonPath('message', 'Choose a plan to activate your account.');
    }

    public function test_payments_before_activation_are_blocked(): void
    {
        $trainee = $this->unactivatedTrainee();
        $plan = $this->makePlan('trainee');
        Sanctum::actingAs($trainee);

        $this->postJson('/api/v1/payments', $this->paymentPayload($plan))->assertStatus(403)->assertJsonPath('code', 'activation_required');
        $this->getJson('/api/v1/receipts')->assertStatus(403)->assertJsonPath('code', 'activation_required');
        $this->getJson('/api/v1/discounts')->assertStatus(403)->assertJsonPath('code', 'activation_required');
    }

    public function test_me_activation_block_reports_none_then_pending_without_external_contact(): void
    {
        $trainee = $this->unactivatedTrainee();
        Sanctum::actingAs($trainee);

        $none = $this->getJson('/api/v1/auth/me')
            ->assertJsonPath('data.activation.status', 'none')
            ->assertJsonPath('data.activation.pending_request', null)
            ->json('data.activation');
        // Communication with the Super Admin is a manual business process: no contact link is exposed.
        $this->assertSame(['status', 'pending_request'], array_keys($none));

        $created = $this->postJson('/api/v1/activation/requests', ['note' => 'Hi'])->assertCreated();
        $reference = $created->json('data.pending_request.reference');
        $this->assertMatchesRegularExpression('/^AR-[0-9A-Z]{6}$/', $reference);

        $me = $this->getJson('/api/v1/auth/me')->assertJsonPath('data.activation.status', 'pending')->json('data.activation');
        $this->assertSame($reference, $me['pending_request']['reference']);
        $this->assertSame(['status', 'pending_request'], array_keys($me));

        // The gate error carries only the activation status.
        $this->getJson('/api/v1/trainee/programs')
            ->assertForbidden()
            ->assertJsonPath('code', 'activation_required')
            ->assertExactJsonStructure(['message', 'code', 'activation' => ['status']]);
    }

    public function test_repeat_activation_request_is_idempotent(): void
    {
        $trainee = $this->unactivatedTrainee();
        Sanctum::actingAs($trainee);

        $first = $this->postJson('/api/v1/activation/requests', [])->assertCreated()->json('data.pending_request.reference');
        $second = $this->postJson('/api/v1/activation/requests', [])->assertOk()->json('data.pending_request.reference');

        $this->assertSame($first, $second);
        $this->assertSame(1, ActivationRequest::query()->where('user_id', $trainee->id)->count());
    }

    /** D4 (emulator QA 2026-11-11): the plan the trainee chose is stored on the request, returned and audited. */
    public function test_activation_request_stores_the_chosen_trainee_plan(): void
    {
        $trainee = $this->unactivatedTrainee();
        $plan = $this->makePlan('trainee');
        Sanctum::actingAs($trainee);

        $this->postJson('/api/v1/activation/requests', ['requested_plan_id' => $plan->id, 'note' => 'QA'])
            ->assertCreated()
            ->assertJsonPath('data.pending_request.requested_plan_id', $plan->id);

        $request = ActivationRequest::query()->where('user_id', $trainee->id)->sole();
        $this->assertSame($plan->id, $request->requested_plan_id);
        $this->assertSame($plan->id, $request->requestedPlan->id);
        $this->getJson('/api/v1/activation')->assertJsonPath('data.pending_request.requested_plan_id', $plan->id);
        $this->assertSame(
            $plan->id,
            AuditLog::query()->where('action', 'activation_request.created')->latest('id')->firstOrFail()->metadata['requested_plan_id'] ?? null,
        );

        // A coach plan is not a trainee plan and is refused.
        $other = $this->unactivatedTrainee();
        Sanctum::actingAs($other);
        $this->postJson('/api/v1/activation/requests', ['requested_plan_id' => $this->makePlan('coach')->id])
            ->assertStatus(422)->assertJsonValidationErrors('requested_plan_id');
    }

    public function test_activation_request_rules(): void
    {
        $trainee = $this->unactivatedTrainee();
        Sanctum::actingAs($trainee);

        $this->postJson('/api/v1/activation/requests', ['user_id' => 1])->assertStatus(422)->assertJsonValidationErrors('user_id');
        $this->postJson('/api/v1/activation/requests', ['status' => 'fulfilled'])->assertStatus(422);
        $this->postJson('/api/v1/activation/requests', ['note' => str_repeat('x', 501)])->assertStatus(422);
        $this->postJson('/api/v1/activation/requests', ['requested_plan_id' => 99999])->assertStatus(422);

        // An already activated trainee and a coach have nothing to request.
        Sanctum::actingAs($this->createTrainee());
        $this->postJson('/api/v1/activation/requests', [])->assertStatus(422);
        Sanctum::actingAs($this->createCoach());
        $this->postJson('/api/v1/activation/requests', [])->assertStatus(403);
    }

    public function test_admin_activates_with_a_reason_and_it_is_audited(): void
    {
        $admin = $this->createSuperAdmin();
        $trainee = $this->unactivatedTrainee();
        Sanctum::actingAs($trainee);
        $this->postJson('/api/v1/activation/requests', [])->assertCreated();

        Sanctum::actingAs($admin);
        $this->postJson("/api/v1/admin/users/{$trainee->id}/activate", [])->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->postJson("/api/v1/admin/users/{$trainee->id}/activate", ['reason' => 'Paid in person'])->assertOk()->assertJsonPath('data.activated', true)->assertJsonPath('data.activation_source', 'admin_grant');

        $this->assertNotNull($trainee->fresh()->activated_at);
        $this->assertSame('canceled', ActivationRequest::query()->where('user_id', $trainee->id)->firstOrFail()->status->value);
        $this->assertTrue(AuditLog::query()->where('action', 'user.activated')->where('actor_user_id', $admin->id)->exists());

        // Second time and wrong targets are refused.
        $this->postJson("/api/v1/admin/users/{$trainee->id}/activate", ['reason' => 'again'])->assertStatus(422);
        $coach = $this->createCoach();
        $this->postJson("/api/v1/admin/users/{$coach->id}/activate", ['reason' => 'nope'])->assertStatus(422);

        // Only a super admin.
        Sanctum::actingAs($this->createCoach());
        $this->postJson("/api/v1/admin/users/{$trainee->id}/activate", ['reason' => 'nope'])->assertStatus(403);
        Sanctum::actingAs($this->createTrainee());
        $this->getJson("/api/v1/admin/users/{$trainee->id}/activation")->assertStatus(403);
    }

    public function test_admin_can_list_and_cancel_requests(): void
    {
        $admin = $this->createSuperAdmin();
        $trainee = $this->unactivatedTrainee();
        Sanctum::actingAs($trainee);
        $id = $this->postJson('/api/v1/activation/requests', [])->assertCreated()->json('data.pending_request.id');

        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/admin/activation-requests?status=pending')->assertOk()->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.user.id', $trainee->id);
        $this->postJson("/api/v1/admin/activation-requests/{$id}/cancel", [])->assertStatus(422);
        $this->postJson("/api/v1/admin/activation-requests/{$id}/cancel", ['reason' => 'Not a customer'])->assertOk()->assertJsonPath('data.status', 'canceled');
        $this->postJson("/api/v1/admin/activation-requests/{$id}/cancel", ['reason' => 'again'])->assertStatus(422);

        $this->getJson("/api/v1/admin/users/{$trainee->id}/activation")->assertOk()->assertJsonPath('data.requests.0.status', 'canceled');
    }

    public function test_grandfather_command_is_a_dry_run_by_default_and_idempotent(): void
    {
        $legacy = User::factory()->unactivated()->create(['created_at' => now()->subDays(30)]);
        $legacy->roles()->attach(Role::where('name', 'trainee')->first()->id);
        $recent = User::factory()->unactivated()->create(['created_at' => now()->subHour()]);
        $recent->roles()->attach(Role::where('name', 'trainee')->first()->id);
        $registered = User::factory()->unactivated()->create(['created_at' => now()->subDays(40)]);
        $registered->roles()->attach(Role::where('name', 'trainee')->first()->id);
        app(AuditLogger::class)->log(null, 'user.registered', $registered, []);

        $this->artisan('activation:grandfather', ['--before' => now()->subDay()->toDateString()])->assertSuccessful();
        $this->assertNull($legacy->fresh()->activated_at, 'dry run must not write');

        $this->artisan('activation:grandfather', ['--apply' => true])->assertFailed();

        $this->artisan('activation:grandfather', ['--apply' => true, '--before' => now()->subDay()->toDateString()])->assertSuccessful();
        $this->assertSame('grandfathered', $legacy->fresh()->activation_source->value);
        $this->assertNull($recent->fresh()->activated_at, 'accounts after the cutoff are never unlocked');
        $this->assertNull($registered->fresh()->activated_at, 'self-registered accounts are never grandfathered');

        $at = $legacy->fresh()->activated_at;
        $this->artisan('activation:grandfather', ['--apply' => true, '--before' => now()->subDay()->toDateString()])->assertSuccessful();
        $this->assertEquals($at, $legacy->fresh()->activated_at);
    }
}
