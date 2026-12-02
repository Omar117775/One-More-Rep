<?php

namespace Tests\Feature;

use App\Enums\Enums\AuditAction;
use App\Enums\Enums\RelationshipStatus;
use App\Enums\Enums\RelationshipType;
use App\Enums\Enums\WorkoutAssignmentStatus;
use App\Models\AuditLog;
use App\Models\BodyMeasurement;
use App\Models\CardioSession;
use App\Models\CoachTraineeRelationship;
use App\Models\Role;
use App\Models\ServiceEntitlement;
use App\Models\User;
use App\Models\WorkoutAssignment;
use App\Models\WorkoutProgram;
use App\Models\WorkoutSession;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\LoginService;
use App\Support\Localization\Label;
use Illuminate\Support\Facades\Hash;
use Mockery\MockInterface;
use RuntimeException;

class P0DashboardSecurityTest extends FeatureTestCase
{
    public function test_coach_dashboard_renders_with_populated_workout_sessions(): void
    {
        $coach = $this->userWithRole('coach');
        $trainee = $this->userWithRole('trainee');
        $this->activeRelationship($coach, $trainee);

        $program = WorkoutProgram::create([
            'coach_id' => $coach->id,
            'name' => 'Populated Program',
            'is_active' => true,
        ]);

        $assignment = WorkoutAssignment::create([
            'workout_program_id' => $program->id,
            'trainee_id' => $trainee->id,
            'assigned_by' => $coach->id,
            'starts_on' => now()->subDays(3)->toDateString(),
            'status' => WorkoutAssignmentStatus::ACTIVE,
        ]);

        WorkoutSession::create([
            'workout_assignment_id' => $assignment->id,
            'trainee_id' => $trainee->id,
            'started_at' => now()->subDay(),
        ]);

        $response = $this->actingAs($coach)->get(route('coach.dashboard'));

        $response->assertOk();
        $response->assertSee($trainee->name);
        $response->assertSee('Populated Program');
        $response->assertDontSee($trainee->email);
    }

    public function test_coach_trainee_detail_renders_measurements_and_cardio(): void
    {
        $coach = $this->userWithRole('coach');
        $trainee = $this->userWithRole('trainee');
        $this->activeRelationship($coach, $trainee);

        BodyMeasurement::create([
            'trainee_id' => $trainee->id,
            'weight_kg' => 81.25,
            'arm_cm' => 35.50,
            'measured_on' => now()->subDay()->toDateString(),
        ]);

        CardioSession::create([
            'trainee_id' => $trainee->id,
            'activity_type' => 'running',
            'duration_seconds' => 1800,
            'performed_at' => now()->subHours(2),
        ]);

        $response = $this->actingAs($coach)->get(route('coach.trainees.show', $trainee->id));

        $response->assertOk();
        $response->assertSee('81.25');
        $response->assertSee('35.5');
        $response->assertDontSee('Object of class');
    }

    public function test_super_admin_dashboard_renders_audit_logs(): void
    {
        $admin = $this->userWithRole('super_admin');
        $target = $this->userWithRole('trainee');

        AuditLog::create([
            'actor_user_id' => $admin->id,
            'action' => AuditAction::USER_STATUS_CHANGED->value,
            'entity_type' => User::class,
            'entity_id' => $target->id,
            'metadata' => ['is_active' => false],
        ]);

        $response = $this->actingAs($admin)->get(route('admin.dashboard'));

        $response->assertOk();
        $response->assertSee($admin->name);
        // The dashboard shows the localized audit label (dashboard default locale is en in tests), never the raw id.
        $response->assertSee(Label::action(AuditAction::USER_STATUS_CHANGED->value));
        // Visible text (the id is wrapped in <bdi> so "#2" stays in order in the Arabic RTL layout).
        $response->assertSeeText('User #'.$target->id);
    }

