<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Payment;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesFoods;
use Tests\Concerns\CreatesPayments;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;
use Tests\Concerns\PopulatesUserData;

class AccountDeletionTest extends FeatureTestCase
{
    use CreatesFoods;
    use CreatesPayments;
    use CreatesTrainingData;
    use CreatesUsers;
    use PopulatesUserData;

    private const URL = '/api/v1/auth/account/delete';

    private function payload(array $extra = []): array
    {
        return array_merge(['password' => 'Password123', 'confirm' => true], $extra);
    }

    private function accountError(): string
    {
        $e = app('session.store')->get('errors');

        return (string) ($e['default']['messages']['account'][0] ?? '');
    }

    private function deleteAs(User $user, array $extra = [])
    {
        Auth::forgetGuards();
        Sanctum::actingAs($user);

        return $this->postJson(self::URL, $this->payload($extra));
    }

    public function test_trainee_deletes_account_and_personal_data_is_erased(): void
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee(['email' => 'gone@example.com']);
        $data = $this->populateTrainee($trainee, $coach);
        $oldEmail = $trainee->email;

        $this->deleteAs($trainee)->assertOk()->assertJson(['code' => 'account_deleted']);

        $row = User::query()->findOrFail($trainee->id);
        $this->assertSame('Deleted user', $row->name);
        $this->assertMatchesRegularExpression('/^deleted-'.$trainee->id.'-[a-z0-9]{16}@deleted\.invalid$/', $row->email);
        $this->assertFalse($row->is_active);
        $this->assertNotNull($row->account_deleted_at);
        $this->assertNull($row->email_verified_at);
        $this->assertFalse(Hash::check('Password123', $row->password));
        $this->assertNotSame($oldEmail, $row->email);

        $this->assertPersonalDataErased($trainee, $data);

