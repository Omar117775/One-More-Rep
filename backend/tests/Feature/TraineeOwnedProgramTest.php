<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WorkoutAssignment;
use App\Models\WorkoutProgram;
use App\Models\WorkoutSession;
use App\Services\Training\WorkoutProgramService;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;

/**
 * PRODUCT_DECISIONS_R1 #2 (independent trainees) and #4 (cardio items in programs).
 */
class TraineeOwnedProgramTest extends FeatureTestCase
{
    use CreatesTrainingData;
    use CreatesUsers;

    protected function setUp(): void
    {
        parent::setUp();

        // Sessions are logged "2 hours ago"; pin midday so that is never the previous UTC date.
        $this->travelTo(now('UTC')->setTime(12, 0));
    }

    private function payload(int $exerciseId, array $overrides = []): array
    {
        return array_merge([
            'name' => 'My Own Plan',
            'description' => 'Self-made.',
            'days' => [
                [
                    'day_number' => 1,
                    'name' => 'Push',
                    'exercises' => [
                        [
                            'exercise_id' => $exerciseId,
                            'sort_order' => 1,
                            'target_sets' => 3,
                            'target_reps_min' => 8,
                            'target_reps_max' => 12,
                            'target_weight_kg' => 40,
                        ],
                    ],
                    'cardio_items' => [
                        ['sort_order' => 0, 'activity_type' => 'running', 'target_duration_seconds' => 1200, 'target_distance_km' => 3.5],
                    ],
                ],
            ],
        ], $overrides);
    }

    private function createOwnProgram(User $trainee, ?int $exerciseId = null): int
    {
        $exerciseId ??= $this->makeExercise()->id;
        Sanctum::actingAs($trainee);

        return (int) $this->postJson('/api/v1/trainee/programs', $this->payload($exerciseId))
            ->assertCreated()
            ->json('data.id');
    }

    private function sessionPayload(int $assignmentId, int $exerciseId, array $overrides = []): array
    {
        return array_merge([
            'assignment_id' => $assignmentId,
            'started_at' => now()->subHours(2)->toIso8601String(),
            'completed_at' => now()->subHour()->toIso8601String(),
            'sets' => [['exercise_id' => $exerciseId, 'set_number' => 1, 'weight_kg' => 40, 'reps' => 10, 'is_completed' => true]],
        ], $overrides);
    }

