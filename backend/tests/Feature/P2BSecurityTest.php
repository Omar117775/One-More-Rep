<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureCoachServiceAccess;
use App\Models\ActivationCode;
use App\Models\AuditLog;
use App\Models\Payment;
use App\Services\Payments\ReceiptService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use PDOException;
use Tests\Concerns\CreatesPayments;
use Tests\Concerns\CreatesSubscriptions;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;

/** P2-B security fixes: S-M2, S-L1..S-L6 and the error shape (Q-M9). */
class P2BSecurityTest extends FeatureTestCase
{
    use CreatesPayments;
    use CreatesSubscriptions;
    use CreatesTrainingData;
    use CreatesUsers;

    // ---- S-M2: per-account login limiter and failed-login audit -----------------------------

    public function test_one_account_is_limited_per_hour_across_many_ips(): void
    {
        $statuses = [];
        for ($i = 1; $i <= 21; $i++) {
            $statuses[] = $this->withServerVariables(['REMOTE_ADDR' => "10.1.0.{$i}"])
                ->postJson('/api/v1/auth/login', ['email' => 'victim@example.com', 'password' => 'wrong-password'])
                ->status();
        }

        $this->assertNotContains(429, array_slice($statuses, 0, 20));
        $this->assertSame(429, $statuses[20]);
    }

    public function test_failed_logins_are_audited_without_passwords_or_clear_unknown_emails(): void
    {
        $user = $this->createTrainee(['email' => 'known@example.com']);

        $this->postJson('/api/v1/auth/login', ['email' => 'known@example.com', 'password' => 'Wrong-Secret-1'])
            ->assertStatus(422)->assertJsonPath('code', 'validation_failed')->assertJsonValidationErrors('email');
        $this->postJson('/api/v1/auth/login', ['email' => 'nobody@example.com', 'password' => 'Wrong-Secret-2'])->assertStatus(422);

        $known = AuditLog::query()->where('action', 'auth.login_failed')->where('entity_id', $user->id)->firstOrFail();
        $this->assertSame($user->id, $known->metadata['user_id']);

        $unknown = AuditLog::query()->where('action', 'auth.login_failed')->whereNull('entity_id')->firstOrFail();
        $this->assertSame(hash_hmac('sha256', 'nobody@example.com', config('app.key')), $unknown->metadata['email_hmac']);

        $dump = json_encode(AuditLog::query()->where('action', 'auth.login_failed')->get()->toArray());
        $this->assertStringNotContainsString('Wrong-Secret', $dump);
        $this->assertStringNotContainsString('nobody@example.com', $dump);
    }

    public function test_login_and_reset_inputs_are_length_bounded(): void
    {
        $long = str_repeat('a', 256);

        $this->postJson('/api/v1/auth/login', ['email' => 'a@example.com', 'password' => $long])->assertJsonValidationErrors('password');
        $this->postJson('/api/v1/auth/forgot-password', ['email' => $long.'@example.com'])->assertJsonValidationErrors('email');
        $this->postJson('/api/v1/auth/reset-password', ['email' => 'a@example.com', 'token' => $long, 'password' => 'Password123x', 'password_confirmation' => 'Password123x'])
            ->assertJsonValidationErrors('token');
    }

    // ---- S-L1: web throttles ------------------------------------------------------------------

    public function test_web_coach_writes_carry_the_throttles(): void
    {
        $generate = Route::getRoutes()->getByName('coach.trainees.schedule.generate');
        $store = Route::getRoutes()->getByName('coach.programs.store');

        $this->assertContains('throttle:schedule-generate', $generate->gatherMiddleware());
        $this->assertContains('throttle:coach-web-writes', $generate->gatherMiddleware());
        $this->assertContains('throttle:coach-web-writes', $store->gatherMiddleware());
    }

    // ---- S-L2: program page scope -------------------------------------------------------------

