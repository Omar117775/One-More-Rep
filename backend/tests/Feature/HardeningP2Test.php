<?php

namespace Tests\Feature;

use App\Exceptions\UserDeletionNotAllowedException;
use App\Models\User;
use App\Services\Accounts\AccountProvisioningService;
use App\Services\Auth\LoginService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;

class HardeningP2Test extends FeatureTestCase
{
    use CreatesTrainingData;
    use CreatesUsers;

    // ---- 1. per-IP auth rate limiting -------------------------------------------------

    public function test_one_ip_rotating_emails_is_throttled_on_api_login(): void
    {
        $last = null;
        for ($i = 1; $i <= 21; $i++) {
            $last = $this->postJson('/api/v1/auth/login', ['email' => "rotating{$i}@example.com", 'password' => 'wrong-password'])->status();
            if ($i <= 20) {
                $this->assertNotSame(429, $last, "request {$i} should not be throttled");
            }
        }

        $this->assertSame(429, $last);
    }

    public function test_one_ip_rotating_emails_is_throttled_on_web_login(): void
    {
        $last = null;
        for ($i = 1; $i <= 21; $i++) {
            $last = $this->post('/login', ['email' => "rotating{$i}@example.com", 'password' => 'wrong-password'])->status();
            if ($i <= 20) {
                $this->assertNotSame(429, $last, "request {$i} should not be throttled");
            }
        }

        $this->assertSame(429, $last);
    }

    public function test_one_ip_rotating_emails_is_throttled_on_forgot_password(): void
    {
        $last = null;
        for ($i = 1; $i <= 11; $i++) {
            $last = $this->postJson('/api/v1/auth/forgot-password', ['email' => "forgot{$i}@example.com"])->status();
        }

        $this->assertSame(429, $last);
    }

    // ---- 2. disabled user session revocation ------------------------------------------

    public function test_disabled_coach_is_logged_out_on_next_web_request(): void
    {
        $coach = $this->createCoach(['email_verified_at' => now()]);

        $this->actingAs($coach)->get(route('coach.dashboard'))->assertOk();

        $coach->forceFill(['is_active' => false])->save();

        $this->get(route('coach.dashboard'))->assertRedirect(route('login'))->assertSessionHasErrors('email');
        $this->assertGuest('web');
    }

    public function test_disabling_a_user_deletes_their_tokens(): void
    {
        $admin = $this->createSuperAdmin(['email_verified_at' => now()]);
        $coach = $this->createCoach();
        $coach->createToken('phone');
        $this->assertSame(1, $coach->tokens()->count());

        $this->actingAs($admin)->post(route('admin.users.toggle', $coach->id))->assertRedirect();

        $this->assertFalse($coach->fresh()->is_active);
        $this->assertSame(0, $coach->tokens()->count());
    }

    public function test_re_enabling_does_not_touch_tokens(): void
    {
        $admin = $this->createSuperAdmin(['email_verified_at' => now()]);
        $coach = $this->createCoach(['is_active' => false]);
        $coach->createToken('phone');

        $this->actingAs($admin)->post(route('admin.users.toggle', $coach->id))->assertRedirect();

        $this->assertTrue($coach->fresh()->is_active);
        $this->assertSame(1, $coach->tokens()->count());
    }

    // ---- 3. coach roster privacy ------------------------------------------------------

    public function test_coach_roster_search_is_name_only_and_never_renders_emails(): void
    {
        $coach = $this->createCoach(['email_verified_at' => now()]);
        $trainee = $this->createTrainee(['name' => 'Alice Walker', 'email' => 'secret.mailbox@example.com']);
        $this->linkCoach($coach, $trainee);

        $this->actingAs($coach)->get(route('coach.trainees', ['search' => 'secret.mailbox']))
            ->assertOk()->assertDontSee('Alice Walker');

        $this->actingAs($coach)->get(route('coach.trainees', ['search' => 'alice']))
            ->assertOk()->assertSee('Alice Walker')->assertDontSee('secret.mailbox@example.com');

        $this->actingAs($coach)->get(route('coach.trainees.show', $trainee->id))
            ->assertOk()->assertDontSee('secret.mailbox@example.com');
        $this->actingAs($coach)->get(route('coach.dashboard'))
            ->assertOk()->assertDontSee('secret.mailbox@example.com');
    }