    public function test_independent_trainee_creates_program_and_gets_self_assignment(): void
    {
        $trainee = $this->createTrainee();
        $exercise = $this->makeExercise();
        Sanctum::actingAs($trainee);

        $this->postJson('/api/v1/trainee/programs', $this->payload($exercise->id))
            ->assertCreated()
            ->assertJsonPath('data.owner_type', 'trainee')
            ->assertJsonPath('data.trainee_owner_id', $trainee->id)
            ->assertJsonPath('data.coach_id', null)
            ->assertJsonPath('data.days.0.cardio_items.0.activity_type', 'running')
            ->assertJsonPath('data.days.0.cardio_items.0.target_duration_seconds', 1200);

        $program = WorkoutProgram::query()->ownedByTrainee($trainee->id)->firstOrFail();
        $this->assertDatabaseHas('workout_assignments', [
            'workout_program_id' => $program->id,
            'trainee_id' => $trainee->id,
            'assigned_by' => $trainee->id,
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('audit_logs', ['actor_user_id' => $trainee->id, 'action' => 'workout_program.created']);
    }

    public function test_trainee_can_create_own_programs_with_zero_one_or_two_coaches(): void
    {
        $trainee = $this->createTrainee();
        $exercise = $this->makeExercise();
        Sanctum::actingAs($trainee);

        $this->postJson('/api/v1/trainee/programs', $this->payload($exercise->id))->assertCreated();
        $this->linkCoach($this->createCoach(), $trainee);
        $this->postJson('/api/v1/trainee/programs', $this->payload($exercise->id))->assertCreated();
        $this->linkCoach($this->createCoach(), $trainee);
        $this->postJson('/api/v1/trainee/programs', $this->payload($exercise->id))->assertCreated();
        $this->assertSame(3, WorkoutProgram::query()->where('owner_type', 'trainee')->count());
    }

    public function test_trainee_with_ended_or_pending_coach_relationship_can_create(): void
    {
        $trainee = $this->createTrainee();
        $this->linkCoach($this->createCoach(), $trainee, 'ended');
        $this->linkCoach($this->createCoach(), $trainee, 'pending');
        $exercise = $this->makeExercise();
        Sanctum::actingAs($trainee);

        $this->postJson('/api/v1/trainee/programs', $this->payload($exercise->id))->assertCreated();
    }

    public function test_coach_cannot_create_via_trainee_endpoint_and_payload_cannot_set_ownership(): void
    {
        $exercise = $this->makeExercise();
        Sanctum::actingAs($this->createCoach());
        $this->postJson('/api/v1/trainee/programs', $this->payload($exercise->id))->assertForbidden();

        Sanctum::actingAs($this->createTrainee());
        $this->postJson('/api/v1/trainee/programs', $this->payload($exercise->id, ['coach_id' => 1]))->assertUnprocessable();
        $this->postJson('/api/v1/trainee/programs', $this->payload($exercise->id, ['owner_type' => 'coach']))->assertUnprocessable();
    }

    public function test_metric_target_validation_and_cardio_item_validation_apply(): void
    {
        $duration = $this->makeExercise(['name' => 'Plank', 'metric_type' => 'duration']);
        Sanctum::actingAs($this->createTrainee());

        // Reps targets are not allowed for duration exercises (M3a metric validation).
        $this->postJson('/api/v1/trainee/programs', $this->payload($duration->id))->assertUnprocessable();

        $exercise = $this->makeExercise(['name' => 'Press']);
        $noTarget = $this->payload($exercise->id);
        $noTarget['days'][0]['cardio_items'] = [['sort_order' => 0, 'activity_type' => 'running']];
        $this->postJson('/api/v1/trainee/programs', $noTarget)->assertUnprocessable();

        $badType = $this->payload($exercise->id);
        $badType['days'][0]['cardio_items'] = [['sort_order' => 0, 'activity_type' => 'flying', 'target_duration_seconds' => 60]];
        $this->postJson('/api/v1/trainee/programs', $badType)->assertUnprocessable();

        $dupe = $this->payload($exercise->id);
        $dupe['days'][0]['cardio_items'] = [
            ['sort_order' => 0, 'activity_type' => 'running', 'target_duration_seconds' => 60],
            ['sort_order' => 0, 'activity_type' => 'cycling', 'target_duration_seconds' => 60],
        ];
        $this->postJson('/api/v1/trainee/programs', $dupe)->assertUnprocessable();
    }

    public function test_only_the_owner_can_see_or_change_the_program(): void
    {
        $owner = $this->createTrainee();
        $other = $this->createTrainee();
        $programId = $this->createOwnProgram($owner);

        Sanctum::actingAs($owner);
        $this->getJson('/api/v1/trainee/programs')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/v1/trainee/programs/{$programId}")->assertOk();

        Sanctum::actingAs($other);
        $this->getJson('/api/v1/trainee/programs')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/trainee/programs/{$programId}")->assertNotFound();
        $this->patchJson("/api/v1/trainee/programs/{$programId}", ['name' => 'Hijacked'])->assertNotFound();
        $this->deleteJson("/api/v1/trainee/programs/{$programId}")->assertNotFound();

        $ownerAssignment = WorkoutAssignment::query()->where('workout_program_id', $programId)->firstOrFail();
        $this->getJson("/api/v1/trainee/assignments/{$ownerAssignment->id}")->assertNotFound();
        $this->assertSame('My Own Plan', WorkoutProgram::findOrFail($programId)->name);
    }

    public function test_coach_never_sees_trainee_owned_program_even_for_current_trainee(): void
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $programId = $this->createOwnProgram($trainee);
        $assignment = WorkoutAssignment::query()->where('workout_program_id', $programId)->firstOrFail();
        // The trainee gains this coach afterwards.
        $this->linkCoach($coach, $trainee);

        Sanctum::actingAs($coach);
        $this->getJson("/api/v1/coach/programs/{$programId}")->assertNotFound();
        $this->patchJson("/api/v1/coach/programs/{$programId}", ['name' => 'Mine now'])->assertNotFound();
        $this->deleteJson("/api/v1/coach/programs/{$programId}")->assertNotFound();
        $this->postJson("/api/v1/coach/programs/{$programId}/assignments", [
            'trainee_id' => $trainee->id,
            'starts_on' => now()->toDateString(),
        ])->assertNotFound();
        $this->getJson('/api/v1/coach/programs')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/coach/assignments')->assertOk()->assertJsonCount(0, 'data');
        $this->postJson("/api/v1/coach/assignments/{$assignment->id}/end")->assertNotFound();
        $this->postJson("/api/v1/coach/trainees/{$trainee->id}/schedule/generate", [
            'assignment_id' => $assignment->id,
            'from' => now()->toDateString(),
            'to' => now()->addDays(3)->toDateString(),
        ])->assertNotFound();
    }

    public function test_coach_endpoints_hide_sessions_and_analytics_from_trainee_owned_programs(): void
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $exercise = $this->makeExercise();
        $programId = $this->createOwnProgram($trainee, $exercise->id);
        $assignment = WorkoutAssignment::query()->where('workout_program_id', $programId)->firstOrFail();

        $this->postJson('/api/v1/trainee/sessions', $this->sessionPayload($assignment->id, $exercise->id))->assertCreated();
        $sessionId = WorkoutSession::query()->firstOrFail()->id;
        $this->linkCoach($coach, $trainee);

        Sanctum::actingAs($coach);
        $this->getJson("/api/v1/coach/trainees/{$trainee->id}/workouts")->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/coach/trainees/{$trainee->id}/workouts/{$sessionId}")->assertNotFound();
        $this->getJson("/api/v1/coach/trainees/{$trainee->id}/personal-records")->assertOk()->assertJsonCount(0, 'data');

        $from = now()->subDays(3)->toDateString();
        $to = now()->toDateString();
        $this->getJson("/api/v1/coach/trainees/{$trainee->id}/analytics?from={$from}&to={$to}")
            ->assertOk()
            ->assertJsonPath('data.workouts.sessions', 0);
    }