        // Retained: coach-authored program, ended relationship, pinned journal + stub session (scrubbed).
        $this->assertSame(1, DB::table('workout_programs')->where('id', $data['programA']->id)->count());
        $this->assertSame(1, DB::table('coach_trainee_relationships')->where('id', $data['relationship']->id)->where('trainee_id', $trainee->id)->count());
        $this->assertSame(1, DB::table('workout_set_revisions')->where('trainee_id', $trainee->id)->count());
        $stub = DB::table('workout_sessions')->where('id', $data['sessionA']->id)->first();
        $this->assertNotNull($stub);
        $this->assertNull($stub->notes);
        $this->assertNull($stub->program_name_snapshot);
    }

    public function test_meal_logs_linked_food_entries_and_water_are_erased_with_the_plan(): void
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $other = $this->createTrainee();
        $data = $this->populateTrainee($trainee, $coach);
        $now = now();

        $mealId = (int) DB::table('nutrition_meals')->join('nutrition_plan_days', 'nutrition_plan_days.id', '=', 'nutrition_meals.nutrition_plan_day_id')
            ->join('nutrition_plans', 'nutrition_plans.id', '=', 'nutrition_plan_days.nutrition_plan_id')
            ->where('nutrition_plans.trainee_id', $trainee->id)->where('nutrition_plans.source', 'trainee')->value('nutrition_meals.id');
        $logId = DB::table('nutrition_meal_logs')->insertGetId([
            'user_id' => $trainee->id, 'nutrition_meal_id' => $mealId, 'logged_on' => $now->toDateString(), 'status' => 'eaten',
            'meal_name_snapshot' => 'Meal', 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('nutrition_meal_logs')->insert([ // a soft-deleted (undone) log must go too
            'user_id' => $trainee->id, 'nutrition_meal_id' => $mealId, 'logged_on' => $now->toDateString(), 'status' => 'skipped',
            'meal_name_snapshot' => 'Meal', 'created_at' => $now, 'updated_at' => $now, 'deleted_at' => $now,
        ]);
        DB::table('food_log_entries')->where('user_id', $trainee->id)->update(['nutrition_meal_log_id' => $logId]);
        foreach ([$trainee->id, $other->id] as $uid) {
            DB::table('water_entries')->insert(['user_id' => $uid, 'logged_on' => $now->toDateString(), 'amount_ml' => 250, 'created_at' => $now, 'updated_at' => $now]);
        }

        $this->deleteAs($trainee)->assertOk();

        $this->assertSame(0, DB::table('nutrition_meal_logs')->where('user_id', $trainee->id)->count());
        $this->assertSame(0, DB::table('water_entries')->where('user_id', $trainee->id)->count());
        $this->assertSame(0, DB::table('food_log_entries')->where('user_id', $trainee->id)->count());
        $this->assertSame(1, DB::table('water_entries')->where('user_id', $other->id)->count());
        $this->assertPersonalDataErased($trainee, $data);
    }

    public function test_tokens_are_revoked_and_account_cannot_log_in_or_reset(): void
    {
        $trainee = $this->createTrainee(['email' => 'tok@example.com']);
        $plain = $trainee->createToken('device')->plainTextToken;
        $trainee->createToken('other');

        $this->withHeader('Authorization', 'Bearer '.$plain)->postJson(self::URL, $this->payload())->assertOk();
        $this->assertSame(0, DB::table('personal_access_tokens')->where('tokenable_id', $trainee->id)->count());

        Auth::forgetGuards();
        $this->app->make('auth')->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$plain)->getJson('/api/v1/auth/me')->assertUnauthorized();

        $this->postJson('/api/v1/auth/login', ['email' => 'tok@example.com', 'password' => 'Password123'])->assertStatus(422);
        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'tok@example.com'])->assertOk();
        $this->assertSame(0, DB::table('password_reset_tokens')->count());
    }

    public function test_expired_unactivated_and_coach_accounts_can_delete(): void
    {
        $expired = $this->createTrainee();
        $this->expireSubscriptions($expired);
        $this->deleteAs($expired)->assertOk();

        $unactivated = User::factory()->unactivated()->create(['password' => Hash::make('Password123'), 'is_active' => true]);
        $unactivated->roles()->attach(Role::where('name', 'trainee')->first()->id);
        $this->deleteAs($unactivated)->assertOk();
        $this->assertNotNull($unactivated->fresh()->account_deleted_at);

        $coach = $this->createCoach();
        $this->deleteAs($coach)->assertOk();
        $this->assertSame('Deleted coach', DB::table('coach_profiles')->where('user_id', $coach->id)->value('display_name'));
        $this->assertNull(DB::table('coach_profiles')->where('user_id', $coach->id)->value('bio'));
    }

    public function test_coach_authored_content_is_retained_when_coach_is_deleted(): void
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $data = $this->populateTrainee($trainee, $coach);

        $this->deleteAs($coach)->assertOk();

        $this->assertSame(1, DB::table('workout_programs')->where('id', $data['programA']->id)->where('coach_id', $coach->id)->count());
        $this->assertSame(1, DB::table('workout_assignments')->where('id', $data['assignmentB']->id)->where('assigned_by', $coach->id)->count());
        $this->assertSame(1, DB::table('nutrition_plans')->where('id', $data['coachPlan'])->where('coach_id', $coach->id)->count());
    }

    public function test_refusals(): void
    {
        $admin = $this->createSuperAdmin();
        $this->deleteAs($admin)->assertForbidden()->assertJson(['code' => 'account_deletion_forbidden']);
        $this->assertNull($admin->fresh()->account_deleted_at);

        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $this->linkCoach($coach, $trainee);
        $this->deleteAs($trainee)->assertStatus(409)->assertJson(['code' => 'account_deletion_blocked_relationship']);
        $this->deleteAs($coach)->assertStatus(409)->assertJson(['code' => 'account_deletion_blocked_relationship']);
        $this->assertNull($trainee->fresh()->account_deleted_at);

        $payer = $this->createTrainee();
        $plan = $this->makePlan('trainee', ['created_by' => $admin->id]);
        $this->submitPayment($payer, $plan)->assertCreated();
        $this->assertSame('submitted', Payment::query()->where('user_id', $payer->id)->first()->status->value);
        $this->deleteAs($payer)->assertStatus(409)->assertJson(['code' => 'account_deletion_blocked_pending_payment']);
        $this->assertNull($payer->fresh()->account_deleted_at);
    }

    public function test_validation_wrong_password_and_missing_confirmation(): void
    {
        $trainee = $this->createTrainee();

        $this->deleteAs($trainee, ['password' => 'WrongPassword1'])->assertStatus(422)->assertJsonValidationErrors('password')->assertJson(['code' => 'validation_failed']);
        $this->deleteAs($trainee, ['confirm' => false])->assertStatus(422)->assertJsonValidationErrors('confirm');
        $this->deleteAs($trainee, ['password' => ''])->assertStatus(422)->assertJsonValidationErrors('password');
        $this->assertNull($trainee->fresh()->account_deleted_at);

        Auth::forgetGuards();
        $this->postJson(self::URL, $this->payload())->assertUnauthorized();
    }

    public function test_endpoint_is_throttled(): void
    {
        $trainee = $this->createTrainee();
        $status = null;
        for ($i = 0; $i < 6; $i++) {
            $status = $this->deleteAs($trainee, ['password' => 'WrongPassword1'])->status();
        }

        $this->assertSame(429, $status);
    }

    public function test_retained_financial_rows_and_audit_entry_without_pii(): void
    {
        $admin = $this->createSuperAdmin();
        $trainee = $this->createTrainee(['email' => 'pii-check@example.com', 'name' => 'Sensitive Person']);
        $plan = $this->makePlan('trainee', ['created_by' => $admin->id]);
        $this->submitAndApprove($admin, $trainee, $plan)->assertOk();

        $counts = fn () => [
            'payments' => DB::table('payments')->where('user_id', $trainee->id)->count(),
            'subscriptions' => DB::table('subscriptions')->where('user_id', $trainee->id)->count(),
            'receipts' => DB::table('receipts')->where('user_id', $trainee->id)->count(),
        ];
        $before = $counts();
        $this->assertGreaterThan(0, $before['payments']);

        $this->deleteAs($trainee)->assertOk();

        $this->assertSame($before, $counts());

        $log = AuditLog::query()->where('action', 'account.deleted')->where('entity_id', $trainee->id)->firstOrFail();
        $this->assertSame($trainee->id, $log->actor_user_id);
        $this->assertSame('self_app', $log->metadata['origin']);
        $this->assertSame($trainee->id, $log->metadata['actor_user_id']);
        $json = json_encode($log->metadata);
        $this->assertStringNotContainsString('pii-check', $json);
        $this->assertStringNotContainsString('Sensitive', $json);
    }

    public function test_original_email_can_register_again(): void
    {
        $trainee = $this->createTrainee(['email' => 'again@example.com']);
        $this->deleteAs($trainee)->assertOk();

        Auth::forgetGuards();
        $this->postJson('/api/v1/auth/register', [
            'name' => 'New Person', 'email' => 'again@example.com', 'password' => 'Password123', 'password_confirmation' => 'Password123', 'accept_terms' => true,
        ])->assertSuccessful();

        $this->assertSame(2, User::query()->count());
    }

    // ---- public web page -------------------------------------------------------------------------------------

    public function test_public_page_renders_with_csrf_form_and_route_is_csrf_protected(): void
    {
        $html = $this->get('/account/delete')->assertOk()->assertSee('Profile', false)->assertSee('What is deleted', false)->getContent();
        $this->assertStringContainsString('name="_token"', $html);
        $this->assertStringContainsString('id="design-tokens"', $html);

        $route = collect(Route::getRoutes()->getRoutes())->first(fn ($r) => $r->uri() === 'account/delete' && in_array('POST', $r->methods(), true));
        $middleware = implode(',', app('router')->gatherRouteMiddleware($route));
        $this->assertMatchesRegularExpression('/ValidateCsrfToken|VerifyCsrfToken|PreventRequestForgery/', $middleware);
        $this->assertStringContainsString('ThrottleRequests:account-deletion-web', $middleware);
    }

    public function test_web_form_deletes_account_with_correct_credentials(): void
    {
        $trainee = $this->createTrainee(['email' => 'web@example.com']);
        $trainee->createToken('device');

        $this->post('/account/delete', ['email' => 'WEB@example.com', 'password' => 'Password123', 'confirm' => '1'])
            ->assertRedirect('/account/deleted');
        $this->get('/account/deleted')->assertOk()->assertSee('deletion is complete', false);

        $this->assertNotNull($trainee->fresh()->account_deleted_at);
        $this->assertSame(0, DB::table('personal_access_tokens')->where('tokenable_id', $trainee->id)->count());
        $log = AuditLog::query()->where('action', 'account.deleted')->firstOrFail();
        $this->assertSame('self_web', $log->metadata['origin']);
    }

    public function test_web_failures_are_generic_and_identical(): void
    {
        $admin = $this->createSuperAdmin(['email' => 'boss@example.com']);
        $trainee = $this->createTrainee(['email' => 'real@example.com']);
        $disabled = $this->createTrainee(['email' => 'off@example.com', 'is_active' => false]);

        $messages = [];
        foreach ([
            ['email' => 'nobody@example.com', 'password' => 'Password123'],
            ['email' => 'real@example.com', 'password' => 'WrongPassword1'],
            ['email' => 'boss@example.com', 'password' => 'Password123'],
            ['email' => 'off@example.com', 'password' => 'Password123'],
        ] as $i => $creds) {
            $response = $this->from('/account/delete')->post('/account/delete', $creds + ['confirm' => '1']);
            $response->assertRedirect('/account/delete');
            $messages[$i] = $this->accountError();
            $this->assertNotEmpty($messages[$i]);
            $this->flushSession();
            $this->app['cache']->flush();
        }

        $this->assertCount(1, array_unique($messages));
        $this->assertNull($admin->fresh()->account_deleted_at);
        $this->assertNull($trainee->fresh()->account_deleted_at);
        $this->assertNull($disabled->fresh()->account_deleted_at);

        // Missing confirmation never deletes.
        $this->from('/account/delete')->post('/account/delete', ['email' => 'real@example.com', 'password' => 'Password123'])->assertSessionHasErrors('confirm');
        $this->assertNull($trainee->fresh()->account_deleted_at);
    }

    public function test_web_blocked_reasons_only_after_correct_credentials(): void
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee(['email' => 'blocked@example.com']);
        $this->linkCoach($coach, $trainee);

        $this->from('/account/delete')->post('/account/delete', ['email' => 'blocked@example.com', 'password' => 'WrongPassword1', 'confirm' => '1']);
        $wrong = $this->accountError();
        $this->assertStringNotContainsString('relationship', strtolower($wrong));

        $this->from('/account/delete')->post('/account/delete', ['email' => 'blocked@example.com', 'password' => 'Password123', 'confirm' => '1'])->assertRedirect('/account/delete');
        $this->assertStringContainsString('contact support', strtolower($this->accountError()));
        $this->assertNull($trainee->fresh()->account_deleted_at);
    }

    public function test_web_form_is_throttled(): void
    {
        $this->createTrainee(['email' => 'thr@example.com']);
        $last = null;
        for ($i = 0; $i < 5; $i++) {
            $last = $this->post('/account/delete', ['email' => 'thr@example.com', 'password' => 'WrongPassword1', 'confirm' => '1'])->status();
        }

        $this->assertSame(429, $last);
    }

    // ---- super admin -------------------------------------------------------------------------------------------

    public function test_admin_api_deletes_with_reason_and_audits(): void
    {
        $admin = $this->createSuperAdmin();
        $trainee = $this->createTrainee(['email' => 'victim@example.com']);

        Sanctum::actingAs($admin);
        $this->postJson("/api/v1/admin/users/{$trainee->id}/delete", [])->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->postJson("/api/v1/admin/users/{$trainee->id}/delete", ['reason' => 'User requested by email'])->assertOk()->assertJson(['code' => 'account_deleted']);

        $this->assertNotNull($trainee->fresh()->account_deleted_at);
        $log = AuditLog::query()->where('action', 'account.deleted')->firstOrFail();
        $this->assertSame($admin->id, $log->actor_user_id);
        $this->assertSame('admin', $log->metadata['origin']);
        $this->assertSame('User requested by email', $log->metadata['reason']);

        $this->postJson("/api/v1/admin/users/{$trainee->id}/delete", ['reason' => 'again please'])->assertStatus(409)->assertJson(['code' => 'account_already_deleted']);
        $this->postJson("/api/v1/admin/users/{$admin->id}/delete", ['reason' => 'self please'])->assertForbidden()->assertJson(['code' => 'account_deletion_forbidden']);
    }

    public function test_admin_api_refuses_while_relationship_active_and_enforces_roles(): void
    {
        $admin = $this->createSuperAdmin();
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $other = $this->createTrainee();
        $this->linkCoach($coach, $trainee);

        Sanctum::actingAs($admin);
        $this->postJson("/api/v1/admin/users/{$trainee->id}/delete", ['reason' => 'cleanup now'])->assertStatus(409)->assertJson(['code' => 'account_deletion_blocked_relationship']);

        foreach ([$coach, $trainee] as $actor) {
            Auth::forgetGuards();
            Sanctum::actingAs($actor);
            $this->postJson("/api/v1/admin/users/{$other->id}/delete", ['reason' => 'cleanup now'])->assertForbidden();
        }

        Auth::forgetGuards();
        $this->app['auth']->forgetGuards();
        $this->postJson("/api/v1/admin/users/{$other->id}/delete", ['reason' => 'cleanup now'])->assertUnauthorized();
        $this->assertNull($other->fresh()->account_deleted_at);
    }

    public function test_admin_web_action_and_authorization(): void
    {
        $admin = $this->createSuperAdmin();
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $other = $this->createTrainee();

        $this->actingAs($admin)->get("/admin/users/{$trainee->id}")->assertOk()->assertSee('Delete Account', false);

        $this->actingAs($admin)->post("/admin/users/{$trainee->id}/delete", ['reason' => 'ok reason'])->assertSessionHasErrors('confirm', null, 'deleteAccount');
        $this->actingAs($admin)->post("/admin/users/{$trainee->id}/delete", ['confirm' => '1'])->assertSessionHasErrors('reason', null, 'deleteAccount');
        $this->assertNull($trainee->fresh()->account_deleted_at);

        $this->actingAs($admin)->post("/admin/users/{$trainee->id}/delete", ['reason' => 'ok reason', 'confirm' => '1'])->assertRedirect('/admin/users');
        $this->assertNotNull($trainee->fresh()->account_deleted_at);

        $this->actingAs($admin)->post("/admin/users/{$admin->id}/delete", ['reason' => 'ok reason', 'confirm' => '1'])->assertForbidden();
        $this->assertNull($admin->fresh()->account_deleted_at);

        foreach ([$coach, $trainee] as $actor) {
            $this->actingAs($actor)->post("/admin/users/{$other->id}/delete", ['reason' => 'ok reason', 'confirm' => '1'])->assertStatus(in_array('trainee', $actor->roles->pluck('name')->all(), true) ? 403 : 403);
        }
        auth()->logout();
        $this->post("/admin/users/{$other->id}/delete", ['reason' => 'ok reason', 'confirm' => '1'])->assertRedirect('/login');
        $this->assertNull($other->fresh()->account_deleted_at);
    }
}