    public function test_web_program_page_lists_only_live_workout_entitled_trainees(): void
    {
        $coach = $this->createCoach();
        $live = $this->createTrainee(['name' => 'Alice Entitled']);
        $former = $this->createTrainee(['name' => 'Bruno Former']);
        $noService = $this->createTrainee(['name' => 'Carla NoWorkout']);
        $this->linkCoach($coach, $live);
        $this->linkCoach($coach, $former, 'ended');
        $this->linkCoach($coach, $noService, 'active', 'primary', ['nutrition']);

        $program = $this->makeProgram($coach);
        foreach ([$live, $former, $noService] as $t) {
            $this->makeAssignment($coach, $t, $program);
        }

        $html = $this->actingAs($coach)->get("/coach/programs/{$program->id}")->assertOk()->getContent();

        $this->assertStringContainsString('Alice Entitled', $html);
        $this->assertStringNotContainsString('Bruno Former', $html);
        $this->assertStringNotContainsString('Carla NoWorkout', $html);
    }

    // ---- S-L3: existence oracle ---------------------------------------------------------------

    public function test_coach_trainee_show_is_identical_for_missing_and_unrelated_ids(): void
    {
        $coach = $this->createCoach();
        $unrelated = $this->createTrainee();
        Sanctum::actingAs($coach);

        $missing = $this->getJson('/api/v1/coach/trainees/999999');
        $other = $this->getJson("/api/v1/coach/trainees/{$unrelated->id}");

        $missing->assertNotFound();
        $other->assertNotFound();
        $this->assertSame($missing->getContent(), $other->getContent());
    }

    public function test_middleware_order_runs_auth_then_coach_service_before_binding(): void
    {
        $priority = app(Kernel::class)->getMiddlewarePriority();
        $service = array_search(EnsureCoachServiceAccess::class, $priority, true);
        $binding = array_search(SubstituteBindings::class, $priority, true);
        $auth = array_search(AuthenticatesRequests::class, $priority, true);

        $this->assertNotFalse($service);
        $this->assertNotFalse($auth);
        $this->assertLessThan($binding, $service);
        $this->assertLessThan($service, $auth);
    }

    // ---- S-L4: non-numeric ids ----------------------------------------------------------------

    public function test_non_numeric_ids_are_404_on_every_route_with_an_id_parameter(): void
    {
        $numeric = ['id', 'trainee', 'program', 'session', 'cardio', 'measurement', 'assignment', 'relationship', 'exercise', 'entry', 'coach', 'plan', 'payment', 'receipt', 'code', 'discount', 'subscription', 'exerciseRequest', 'entitlement', 'user'];
        $checked = 0;

        foreach (Route::getRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true)) {
                continue;
            }

            preg_match_all('/\{(\w+)\??\}/', $route->uri(), $matches);

            if (array_intersect($matches[1], $numeric) === []) {
                continue;
            }

            $uri = preg_replace_callback('/\{(\w+)\??\}/', fn ($m) => in_array($m[1], $numeric, true) ? 'abc' : 'x', $route->uri());

