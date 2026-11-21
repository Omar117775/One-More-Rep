<?php

namespace Tests\Feature;

use App\Enums\Enums\DiscountType;
use App\Models\ActivationCode;
use App\Models\Payment;
use App\Models\Role;
use App\Models\ServiceEntitlement;
use App\Models\Subscription;
use App\Models\User;
use App\Models\WorkoutSet;
use App\Services\Auth\RegistrationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesActivationData;
use Tests\Concerns\CreatesPayments;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;

/** Regression tests for the activation security review (all Low findings). */
class ActivationReviewFixesTest extends FeatureTestCase
{
    use CreatesActivationData;
    use CreatesPayments;
    use CreatesTrainingData;
    use CreatesUsers;

    protected bool $autoSubscribe = false;

    private function registration(array $overrides = []): array
    {
        return array_merge([
            'name' => 'New Trainee', 'email' => 'fresh@example.com', 'password' => 'Password123!', 'password_confirmation' => 'Password123!',
            'accept_terms' => true,
        ], $overrides);
    }

    public function test_failed_registrations_do_not_use_up_the_per_email_budget(): void
    {
        config(['activation.register.per_ip_per_hour' => 99, 'activation.register.per_email_per_day' => 2]);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/register', $this->registration(['password' => 'weak', 'password_confirmation' => 'weak']))->assertStatus(422);
            $this->postJson('/api/v1/auth/register', $this->registration(['accept_terms' => false]))->assertStatus(422);
        }