    public function test_coach_roster_search_treats_wildcards_literally(): void
    {
        $coach = $this->createCoach(['email_verified_at' => now()]);
        $plain = $this->createTrainee(['name' => 'Plain Person']);
        $percent = $this->createTrainee(['name' => '100% Effort']);
        $this->linkCoach($coach, $plain);
        $this->linkCoach($coach, $percent);

        $this->actingAs($coach)->get(route('coach.trainees', ['search' => '%']))
            ->assertOk()->assertSee('100% Effort')->assertDontSee('Plain Person');
    }

    // ---- 4. previous coach visibility -------------------------------------------------

    public function test_new_coach_does_not_see_previous_coachs_programs_or_sessions(): void
    {
        $coachA = $this->createCoach();
        $coachB = $this->createCoach(['email_verified_at' => now()]);
        $trainee = $this->createTrainee();

        $this->linkCoach($coachA, $trainee, 'ended');
        $this->linkCoach($coachB, $trainee);

        $programA = $this->makeProgram($coachA, null, ['name' => 'Alpha Secret Program']);
        $assignmentA = $this->makeAssignment($coachA, $trainee, $programA, ['status' => 'ended']);
        $this->makeSession($trainee, $assignmentA);

        $programB = $this->makeProgram($coachB, null, ['name' => 'Beta Visible Program']);
        $assignmentB = $this->makeAssignment($coachB, $trainee, $programB);
        $sessionB = $this->makeSession($trainee, $assignmentB);

        foreach ([route('coach.trainees.show', $trainee->id), route('coach.trainees'), route('coach.dashboard')] as $url) {
            $this->actingAs($coachB)->get($url)->assertOk()->assertDontSee('Alpha Secret Program');
        }

        $this->actingAs($coachB)->get(route('coach.trainees.show', $trainee->id))
            ->assertSee('Beta Visible Program')
            ->assertViewHas('trainee', function (User $viewed) use ($sessionB) {
                return $viewed->workoutSessions->pluck('id')->all() === [$sessionB->id]
                    && $viewed->workoutAssignments->count() === 1;
            });
    }

    // ---- 5. admin user list API -------------------------------------------------------

