<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\BodyMeasurement;
use App\Models\CardioSession;
use App\Models\Exercise;
use App\Models\PersonalRecord;
use App\Models\User;
use App\Models\WorkoutAssignment;
use App\Models\WorkoutDayExercise;
use App\Models\WorkoutSession;
use App\Services\Training\AnalyticsService;
use App\Services\Training\PersonalRecordService;
use Carbon\CarbonImmutable;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;

/**
 * M3a: exercise metric types, soft deletes of trainee logs, and personal records.
 */
class TrainingModelV2Test extends FeatureTestCase
{
    use CreatesTrainingData;
    use CreatesUsers;

    /**
     * @return array{coach: User, trainee: User, assignment: WorkoutAssignment, lift: Exercise, bodyweight: Exercise, timed: Exercise, distance: Exercise}
     */
    private function context(): array
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $this->linkCoach($coach, $trainee);
        $lift = $this->makeExercise(['name' => 'Bench', 'is_public' => true]);
        $program = $this->makeProgram($coach, $lift);
        $day = $program->days->first();

        $extra = [
            'bodyweight' => $this->makeExercise(['name' => 'Pull Up', 'equipment' => 'bodyweight', 'metric_type' => 'bodyweight_reps']),
            'timed' => $this->makeExercise(['name' => 'Plank', 'metric_type' => 'duration']),
            'distance' => $this->makeExercise(['name' => 'Row Erg', 'metric_type' => 'distance_duration']),
        ];

        $order = 1;
        foreach ($extra as $exercise) {
            WorkoutDayExercise::create([
                'workout_program_day_id' => $day->id,
                'exercise_id' => $exercise->id,
                'sort_order' => $order++,
                'target_sets' => 3,
                'target_reps_min' => null,
                'target_reps_max' => null,
            ]);
        }

        $assignment = $this->makeAssignment($coach, $trainee, $program);