    public function test_admin_status_change_and_audit_are_committed_together(): void
    {
        $admin = $this->userWithRole('super_admin');
        $target = $this->userWithRole('trainee');

        $response = $this->actingAs($admin)
            ->from(route('admin.users'))
            ->post(route('admin.users.toggle', $target->id));

        $response->assertRedirect(route('admin.users'));
        $response->assertSessionHas('success');

        $this->assertFalse($target->fresh()->is_active);

        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $admin->id,
            'action' => AuditAction::USER_STATUS_CHANGED->value,
            'entity_type' => User::class,
            'entity_id' => $target->id,
        ]);
    }

    public function test_admin_cannot_change_own_status_and_no_audit_is_written(): void
    {
        $admin = $this->userWithRole('super_admin');

        $response = $this->actingAs($admin)
            ->from(route('admin.users'))
            ->post(route('admin.users.toggle', $admin->id));

        $response->assertRedirect(route('admin.users'));
        $response->assertSessionHas('error');

        $this->assertTrue($admin->fresh()->is_active);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_status_change_rolls_back_when_audit_logging_fails(): void
    {
        $admin = $this->userWithRole('super_admin');
        $target = $this->userWithRole('trainee');

        $this->mock(AuditLogger::class, function (MockInterface $mock) {
            $mock->shouldReceive('log')->once()->andThrow(new RuntimeException('forced audit failure'));
        });

        $response = $this->actingAs($admin)
            ->from(route('admin.users'))
            ->post(route('admin.users.toggle', $target->id));

        $response->assertRedirect(route('admin.users'));
        $response->assertSessionHas('error');

        $this->assertTrue($target->fresh()->is_active);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_coach_can_access_own_active_trainee_but_not_another_coachs(): void
    {
        $coachA = $this->userWithRole('coach');
        $coachB = $this->userWithRole('coach');
        $trainee = $this->userWithRole('trainee');
        $this->activeRelationship($coachA, $trainee);

        $this->actingAs($coachA)
            ->get(route('coach.trainees.show', $trainee->id))
            ->assertOk();

        $this->actingAs($coachB)
            ->get(route('coach.trainees.show', $trainee->id))
            ->assertNotFound();
    }

    public function test_coach_cannot_open_a_deactivated_assigned_trainee(): void
    {
        $coach = $this->userWithRole('coach');
        $trainee = $this->userWithRole('trainee');
        $this->activeRelationship($coach, $trainee);
        $trainee->forceFill(['is_active' => false])->save();

        $this->actingAs($coach)
            ->get(route('coach.trainees.show', $trainee->id))
            ->assertNotFound();
    }

    public function test_pending_rejected_and_ended_relationships_do_not_grant_access(): void
    {
        $coach = $this->userWithRole('coach');

        foreach ([
            RelationshipStatus::PENDING,
            RelationshipStatus::REJECTED,
            RelationshipStatus::ENDED,
        ] as $status) {
            $trainee = $this->userWithRole('trainee');
            $this->relationship($coach, $trainee, $status);

            $this->actingAs($coach)
                ->get(route('coach.trainees.show', $trainee->id))
                ->assertNotFound();
        }
    }

    public function test_coach_roster_only_lists_active_trainees_without_contact_or_body_data(): void
    {
        $coach = $this->userWithRole('coach');
        $activeTrainee = $this->userWithRole('trainee', ['name' => 'Active Roster Trainee']);
        $endedTrainee = $this->userWithRole('trainee', ['name' => 'Ended Roster Trainee']);

        $this->activeRelationship($coach, $activeTrainee);
        $this->relationship($coach, $endedTrainee, RelationshipStatus::ENDED);

        $response = $this->actingAs($coach)->get(route('coach.trainees'));

        $response->assertOk();
        $response->assertSee('Active Roster Trainee');
        $response->assertDontSee('Ended Roster Trainee');
        $response->assertDontSee($activeTrainee->email);
    }

    public function test_coach_views_render_relationship_enums_as_strings(): void
    {
        $coach = $this->userWithRole('coach');
        $trainee = $this->userWithRole('trainee');
        $this->activeRelationship($coach, $trainee);

        $this->actingAs($coach)
            ->get(route('coach.dashboard'))
            ->assertOk()
            ->assertSee('badge-gold">primary</span>', false)
            ->assertSee('badge-active">active</span>', false);

        $this->actingAs($coach)
            ->get(route('coach.trainees'))
            ->assertOk()
            ->assertSee('badge-active">active</span>', false)
            ->assertDontSee('Object of class');
    }

    public function test_login_page_does_not_expose_demo_credentials(): void
    {
        $response = $this->get('/login');

        $response->assertOk();
        $response->assertDontSee('demo-accounts', false);
        $response->assertDontSee('onemorerep.fit /', false);
    }

    public function test_web_login_is_rate_limited(): void
    {
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->post('/login', [
                'email' => 'web-throttle@example.test',
                'password' => 'wrong-password',
            ])->assertStatus(302);
        }

        $this->post('/login', [
            'email' => 'web-throttle@example.test',
            'password' => 'wrong-password',
        ])->assertStatus(429);
    }

    public function test_web_login_unknown_email_costs_one_hash_check_like_a_known_account(): void
    {
        // Security review 2026-11-23: Auth::attempt skipped bcrypt for unknown emails, so the response time revealed
        // which staff emails exist. Every path now runs exactly one Hash::check (the dummy hash when unknown).
        Hash::shouldReceive('make')->never();
        Hash::shouldReceive('check')->once()->with('Whatever123', LoginService::DUMMY_HASH)->andReturn(false);

        $this->post('/login', ['email' => 'nobody@example.test', 'password' => 'Whatever123'])
            ->assertStatus(302)
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_web_login_known_email_with_a_wrong_password_costs_one_hash_check(): void
    {
        $coach = $this->userWithRole('coach', ['email' => 'known-coach@example.test']);
        Hash::shouldReceive('make')->never();
        Hash::shouldReceive('check')->once()->with('Whatever123', $coach->password)->andReturn(false);

        $this->post('/login', ['email' => 'Known-Coach@Example.test', 'password' => 'Whatever123'])
            ->assertStatus(302)
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    private function userWithRole(string $role, array $attributes = []): User
    {
        $user = User::factory()->create(array_merge(['is_active' => true], $attributes));

        $user->roles()->attach(Role::where('name', $role)->firstOrFail()->id);

        return $user;
    }

    private function activeRelationship(User $coach, User $trainee): CoachTraineeRelationship
    {
        return $this->relationship($coach, $trainee, RelationshipStatus::ACTIVE);
    }

    private function relationship(
        User $coach,
        User $trainee,
        RelationshipStatus $status,
    ): CoachTraineeRelationship {
        $startedAt = in_array($status, [RelationshipStatus::ACTIVE, RelationshipStatus::ENDED], true)
            ? now()->subDays(5)
            : null;

        $respondedAt = in_array($status, [
            RelationshipStatus::ACTIVE,
            RelationshipStatus::REJECTED,
            RelationshipStatus::ENDED,
        ], true) ? now() : null;

        $endedAt = in_array($status, [
            RelationshipStatus::REJECTED,
            RelationshipStatus::ENDED,
        ], true) ? now() : null;

        $relationship = CoachTraineeRelationship::create([
            'coach_id' => $coach->id,
            'trainee_id' => $trainee->id,
            'relationship_type' => RelationshipType::PRIMARY,
            'status' => $status,
            'started_at' => $startedAt,
            'responded_at' => $respondedAt,
            'ended_at' => $endedAt,
        ]);

        (new ServiceEntitlement)->forceFill([
            'relationship_id' => $relationship->id,
            'service' => 'workout',
            'starts_at' => now()->subMinute(),
            'source' => 'grandfather',
            'granted_by' => $relationship->coach_id,
            'grant_reason' => 'test fixture',
        ])->save();

        return $relationship;
    }
}