    public function test_trainee_keeps_read_and_log_access_after_gaining_a_coach(): void
    {
        $trainee = $this->createTrainee();
        $exercise = $this->makeExercise();
        $programId = $this->createOwnProgram($trainee, $exercise->id);
        $assignment = WorkoutAssignment::query()->where('workout_program_id', $programId)->firstOrFail();

        $this->linkCoach($this->createCoach(), $trainee);
        Sanctum::actingAs($trainee);

        $this->getJson("/api/v1/trainee/programs/{$programId}")->assertOk()->assertJsonPath('data.days.0.name', 'Push');
        $this->getJson("/api/v1/trainee/assignments/{$assignment->id}")->assertOk()->assertJsonPath('data.program.owner_type', 'trainee');
        $this->postJson('/api/v1/trainee/sessions', $this->sessionPayload($assignment->id, $exercise->id))->assertCreated();
        $this->patchJson("/api/v1/trainee/programs/{$programId}", ['name' => 'Renamed'])->assertOk()->assertJsonPath('data.name', 'Renamed');
        // ...and may still author new ones (I-8 withdrawn).
        $this->postJson('/api/v1/trainee/programs', $this->payload($exercise->id))->assertCreated();
    }

    public function test_own_days_stay_editable_after_logging_and_deactivation_blocks_new_sessions(): void
    {
        $trainee = $this->createTrainee();
        $exercise = $this->makeExercise();
        $programId = $this->createOwnProgram($trainee, $exercise->id);
        $assignment = WorkoutAssignment::query()->where('workout_program_id', $programId)->firstOrFail();

        // No sessions yet: days may be replaced (and cardio items replaced with them).
        $replacement = $this->payload($exercise->id)['days'];
        $replacement[0]['cardio_items'] = [['sort_order' => 0, 'activity_type' => 'cycling', 'target_distance_km' => 10]];
        $this->patchJson("/api/v1/trainee/programs/{$programId}", ['days' => $replacement])
            ->assertOk()
            ->assertJsonPath('data.days.0.cardio_items.0.activity_type', 'cycling');

        $this->postJson('/api/v1/trainee/sessions', $this->sessionPayload($assignment->id, $exercise->id))->assertCreated();
        // P5: an own plan stays editable after sessions exist (day rows kept, logged sets untouched).
        $this->patchJson("/api/v1/trainee/programs/{$programId}", ['days' => $replacement])->assertOk();
        $this->assertDatabaseCount('workout_sets', 1);

        $this->deleteJson("/api/v1/trainee/programs/{$programId}")->assertOk()->assertJsonPath('data.is_active', false);
        $this->postJson('/api/v1/trainee/sessions', $this->sessionPayload($assignment->id, $exercise->id))->assertUnprocessable();
        $this->assertDatabaseHas('workout_programs', ['id' => $programId]);
    }