        return ['coach' => $coach, 'trainee' => $trainee, 'assignment' => $assignment, 'lift' => $lift, ...$extra];
    }

    private function postSession(array $context, array $sets, array $overrides = [])
    {
        return $this->postJson('/api/v1/trainee/sessions', array_merge([
            'assignment_id' => $context['assignment']->id,
            'started_at' => now()->subHours(2)->toIso8601String(),
            'completed_at' => now()->subHour()->toIso8601String(),
            'sets' => $sets,
        ], $overrides));
    }

    // ---- Metric types ------------------------------------------------------------------

    public function test_exercise_metric_type_defaults_and_backfill_semantics(): void
    {
        $this->assertSame('weight_reps', $this->makeExercise()->fresh()->metric_type->value);
    }

    public function test_set_snapshots_metric_type_and_accepts_valid_fields_per_type(): void
    {
        $c = $this->context();
        Sanctum::actingAs($c['trainee']);

        $this->postSession($c, [
            ['exercise_id' => $c['lift']->id, 'set_number' => 1, 'weight_kg' => 80, 'reps' => 5],
            ['exercise_id' => $c['bodyweight']->id, 'set_number' => 1, 'reps' => 10, 'added_load_kg' => 10],
            ['exercise_id' => $c['timed']->id, 'set_number' => 1, 'duration_seconds' => 60],
            ['exercise_id' => $c['distance']->id, 'set_number' => 1, 'duration_seconds' => 1200, 'distance_km' => 4.5],
        ])->assertStatus(201)->assertJsonCount(4, 'data.sets');

        $this->assertDatabaseHas('workout_sets', ['exercise_id' => $c['bodyweight']->id, 'metric_type' => 'bodyweight_reps', 'added_load_kg' => 10]);
        $this->assertDatabaseHas('workout_sets', ['exercise_id' => $c['timed']->id, 'metric_type' => 'duration', 'reps' => null, 'duration_seconds' => 60]);
        $this->assertDatabaseHas('workout_sets', ['exercise_id' => $c['distance']->id, 'metric_type' => 'distance_duration']);
        $this->assertDatabaseHas('workout_sets', ['exercise_id' => $c['lift']->id, 'metric_type' => 'weight_reps']);
    }

    public function test_snapshot_survives_later_exercise_metric_change_rejection(): void
    {
        $c = $this->context();
        Sanctum::actingAs($c['trainee']);
        $this->postSession($c, [['exercise_id' => $c['lift']->id, 'set_number' => 1, 'weight_kg' => 80, 'reps' => 5]])->assertStatus(201);

        Sanctum::actingAs($this->createSuperAdmin());
        $this->patchJson("/api/v1/admin/exercises/{$c['lift']->id}", ['metric_type' => 'duration'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['metric_type']);

        $this->assertSame('weight_reps', $c['lift']->fresh()->metric_type->value);
    }

    public function test_metric_validation_rejects_missing_and_prohibited_fields(): void
    {
        $c = $this->context();
        Sanctum::actingAs($c['trainee']);

        // weight_reps needs reps and rejects duration.
        $this->postSession($c, [['exercise_id' => $c['lift']->id, 'set_number' => 1, 'weight_kg' => 50, 'duration_seconds' => 30]])
            ->assertStatus(422)->assertJsonValidationErrors(['sets.0.reps', 'sets.0.duration_seconds']);

        // bodyweight_reps rejects weight_kg (use added_load_kg).
        $this->postSession($c, [['exercise_id' => $c['bodyweight']->id, 'set_number' => 1, 'reps' => 5, 'weight_kg' => 20]])
            ->assertStatus(422)->assertJsonValidationErrors(['sets.0.weight_kg']);

        // duration needs duration_seconds and rejects reps/distance.
        $this->postSession($c, [['exercise_id' => $c['timed']->id, 'set_number' => 1, 'reps' => 5, 'distance_km' => 1]])
            ->assertStatus(422)->assertJsonValidationErrors(['sets.0.duration_seconds', 'sets.0.reps', 'sets.0.distance_km']);

        // distance_duration needs both.
        $this->postSession($c, [['exercise_id' => $c['distance']->id, 'set_number' => 1, 'duration_seconds' => 600]])
            ->assertStatus(422)->assertJsonValidationErrors(['sets.0.distance_km']);

        // ranges
        $this->postSession($c, [['exercise_id' => $c['timed']->id, 'set_number' => 1, 'duration_seconds' => 90000]])
            ->assertStatus(422)->assertJsonValidationErrors(['sets.0.duration_seconds']);

        $this->assertDatabaseCount('workout_sessions', 0);
    }

    public function test_session_update_validates_metric_fields_too(): void
    {
        $c = $this->context();
        Sanctum::actingAs($c['trainee']);
        $id = $this->postSession($c, [['exercise_id' => $c['lift']->id, 'set_number' => 1, 'weight_kg' => 80, 'reps' => 5]])->json('data.id');

        $this->patchJson("/api/v1/trainee/sessions/{$id}", [
            'sets' => [['exercise_id' => $c['timed']->id, 'set_number' => 1, 'reps' => 5]],
        ])->assertStatus(422);
    }

    public function test_admin_can_create_exercise_with_metric_type_and_api_exposes_it(): void
    {
        Sanctum::actingAs($this->createSuperAdmin());

        $this->postJson('/api/v1/admin/exercises', ['name' => 'Wall Sit', 'muscle_group' => 'legs', 'metric_type' => 'duration'])
            ->assertStatus(201)->assertJsonPath('data.metric_type', 'duration');

        $this->postJson('/api/v1/admin/exercises', ['name' => 'Bad Type', 'muscle_group' => 'legs', 'metric_type' => 'nope'])
            ->assertStatus(422)->assertJsonValidationErrors(['metric_type']);

        $this->postJson('/api/v1/admin/exercises', ['name' => 'Default Type', 'muscle_group' => 'legs'])
            ->assertStatus(201)->assertJsonPath('data.metric_type', 'weight_reps');
    }

    public function test_admin_can_change_metric_type_when_no_sets_exist(): void
    {
        $exercise = $this->makeExercise(['name' => 'Unused']);
        Sanctum::actingAs($this->createSuperAdmin());

        $this->patchJson("/api/v1/admin/exercises/{$exercise->id}", ['metric_type' => 'duration'])
            ->assertOk()->assertJsonPath('data.metric_type', 'duration');
    }

    public function test_admin_web_form_accepts_metric_type(): void
    {
        $admin = $this->createSuperAdmin();

        $this->actingAs($admin)->post('/admin/exercises', ['name' => 'Farmer Walk', 'muscle_group' => 'core', 'metric_type' => 'distance_duration'])
            ->assertRedirect('/admin/exercises');

        $this->assertSame('distance_duration', Exercise::where('name', 'Farmer Walk')->firstOrFail()->metric_type->value);
        $this->actingAs($admin)->get('/admin/exercises/create')->assertOk()->assertSee('metric_type', false);
    }

    public function test_program_targets_are_validated_against_metric_type(): void
    {
        $coach = $this->createCoach();
        $lift = $this->makeExercise(['name' => 'Squat']);
        $timed = $this->makeExercise(['name' => 'Plank', 'metric_type' => 'duration']);
        Sanctum::actingAs($coach);

        $program = fn (array $exercise) => [
            'name' => 'Mixed',
            'days' => [['day_number' => 1, 'name' => 'Day A', 'exercises' => [[...$exercise, 'sort_order' => 0, 'target_sets' => 3]]]],
        ];

        $this->postJson('/api/v1/coach/programs', $program(['exercise_id' => $timed->id, 'target_reps_min' => 5, 'target_reps_max' => 8]))
            ->assertStatus(422);
        $this->postJson('/api/v1/coach/programs', $program(['exercise_id' => $lift->id, 'target_duration_seconds' => 60]))
            ->assertStatus(422);
        $this->postJson('/api/v1/coach/programs', $program(['exercise_id' => $timed->id]))
            ->assertStatus(422);

        $this->postJson('/api/v1/coach/programs', $program(['exercise_id' => $timed->id, 'target_duration_seconds' => 45]))
            ->assertStatus(201)
            ->assertJsonPath('data.days.0.exercises.0.target_duration_seconds', 45);
        $this->postJson('/api/v1/coach/programs', $program(['exercise_id' => $lift->id, 'target_reps_min' => 5, 'target_reps_max' => 8]))
            ->assertStatus(201);
    }

    // ---- Soft deletes ------------------------------------------------------------------

    public function test_session_delete_is_soft_and_excluded_everywhere(): void
    {
        $c = $this->context();
        $session = $this->makeSession($c['trainee'], $c['assignment'], [], [
            ['exercise_id' => $c['lift']->id, 'set_number' => 1, 'weight_kg' => 100, 'reps' => 5],
        ]);

        Sanctum::actingAs($c['trainee']);
        $this->deleteJson("/api/v1/trainee/sessions/{$session->id}")->assertNoContent();

        $this->assertSoftDeleted('workout_sessions', ['id' => $session->id]);
        $this->assertDatabaseHas('workout_sessions', ['id' => $session->id, 'deleted_by' => $c['trainee']->id]);
        $this->assertDatabaseCount('workout_sets', 1);
        $audit = AuditLog::where('action', 'workout_session.deleted')->firstOrFail();
        $this->assertSame($c['trainee']->id, $audit->actor_user_id);
        $this->assertSame($session->id, (int) $audit->entity_id);

        $this->getJson('/api/v1/trainee/sessions')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/trainee/sessions/{$session->id}")->assertNotFound();
        $this->deleteJson("/api/v1/trainee/sessions/{$session->id}")->assertNotFound();

        Sanctum::actingAs($c['coach']);
        $this->getJson("/api/v1/coach/trainees/{$c['trainee']->id}/workouts")->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/coach/trainees/{$c['trainee']->id}/workouts/{$session->id}")->assertNotFound();

        $overview = app(AnalyticsService::class)->forTrainee($c['trainee'], CarbonImmutable::now()->subWeek(), CarbonImmutable::now());
        $this->assertSame(0, $overview['workouts']['sessions']);

        $this->actingAs($c['coach'])->get('/coach/dashboard')->assertOk()->assertViewHas('recentSessions', fn ($s) => $s->isEmpty());
        $this->actingAs($this->createSuperAdmin())->get('/admin/dashboard')->assertOk()->assertViewHas('totalSessionsLogged', 0);
    }

    public function test_cardio_and_measurement_deletes_are_soft_and_excluded(): void
    {
        $c = $this->context();
        $cardio = $this->makeCardio($c['trainee']);
        $measurement = BodyMeasurement::create(['trainee_id' => $c['trainee']->id, 'weight_kg' => 80, 'measured_on' => now()->toDateString()]);

        Sanctum::actingAs($c['trainee']);
        $this->deleteJson("/api/v1/trainee/cardio/{$cardio->id}")->assertNoContent();
        $this->deleteJson("/api/v1/trainee/progress/{$measurement->id}")->assertNoContent();

        $this->assertSoftDeleted('cardio_sessions', ['id' => $cardio->id]);
        $this->assertSoftDeleted('body_measurements', ['id' => $measurement->id]);
        $this->assertDatabaseHas('cardio_sessions', ['id' => $cardio->id, 'deleted_by' => $c['trainee']->id]);
        $this->assertDatabaseHas('body_measurements', ['id' => $measurement->id, 'deleted_by' => $c['trainee']->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'cardio_session.deleted', 'entity_id' => $cardio->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'body_measurement.deleted', 'entity_id' => $measurement->id]);

        $this->getJson('/api/v1/trainee/cardio')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/trainee/progress')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/trainee/cardio/{$cardio->id}")->assertNotFound();

        Sanctum::actingAs($c['coach']);
        $this->getJson("/api/v1/coach/trainees/{$c['trainee']->id}/cardio")->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/coach/trainees/{$c['trainee']->id}/progress")->assertOk()->assertJsonCount(0, 'data');

        $overview = app(AnalyticsService::class)->forTrainee($c['trainee'], CarbonImmutable::now()->subWeek(), CarbonImmutable::now()->addDay());
        $this->assertSame(0, $overview['cardio']['sessions']);
        $this->assertFalse($overview['body']['has_data']);

        $this->assertSame(1, CardioSession::withTrashed()->count());
    }

    public function test_other_trainee_cannot_delete_someone_elses_session(): void
    {
        $c = $this->context();
        $session = $this->makeSession($c['trainee'], $c['assignment'], [], [
            ['exercise_id' => $c['lift']->id, 'set_number' => 1, 'weight_kg' => 100, 'reps' => 5],
        ]);

        Sanctum::actingAs($this->createTrainee());
        $this->deleteJson("/api/v1/trainee/sessions/{$session->id}")->assertNotFound();
        $this->assertNull(WorkoutSession::find($session->id)->deleted_at);
    }

    // ---- Personal records --------------------------------------------------------------

    private function records(User $trainee, ?int $exerciseId = null)
    {
        return PersonalRecord::where('trainee_id', $trainee->id)
            ->when($exerciseId, fn ($q) => $q->where('exercise_id', $exerciseId))
            ->get()->keyBy(fn ($r) => $r->record_type->value);
    }

    public function test_pr_created_on_session_completion_with_epley_and_source_refs(): void
    {
        $c = $this->context();
        Sanctum::actingAs($c['trainee']);

        $id = $this->postSession($c, [
            ['exercise_id' => $c['lift']->id, 'set_number' => 1, 'weight_kg' => 100, 'reps' => 5],
            ['exercise_id' => $c['lift']->id, 'set_number' => 2, 'weight_kg' => 90, 'reps' => 10],
            ['exercise_id' => $c['bodyweight']->id, 'set_number' => 1, 'reps' => 12],
            ['exercise_id' => $c['bodyweight']->id, 'set_number' => 2, 'reps' => 15, 'added_load_kg' => 10],
        ])->assertStatus(201)->json('data.id');

        $lift = $this->records($c['trainee'], $c['lift']->id);
        $this->assertEquals(100, $lift['max_weight']->value);
        // Epley: 100*(1+5/30)=116.67 vs 90*(1+10/30)=120.00
        $this->assertEquals(120.00, $lift['estimated_1rm']->value);
        $this->assertSame(10, $lift['estimated_1rm']->reps);
        $this->assertSame($id, $lift['max_weight']->workout_session_id);
        $this->assertNotNull($lift['max_weight']->workout_set_id);

        $bw = $this->records($c['trainee'], $c['bodyweight']->id);
        $this->assertCount(1, $bw);
        $this->assertEquals(12, $bw['max_bodyweight_reps']->value, 'weighted pull-ups must not count as bodyweight reps');

        $this->getJson('/api/v1/trainee/personal-records')->assertOk()->assertJsonCount(3, 'data');
        $this->getJson("/api/v1/trainee/personal-records?exercise_id={$c['bodyweight']->id}")->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_epley_only_applies_to_one_to_twelve_reps(): void
    {
        $this->assertEquals(110.0, PersonalRecordService::epley(100, 3));

        $c = $this->context();
        Sanctum::actingAs($c['trainee']);
        $this->postSession($c, [['exercise_id' => $c['lift']->id, 'set_number' => 1, 'weight_kg' => 60, 'reps' => 13]])->assertStatus(201);
        $r = $this->records($c['trainee'], $c['lift']->id);
        $this->assertArrayHasKey('max_weight', $r->all());
        $this->assertArrayNotHasKey('estimated_1rm', $r->all());

        $this->postSession($c, [['exercise_id' => $c['lift']->id, 'set_number' => 1, 'weight_kg' => 60, 'reps' => 12]], ['started_at' => now()->subHours(5)->toIso8601String(), 'completed_at' => now()->subHours(4)->toIso8601String()])->assertStatus(201);
        $this->assertEquals(84.0, $this->records($c['trainee'], $c['lift']->id)['estimated_1rm']->value);
    }

    public function test_recalculation_is_idempotent_and_ignores_incomplete_sets_and_sessions(): void
    {
        $c = $this->context();
        $this->makeSession($c['trainee'], $c['assignment'], [], [
            ['exercise_id' => $c['lift']->id, 'set_number' => 1, 'weight_kg' => 100, 'reps' => 5],
            ['exercise_id' => $c['lift']->id, 'set_number' => 2, 'weight_kg' => 200, 'reps' => 5, 'is_completed' => false],
        ]);
        $this->makeSession($c['trainee'], $c['assignment'], ['completed_at' => null], [
            ['exercise_id' => $c['lift']->id, 'set_number' => 1, 'weight_kg' => 300, 'reps' => 5],
        ]);

        $service = app(PersonalRecordService::class);
        $service->recalculate($c['trainee']->id, $c['lift']->id);
        $service->recalculate($c['trainee']->id, $c['lift']->id);

        $this->assertSame(2, PersonalRecord::count());
        $this->assertEquals(100, $this->records($c['trainee'])['max_weight']->value);
    }

    public function test_pr_recalculated_after_session_delete_and_set_update(): void
    {
        $c = $this->context();
        Sanctum::actingAs($c['trainee']);

        $big = $this->postSession($c, [['exercise_id' => $c['lift']->id, 'set_number' => 1, 'weight_kg' => 140, 'reps' => 3]])->json('data.id');
        $small = $this->postSession($c, [['exercise_id' => $c['lift']->id, 'set_number' => 1, 'weight_kg' => 100, 'reps' => 5]], [
            'started_at' => now()->subHours(6)->toIso8601String(), 'completed_at' => now()->subHours(5)->toIso8601String(),
        ])->json('data.id');
        $this->assertEquals(140, $this->records($c['trainee'])['max_weight']->value);

        // Editing the set downward moves the PR to the other session.
        $this->patchJson("/api/v1/trainee/sessions/{$big}", ['sets' => [['exercise_id' => $c['lift']->id, 'set_number' => 1, 'weight_kg' => 90, 'reps' => 3]]])->assertOk();
        $this->assertEquals(100, $this->records($c['trainee'])['max_weight']->value);
        $this->assertSame($small, $this->records($c['trainee'])['max_weight']->workout_session_id);

        // Reopening a session removes it from PR calculation.
        $this->patchJson("/api/v1/trainee/sessions/{$small}", ['completed_at' => null])->assertOk();
        $this->assertEquals(90, $this->records($c['trainee'])['max_weight']->value);

        // Soft-deleting the last qualifying session removes all records for the exercise.
        $this->deleteJson("/api/v1/trainee/sessions/{$big}")->assertNoContent();
        $this->assertSame(0, PersonalRecord::count());
    }

    public function test_soft_deleted_session_never_qualifies_for_pr(): void
    {
        $c = $this->context();
        $session = $this->makeSession($c['trainee'], $c['assignment'], [], [
            ['exercise_id' => $c['lift']->id, 'set_number' => 1, 'weight_kg' => 100, 'reps' => 5],
        ]);
        $session->softDeleteBy($c['trainee']->id);

        app(PersonalRecordService::class)->recalculate($c['trainee']->id, $c['lift']->id);
        $this->assertSame(0, PersonalRecord::count());
    }

    public function test_personal_record_authorization(): void
    {
        $c = $this->context();
        Sanctum::actingAs($c['trainee']);
        $this->postSession($c, [['exercise_id' => $c['lift']->id, 'set_number' => 1, 'weight_kg' => 100, 'reps' => 5]])->assertStatus(201);

        // Another trainee sees nothing of it.
        Sanctum::actingAs($this->createTrainee());
        $this->getJson('/api/v1/trainee/personal-records')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/coach/trainees/{$c['trainee']->id}/personal-records")->assertForbidden();

        // Assigned coach can read.
        Sanctum::actingAs($c['coach']);
        $this->getJson("/api/v1/coach/trainees/{$c['trainee']->id}/personal-records")->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/trainee/personal-records')->assertForbidden();

        // Unassigned coach is denied.
        Sanctum::actingAs($this->createCoach());
        $this->getJson("/api/v1/coach/trainees/{$c['trainee']->id}/personal-records")->assertForbidden();

        // Coach whose relationship ended is denied.
        $ended = $this->createCoach();
        $this->linkCoach($ended, $c['trainee'], 'ended');
        Sanctum::actingAs($ended);
        $this->getJson("/api/v1/coach/trainees/{$c['trainee']->id}/personal-records")->assertForbidden();

        // Admin has no trainee personal-record route.
        Sanctum::actingAs($this->createSuperAdmin());
        $this->getJson('/api/v1/trainee/personal-records')->assertForbidden();
        $this->getJson("/api/v1/coach/trainees/{$c['trainee']->id}/personal-records")->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/trainee/personal-records')->assertUnauthorized();
    }

    public function test_coach_only_sees_prs_sourced_from_own_programs(): void
    {
        $c = $this->context();
        $otherCoach = $this->createCoach();
        $this->linkCoach($otherCoach, $c['trainee'], 'ended');
        $otherLift = $this->makeExercise(['name' => 'Other Lift']);
        $otherProgram = $this->makeProgram($otherCoach, $otherLift);
        $otherAssignment = $this->makeAssignment($otherCoach, $c['trainee'], $otherProgram);

        $this->makeSession($c['trainee'], $otherAssignment, [], [['exercise_id' => $otherLift->id, 'set_number' => 1, 'weight_kg' => 50, 'reps' => 5]]);
        app(PersonalRecordService::class)->recalculate($c['trainee']->id, $otherLift->id);

        Sanctum::actingAs($c['coach']);
        $this->getJson("/api/v1/coach/trainees/{$c['trainee']->id}/personal-records")->assertOk()->assertJsonCount(0, 'data');
    }

    // ---- Legacy coach-private exercises (#19) -------------------------------------------

    public function test_legacy_private_exercise_is_read_only_and_creator_only(): void
    {
        $creator = $this->createCoach();
        $other = $this->createCoach();
        $legacy = $this->makeExercise(['name' => 'Legacy Move', 'is_public' => false, 'created_by' => $creator->id], $creator);

        Sanctum::actingAs($creator);
        $this->getJson("/api/v1/exercises/{$legacy->id}")->assertOk();
        $this->patchJson("/api/v1/exercises/{$legacy->id}", ['is_public' => true])->assertStatus(405);
        $this->patchJson("/api/v1/admin/exercises/{$legacy->id}", ['is_public' => true])->assertForbidden();
        $this->deleteJson("/api/v1/admin/exercises/{$legacy->id}")->assertForbidden();

        Sanctum::actingAs($other);
        $this->getJson("/api/v1/exercises/{$legacy->id}")->assertForbidden();
        $this->getJson('/api/v1/exercises?per_page=50')->assertOk()->assertJsonMissing(['id' => $legacy->id]);
        $this->patchJson("/api/v1/admin/exercises/{$legacy->id}", ['is_public' => true])->assertForbidden();

        $this->assertFalse($legacy->fresh()->is_public);
    }
}
