<?php

namespace Tests\Feature;

use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;

class CoachScopingHardeningTest extends FeatureTestCase
{
    use CreatesTrainingData;
    use CreatesUsers;

    // G1: coach API only sees sessions logged against the caller's own programs.
    public function test_new_coach_api_excludes_previous_coachs_sessions_and_volume(): void
    {
        $coachA = $this->createCoach();
        $coachB = $this->createCoach();
        $trainee = $this->createTrainee();
        $this->linkCoach($coachA, $trainee, 'ended');
        $this->linkCoach($coachB, $trainee);

        $assignmentA = $this->makeAssignment($coachA, $trainee, $this->makeProgram($coachA), ['status' => 'ended']);
        $exerciseA = $assignmentA->program->days->first()->exercises->first()->exercise_id;
        $sessionA = $this->makeSession($trainee, $assignmentA, [], [
            ['exercise_id' => $exerciseA, 'set_number' => 1, 'weight_kg' => 100, 'reps' => 10],
        ]);

        $assignmentB = $this->makeAssignment($coachB, $trainee, $this->makeProgram($coachB));
        $exerciseB = $assignmentB->program->days->first()->exercises->first()->exercise_id;
        $sessionB = $this->makeSession($trainee, $assignmentB, [], [
            ['exercise_id' => $exerciseB, 'set_number' => 1, 'weight_kg' => 50, 'reps' => 10],
        ]);

        Sanctum::actingAs($coachB);

        $ids = collect($this->getJson("/api/v1/coach/trainees/{$trainee->id}/workouts")->assertStatus(200)->json('data'))->pluck('id')->all();
        $this->assertSame([$sessionB->id], $ids);

        $this->getJson("/api/v1/coach/trainees/{$trainee->id}/workouts/{$sessionA->id}")->assertStatus(404);
        $this->getJson("/api/v1/coach/trainees/{$trainee->id}/workouts/{$sessionB->id}")->assertStatus(200);

        $this->getJson("/api/v1/coach/trainees/{$trainee->id}/analytics")
            ->assertStatus(200)
            ->assertJsonPath('data.workouts.sessions', 1)
            ->assertJsonPath('data.workouts.volume_kg', 500);

        // Trainee self-analytics still covers every program.
        Sanctum::actingAs($trainee);
        $this->getJson('/api/v1/trainee/analytics')
            ->assertStatus(200)
            ->assertJsonPath('data.workouts.sessions', 2)
            ->assertJsonPath('data.workouts.volume_kg', 1500);
    }

    // G5
    public function test_assign_with_foreign_user_ids_returns_generic_422(): void
    {
        $coach = $this->createCoach();
        $program = $this->makeProgram($coach);
        $admin = $this->createSuperAdmin();
        $otherCoach = $this->createCoach();
        Sanctum::actingAs($coach);

        foreach ([$admin->id, $otherCoach->id] as $id) {
            $this->postJson("/api/v1/coach/programs/{$program->id}/assignments", [
                'trainee_id' => $id,
                'starts_on' => now()->toDateString(),
            ])->assertStatus(422)->assertJsonPath('errors.trainee_id.0', 'The selected trainee is not available.');
        }

        $this->assertDatabaseCount('workout_assignments', 0);
    }

    // G6
    public function test_array_search_input_is_a_validation_error_not_a_server_error(): void
    {
        $admin = $this->createSuperAdmin(['email_verified_at' => now()]);
        $coach = $this->createCoach(['email_verified_at' => now()]);

        $this->actingAs($admin)->get(route('admin.users', ['search' => ['x']]))
            ->assertStatus(302)->assertSessionHasErrors('search');
        $this->actingAs($admin)->get(route('admin.users', ['role' => ['x']]))
            ->assertStatus(302)->assertSessionHasErrors('role');
        $this->actingAs($coach)->get(route('coach.trainees', ['search' => ['x']]))
            ->assertStatus(302)->assertSessionHasErrors('search');

        Sanctum::actingAs($coach);
        $this->getJson('/api/v1/exercises?search[]=x')->assertStatus(422)->assertJsonValidationErrors('search');
    }

    // G8
    public function test_super_admin_accounts_cannot_be_toggled_from_the_web(): void
    {
        $admin = $this->createSuperAdmin(['email_verified_at' => now()]);
        $otherAdmin = $this->createSuperAdmin();

        $this->actingAs($admin)->post(route('admin.users.toggle', $otherAdmin->id))
            ->assertRedirect()->assertSessionHas('error');

        $this->assertTrue($otherAdmin->fresh()->is_active);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'user.status_changed']);
    }
}