    public function test_other_trainee_cannot_log_against_a_trainee_owned_assignment(): void
    {
        $owner = $this->createTrainee();
        $other = $this->createTrainee();
        $exercise = $this->makeExercise();
        $programId = $this->createOwnProgram($owner, $exercise->id);
        $assignment = WorkoutAssignment::query()->where('workout_program_id', $programId)->firstOrFail();

        Sanctum::actingAs($other);
        $this->postJson('/api/v1/trainee/sessions', $this->sessionPayload($assignment->id, $exercise->id))->assertUnprocessable();
    }

    public function test_unauthenticated_and_wrong_role_are_rejected(): void
    {
        $this->getJson('/api/v1/trainee/programs')->assertUnauthorized();
        Sanctum::actingAs($this->createCoach());
        $this->getJson('/api/v1/trainee/programs')->assertForbidden();
    }

    public function test_coach_program_accepts_cardio_items_and_exposes_them_to_the_assigned_trainee(): void
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $this->linkCoach($coach, $trainee);
        $exercise = $this->makeExercise();

        Sanctum::actingAs($coach);
        $programId = (int) $this->postJson('/api/v1/coach/programs', $this->payload($exercise->id))
            ->assertCreated()
            ->assertJsonPath('data.owner_type', 'coach')
            ->assertJsonPath('data.days.0.cardio_items.0.target_distance_km', '3.50')
            ->json('data.id');

        $this->postJson("/api/v1/coach/programs/{$programId}/assignments", [
            'trainee_id' => $trainee->id,
            'starts_on' => now()->toDateString(),
        ])->assertCreated();

        Sanctum::actingAs($trainee);
        $this->getJson('/api/v1/trainee/assignments')->assertOk()
            ->assertJsonPath('data.0.program.days.0.cardio_items.0.activity_type', 'running');
    }

    public function test_relationship_end_leaves_trainee_owned_assignments_untouched(): void
    {
        $trainee = $this->createTrainee();
        $coach = $this->createCoach();
        $programId = $this->createOwnProgram($trainee);
        $relationship = $this->linkCoach($coach, $trainee);

        app(WorkoutProgramService::class)->endActiveForRelationship(null, $coach->id, $trainee->id);
        $relationship->update(['status' => 'ended', 'ended_at' => now()]);

        $this->assertDatabaseHas('workout_assignments', ['workout_program_id' => $programId, 'status' => 'active']);
    }
}