            $this->getJson('/'.$uri)->assertNotFound();
            $checked++;
        }

        $this->assertGreaterThan(25, $checked);
    }

    // ---- S-L5: voided receipts ----------------------------------------------------------------

    public function test_reissue_is_refused_for_a_voided_receipt_unless_an_override_is_audited(): void
    {
        $admin = $this->createSuperAdmin();
        $trainee = $this->createTrainee();
        $plan = $this->makePlan('trainee');
        $paymentId = $this->submitAndApprove($admin, $trainee, $plan)->assertOk()->json('data.payment.id');
        $codeId = ActivationCode::query()->where('payment_id', $paymentId)->firstOrFail()->id;

        app(ReceiptService::class)->void($admin, Payment::query()->findOrFail($paymentId)->receipt, 'refunded in cash');

        Sanctum::actingAs($admin);
        $this->postJson("/api/v1/admin/activation-codes/{$codeId}/reissue", ['reason' => 'lost the code'])
            ->assertStatus(422)->assertJsonValidationErrors('override_reason');

        $this->postJson("/api/v1/admin/activation-codes/{$codeId}/reissue", ['reason' => 'lost the code', 'override_reason' => 'Payer re-paid by transfer, verified'])
            ->assertCreated();

        $log = AuditLog::query()->where('action', 'activation_code.reissued')->firstOrFail();
        $this->assertTrue($log->metadata['receipt_voided']);
        $this->assertSame('Payer re-paid by transfer, verified', $log->metadata['override_reason']);
    }

    // ---- S-L6 / Q-M9: logging and error shape -------------------------------------------------

    public function test_query_exceptions_are_reported_without_sql_or_bindings(): void
    {
        Log::shouldReceive('error')->once()->withArgs(function (string $message, array $context): bool {
            return $message === 'Database query failed.'
                && array_keys($context) === ['exception', 'sqlstate', 'connection', 'message']
                && $context['sqlstate'] === '23505'
                && ! str_contains(json_encode($context), 'secret@example.com');
        });

        $pdo = new PDOException('duplicate');
        $pdo->errorInfo = ['23505', 7, 'duplicate key'];

        app(ExceptionHandler::class)->report(new QueryException('pgsql', 'select * from users where email = ?', ['secret@example.com'], $pdo));
    }

    public function test_deadlock_and_serialization_failures_render_as_409_conflict_retry(): void
    {
        foreach (['40P01', '40001'] as $sqlstate) {
            Route::get("/api/v1/_probe/{$sqlstate}", function () use ($sqlstate) {
                $pdo = new PDOException('deadlock');
                $pdo->errorInfo = [$sqlstate, 7, 'x'];

                throw new QueryException('pgsql', 'update t set a = ?', ['secret'], $pdo);
            });

            $this->getJson("/api/v1/_probe/{$sqlstate}")
                ->assertStatus(409)->assertExactJson(['message' => 'The request conflicted with another update. Please retry.', 'code' => 'conflict_retry']);
        }
    }

    public function test_error_shape_has_message_and_code(): void
    {
        $admin = $this->createSuperAdmin();
        $trainee = $this->createTrainee();

        Sanctum::actingAs($admin);
        $notFound = $this->getJson('/api/v1/admin/payments/999999')->assertNotFound();
        $notFound->assertExactJson(['message' => 'Not found.', 'code' => 'not_found']);
        $this->assertStringNotContainsString('App\\Models', $notFound->getContent());

        Sanctum::actingAs($trainee);
        $this->getJson('/api/v1/admin/payments')->assertForbidden()->assertJsonPath('code', 'forbidden');
    }

    public function test_unauthenticated_requests_carry_the_unauthenticated_code(): void
    {
        $this->getJson('/api/v1/profile')->assertUnauthorized()->assertJsonPath('code', 'unauthenticated');
    }

    public function test_disabled_account_gets_account_disabled_code(): void
    {
        $user = $this->createTrainee();
        $token = $user->createToken('t')->plainTextToken;
        $user->forceFill(['is_active' => false])->save();

        $this->withToken($token)->getJson('/api/v1/profile')->assertForbidden()->assertJsonPath('code', 'account_disabled');
    }

    public function test_authorization_exception_status_is_respected(): void
    {
        Route::get('/api/v1/_probe/hidden', fn () => throw (new AuthorizationException('nope'))->withStatus(404));
        Route::get('/api/v1/_probe/denied', fn () => throw new AuthorizationException('nope'));

        $this->getJson('/api/v1/_probe/hidden')->assertNotFound()->assertJsonPath('code', 'not_found');
        $this->getJson('/api/v1/_probe/denied')->assertForbidden()->assertJsonPath('code', 'forbidden');
    }

    public function test_conflicts_carry_the_conflict_code(): void
    {
        $admin = $this->createSuperAdmin();
        $trainee = $this->createTrainee();
        $plan = $this->makePlan('trainee');
        $id = $this->submitAndApprove($admin, $trainee, $plan)->assertOk()->json('data.payment.id');

        Sanctum::actingAs($admin);
        $this->postJson("/api/v1/admin/payments/{$id}/reject", ['reason' => 'too late'])->assertStatus(409)->assertJsonPath('code', 'conflict');
    }
}