    public function test_admin_user_list_is_paginated_and_filterable_with_escaped_search(): void
    {
        Sanctum::actingAs($this->createSuperAdmin());
        for ($i = 0; $i < 12; $i++) {
            $this->createTrainee(['name' => "Trainee {$i}"]);
        }
        $this->createCoach(['name' => '100% Coach', 'is_active' => false]);

        $this->getJson('/api/v1/admin/users?per_page=5')
            ->assertStatus(200)
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('meta.per_page', 5)
            ->assertJsonPath('meta.total', 14)
            ->assertJsonPath('meta.last_page', 3);

        $this->getJson('/api/v1/admin/users?role=coach')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/admin/users?active=0')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/admin/users?search='.urlencode('%'))
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.name', '100% Coach');
        $this->getJson('/api/v1/admin/users?search='.urlencode('_'))->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/admin/users?role=bogus')->assertStatus(422);
    }

    public function test_admin_web_user_search_escapes_wildcards(): void
    {
        $admin = $this->createSuperAdmin(['email_verified_at' => now()]);
        $this->createTrainee(['name' => '100% Coach']);
        $this->createTrainee(['name' => 'Plain Person']);

        $this->actingAs($admin)->get(route('admin.users', ['search' => '%']))
            ->assertOk()->assertSee('100% Coach')->assertDontSee('Plain Person');
    }

    // ---- 6. LIKE escaping in the shared directory ------------------------------------

    public function test_exercise_directory_search_treats_wildcards_literally(): void
    {
        $this->makeExercise(['name' => 'Plain Row']);
        $this->makeExercise(['name' => '100% Effort']);
        $this->makeExercise(['name' => 'Snake_Case']);
        Sanctum::actingAs($this->createCoach());

        $this->getJson('/api/v1/exercises?search='.urlencode('%'))->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', '100% Effort');
        $this->getJson('/api/v1/exercises?search='.urlencode('_'))->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Snake_Case');
        $this->getJson('/api/v1/exercises?search=PLAIN')->assertJsonCount(1, 'data');
    }

    // ---- 7. deletion safeguard --------------------------------------------------------

    public function test_users_cannot_be_deleted_and_history_remains(): void
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $this->linkCoach($coach, $trainee);
        $assignment = $this->makeAssignment($coach, $trainee, $this->makeProgram($coach));
        $this->makeSession($trainee, $assignment);

        try {
            $trainee->delete();
            $this->fail('Deleting a user must throw.');
        } catch (UserDeletionNotAllowedException $e) {
            $this->assertStringContainsString('deactivate', $e->getMessage());
        }

        $this->assertDatabaseHas('users', ['id' => $trainee->id]);
        $this->assertDatabaseCount('workout_sessions', 1);
        $this->assertDatabaseCount('coach_trainee_relationships', 1);
    }

    // ---- 8. assignment race (coach eligibility under lock) ---------------------------

    public function test_admin_cannot_assign_to_a_coach_deactivated_beforehand(): void
    {
        Sanctum::actingAs($this->createSuperAdmin());
        $coach = $this->createCoach(['is_active' => false]);
        $trainee = $this->createTrainee();

        $this->postJson('/api/v1/admin/relationships', ['coach_id' => $coach->id, 'trainee_id' => $trainee->id])
            ->assertStatus(422)->assertJsonValidationErrors('coach_id');

        $this->assertDatabaseCount('coach_trainee_relationships', 0);
    }

    // ---- 9. duplicate-email race ------------------------------------------------------

    public function test_lost_email_race_becomes_a_validation_error(): void
    {
        $admin = $this->createSuperAdmin();
        $armed = true;

        User::creating(function () use (&$armed) {
            if ($armed) {
                $armed = false;
                DB::table('users')->insert([
                    'name' => 'Racer', 'email' => 'race@example.com', 'password' => 'x',
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        });

        try {
            app(AccountProvisioningService::class)->create($admin, ['name' => 'Late', 'email' => 'race@example.com', 'role' => 'trainee']);
            $this->fail('Expected a validation error.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('email', $e->errors());
        } finally {
            $armed = false;
        }

        $this->assertDatabaseMissing('users', ['name' => 'Late']);
    }

    public function test_unique_violation_mapping_ignores_other_database_errors(): void
    {
        $unique = new QueryException('pgsql', 'insert', [], new \Exception('duplicate key value violates unique constraint'));
        $other = new QueryException('pgsql', 'insert', [], new \Exception('connection reset'));

        $this->assertInstanceOf(ValidationException::class, AccountProvisioningService::emailConflict($unique));
        $this->assertNull(AccountProvisioningService::emailConflict($other));
    }

    // ---- 10. P3 items -----------------------------------------------------------------

    public function test_unknown_email_still_performs_a_password_hash_check(): void
    {
        Hash::partialMock()->shouldReceive('check')->once()->andReturn(false);

        $this->assertNull(app(LoginService::class)->attempt('nobody@example.com', 'whatever-pass'));
    }

    public function test_assignment_failures_share_one_generic_message(): void
    {
        $coach = $this->createCoach();
        $program = $this->makeProgram($coach);
        $stranger = $this->createTrainee();
        $inactive = $this->createTrainee(['is_active' => false]);
        $unverified = $this->createTrainee(['email_verified_at' => null]);
        $notTrainee = $this->createCoach();
        foreach ([$inactive, $unverified, $notTrainee] as $related) {
            $this->linkCoach($coach, $related);
        }
        Sanctum::actingAs($coach);

        foreach ([999999, $stranger->id, $inactive->id, $unverified->id, $notTrainee->id] as $id) {
            $this->postJson("/api/v1/coach/programs/{$program->id}/assignments", [
                'trainee_id' => $id,
                'starts_on' => now()->toDateString(),
            ])->assertStatus(422)
                ->assertJsonPath('errors.trainee_id.0', 'The selected trainee is not available.');
        }

        $this->assertDatabaseCount('workout_assignments', 0);
    }
}