        $this->assertSame(0, RateLimiter::attempts(RegistrationService::emailLimitKey('fresh@example.com')));
        $this->postJson('/api/v1/auth/register', $this->registration())->assertCreated();
        $this->assertSame(1, RateLimiter::attempts(RegistrationService::emailLimitKey('fresh@example.com')));
    }

    public function test_successful_registrations_are_counted_per_email_and_block_at_the_budget(): void
    {
        config(['activation.register.per_ip_per_hour' => 99, 'activation.register.per_email_per_day' => 2]);
        $key = RegistrationService::emailLimitKey('fresh@example.com');
        RateLimiter::hit($key, 86400);
        RateLimiter::hit($key, 86400);

        $this->postJson('/api/v1/auth/register', $this->registration())->assertStatus(429);
        $this->assertSame(0, User::query()->count());
        // Another address is unaffected.
        $this->postJson('/api/v1/auth/register', $this->registration(['email' => 'other@example.com']))->assertCreated();
    }

    public function test_disabled_unactivated_trainee_gets_account_disabled_not_activation_required(): void
    {
        $trainee = $this->unactivatedTrainee(['is_active' => false]);
        Sanctum::actingAs($trainee);

        $this->getJson('/api/v1/trainee/sessions')->assertStatus(403)->assertJsonPath('code', 'account_disabled');
        $this->getJson('/api/v1/profile')->assertStatus(403)->assertJsonPath('code', 'account_disabled');
        $this->getJson('/api/v1/ai/conversations')->assertStatus(403)->assertJsonPath('code', 'account_disabled');
    }

    public function test_unverified_email_has_a_stable_error_code_on_redeem(): void
    {
        $trainee = $this->unactivatedTrainee(['email_verified_at' => null]);

        $this->redeemCode($trainee, 'OMR-0000-0000-0000-0000-0000-0000-00')->assertStatus(403)
            ->assertJsonPath('code', 'email_unverified')
            ->assertJsonPath('message', 'Your email address is not verified.');

        // The same code on another verified-only route.
        $this->getJson('/api/v1/trainee/sessions')->assertStatus(403)->assertJsonPath('code', 'email_unverified');
    }

    public function test_verify_link_is_refused_after_sixty_minutes(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'late@example.com']);
        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), ['id' => $user->id, 'hash' => sha1($user->email)]);

        $this->travel(61)->minutes();
        $this->getJson($url)->assertForbidden();
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_only_super_admins_can_issue_codes_or_set_coach_prices_on_api_and_web(): void
    {
        $trainee = $this->unactivatedTrainee();
        $plan = $this->makePlan('trainee');
        $service = $this->servicePlan();
        $coach = $this->createCoach();
        $multiRole = $this->createCoach();
        $multiRole->roles()->attach(Role::firstOrCreate(['name' => 'trainee'])->id);

        $codeBody = ['user_id' => $trainee->id, 'expires_in_days' => 7, 'note' => 'x y z', 'items' => [['type' => 'platform', 'plan_id' => $plan->id]]];
        $priceBody = ['plan_id' => $service->id, 'coach_id' => $coach->id, 'price_minor' => 100];

        foreach ([$coach, $this->createTrainee(), $multiRole] as $actor) {
            Sanctum::actingAs($actor);
            $this->postJson('/api/v1/admin/activation-codes', $codeBody)->assertStatus(403);
            $this->postJson('/api/v1/admin/coach-plan-prices', $priceBody)->assertStatus(403);

            $this->actingAs($actor, 'web');
            $this->post('/admin/activation-codes', $codeBody)->assertStatus(403);
            $this->post('/admin/coach-prices', ['plan_id' => $service->id, 'coach_id' => $coach->id, 'price' => '1.00'])->assertStatus(403);
        }

        $this->assertSame(0, ActivationCode::query()->count());
        $this->assertSame(0, DB::table('coach_plan_prices')->count());
    }

    public function test_multi_item_code_with_an_ended_second_relationship_delivers_nothing(): void
    {
        $admin = $this->createSuperAdmin();
        $trainee = $this->unactivatedTrainee();
        $first = $this->liveRelationship($this->createCoach(), $trainee);
        $second = $this->liveRelationship($this->createCoach(), $trainee);
        $workout = $this->servicePlan('workout');
        $nutrition = $this->servicePlan('nutrition');

        Sanctum::actingAs($trainee);
        $requestId = $this->postJson('/api/v1/activation/requests', [])->json('data.pending_request.id');
        $plain = $this->issueAdminCode($admin, $trainee, [
            ['type' => 'service', 'plan_id' => $workout->id, 'relationship_id' => $first->id],
            ['type' => 'service', 'plan_id' => $nutrition->id, 'relationship_id' => $second->id],
        ], ['activation_request_id' => $requestId])->assertCreated()->json('data.code');

        $second->forceFill(['status' => 'ended', 'ended_at' => now()])->save();

        $this->redeemCode($trainee, $plain)->assertStatus(422);

        $this->assertSame(0, ServiceEntitlement::query()->count());
        $this->assertSame(0, Subscription::query()->count());
        $this->assertSame(0, DB::table('activation_code_items')->whereNotNull('redeemed_at')->count());
        $this->assertNull(ActivationCode::query()->firstOrFail()->redeemed_at);
        $this->assertNull($trainee->fresh()->activated_at);
        $this->assertSame('pending', DB::table('activation_requests')->where('id', $requestId)->value('status'));
    }

    public function test_free_coach_price_with_a_discount_never_goes_negative_and_still_needs_approval(): void
    {
        $admin = $this->createSuperAdmin();
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $relationship = $this->liveRelationship($coach, $trainee);
        $plan = $this->servicePlan('workout', ['price_minor' => 50000]);

        Sanctum::actingAs($admin);
        $this->postJson('/api/v1/admin/coach-plan-prices', ['plan_id' => $plan->id, 'coach_id' => $coach->id, 'price_minor' => 0])->assertCreated();

        foreach ([['amount_minor' => 5000], ['type' => DiscountType::PERCENT, 'percent_bp' => 5000]] as $attrs) {
            $discount = $this->createDiscount($admin, $trainee, $attrs);
            $response = $this->submitPayment($trainee, $plan, ['relationship_id' => $relationship->id, 'discount_id' => $discount->id])->assertCreated();
            $response->assertJsonPath('data.price_minor', 0)->assertJsonPath('data.final_minor', 0)->assertJsonPath('data.status', 'submitted');
            $this->assertGreaterThanOrEqual(0, $response->json('data.discount_minor'));
            $this->assertSame('submitted', Payment::query()->latest('id')->firstOrFail()->status->value);
            // No entitlement before an admin approves.
            $this->assertSame(0, ServiceEntitlement::query()->where('relationship_id', $relationship->id)->where('source', 'payment_approval')->count());
            Payment::query()->latest('id')->update(['status' => 'rejected', 'reviewed_by' => $admin->id, 'reviewed_at' => now(), 'rejection_reason' => 'test cleanup']);
        }
    }

    public function test_trainee_id_of_a_set_always_comes_from_its_session(): void
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $other = $this->createTrainee();
        $this->linkCoach($coach, $trainee);
        $program = $this->makeProgram($coach);
        $assignment = $this->makeAssignment($coach, $trainee, $program);
        $session = $this->makeSession($trainee, $assignment);

        $set = new WorkoutSet;
        $set->forceFill([
            'workout_session_id' => $session->id, 'exercise_id' => $program->days->first()->exercises->first()->exercise_id, 'set_number' => 7,
            'metric_type' => 'weight_reps', 'weight_kg' => 10, 'reps' => 5, 'is_completed' => true, 'trainee_id' => $other->id,
        ])->save();

        $this->assertSame($trainee->id, $set->fresh()->trainee_id);
        $this->assertNotContains('trainee_id', (new WorkoutSet)->getFillable());
    }

    public function test_session_writes_are_rate_limited_per_user(): void
    {
        $trainee = $this->createTrainee();
        $this->giveSubscription($trainee, 'active', null, 30);
        Sanctum::actingAs($trainee);

        $statuses = [];
        for ($i = 0; $i < 32; $i++) {
            $statuses[] = $this->postJson('/api/v1/trainee/sessions', [])->status();
        }

        $this->assertSame(422, $statuses[0]);
        $this->assertSame(429, $statuses[31]);
        // Reads are not throttled by it.
        $this->assertNotSame(429, $this->getJson('/api/v1/trainee/sessions')->status());
    }
}
