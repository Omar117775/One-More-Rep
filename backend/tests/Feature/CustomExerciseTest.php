<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Exercise;
use App\Models\User;
use App\Models\WorkoutAssignment;
use App\Models\WorkoutDayExercise;
use App\Services\Training\CustomExerciseService;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;

/** P5 independent workouts: a trainee's private manual exercises and manual-exercise plans. */
class CustomExerciseTest extends FeatureTestCase
{
    use CreatesTrainingData;
    use CreatesUsers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now('UTC')->setTime(12, 0));
    }

    private function custom(User $trainee, string $name = 'Sandbag Carry', array $extra = []): int
    {
        Sanctum::actingAs($trainee);

        return (int) $this->postJson('/api/v1/trainee/exercises/custom', ['name' => $name, ...$extra])
            ->assertCreated()->json('data.id');
    }

    private function row(array $overrides = []): array
    {
        return array_merge(['sort_order' => 0, 'target_sets' => 3, 'target_reps' => 10, 'rest_seconds' => 60, 'notes' => 'slow'], $overrides);
    }

    private function plan(array $exercises, array $overrides = []): array
    {
        return array_merge([
            'name' => 'My Plan',
            'days' => [['day_number' => 1, 'name' => 'Day A', 'exercises' => $exercises]],
        ], $overrides);
    }

    public function test_crud_defaults_and_audit(): void
    {
        $trainee = $this->createTrainee();
        Sanctum::actingAs($trainee);

        $response = $this->postJson('/api/v1/trainee/exercises/custom', ['name' => '  Tire Flip  ', 'notes' => 'Heavy'])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Tire Flip')
            ->assertJsonPath('data.metric_type', 'weight_reps')
            ->assertJsonPath('data.muscle_group', 'full_body')
            ->assertJsonPath('data.notes', 'Heavy')
            ->assertJsonPath('data.is_custom', true);
        $id = $response->json('data.id');

        $this->assertDatabaseHas('exercises', ['id' => $id, 'created_by' => $trainee->id, 'is_public' => false]);

        $this->patchJson("/api/v1/trainee/exercises/custom/{$id}", ['name' => 'Tire Flips', 'metric_type' => 'duration'])
            ->assertOk()->assertJsonPath('data.name', 'Tire Flips')->assertJsonPath('data.metric_type', 'duration');
        $this->getJson('/api/v1/trainee/exercises/custom')->assertOk()->assertJsonCount(1, 'data');

        $this->deleteJson("/api/v1/trainee/exercises/custom/{$id}")->assertOk()->assertJsonPath('data.outcome', 'deleted');
        $this->assertDatabaseMissing('exercises', ['id' => $id]);
        $this->getJson('/api/v1/trainee/exercises/custom')->assertOk()->assertJsonCount(0, 'data');

        foreach (['custom_exercise.created', 'custom_exercise.updated', 'custom_exercise.deleted'] as $action) {
            $this->assertSame(1, AuditLog::where('action', $action)->where('actor_user_id', $trainee->id)->count(), $action);
        }
    }

    public function test_validation_and_duplicate_names(): void
    {
        $trainee = $this->createTrainee();
        $this->custom($trainee, 'Yoke Walk');

        $this->postJson('/api/v1/trainee/exercises/custom', ['name' => 'x'])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson('/api/v1/trainee/exercises/custom', ['name' => str_repeat('a', 81)])->assertUnprocessable();
        $this->postJson('/api/v1/trainee/exercises/custom', ['name' => 'yoke WALK'])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson('/api/v1/trainee/exercises/custom', ['name' => 'Ok Name', 'metric_type' => 'nope'])->assertUnprocessable();
        $this->postJson('/api/v1/trainee/exercises/custom', ['name' => 'Ok Name', 'is_public' => true])->assertUnprocessable();
        $this->postJson('/api/v1/trainee/exercises/custom', ['name' => 'Ok Name', 'created_by' => 1])->assertUnprocessable();
    }

    public function test_same_name_as_public_catalog_is_allowed_and_catalog_is_unaffected(): void
    {
        $trainee = $this->createTrainee();
        $public = $this->makeExercise(['name' => 'Barbell Bench Press']);
        $id = $this->custom($trainee, 'barbell bench press');

        $this->assertNotSame($public->id, $id);
        $this->assertSame(1, Exercise::where('is_public', true)->count());
    }

    public function test_other_trainee_gets_404_and_coach_is_forbidden_without_oracle(): void
    {
        $owner = $this->createTrainee();
        $other = $this->createTrainee();
        $coach = $this->createCoach();
        $id = $this->custom($owner);

        Sanctum::actingAs($other);
        $this->patchJson("/api/v1/trainee/exercises/custom/{$id}", ['name' => 'Hijack'])->assertNotFound();
        $this->patchJson('/api/v1/trainee/exercises/custom/999999', ['name' => 'Hijack'])->assertNotFound();
        $this->patchJson("/api/v1/trainee/exercises/custom/{$id}", ['name' => ''])->assertNotFound(); // no validation oracle
        $this->deleteJson("/api/v1/trainee/exercises/custom/{$id}")->assertNotFound();
        $this->getJson("/api/v1/exercises/{$id}")->assertNotFound();
        $this->getJson('/api/v1/exercises/999999')->assertNotFound();
        $this->getJson('/api/v1/trainee/exercises/custom')->assertOk()->assertJsonCount(0, 'data');

        Sanctum::actingAs($coach);
        $this->getJson('/api/v1/trainee/exercises/custom')->assertForbidden();
        $this->patchJson("/api/v1/trainee/exercises/custom/{$id}", ['name' => 'Hijack'])->assertForbidden();
        $this->patchJson('/api/v1/trainee/exercises/custom/999999', ['name' => 'Hijack'])->assertForbidden();
        $this->getJson("/api/v1/exercises/{$id}")->assertNotFound();

        $this->assertDatabaseHas('exercises', ['id' => $id, 'name' => 'Sandbag Carry']);
        $this->assertSame(1, Exercise::count());
    }

    public function test_catalog_include_custom_flag_and_visibility(): void
    {
        $owner = $this->createTrainee();
        $other = $this->createTrainee();
        $coach = $this->createCoach();
        $this->makeExercise(['name' => 'Squat']);
        $id = $this->custom($owner, 'My Squat Variation');
        $this->makeExercise(['name' => 'Coach Private', 'is_public' => false], $coach);

        Sanctum::actingAs($owner);
        $names = fn ($r) => collect($r->json('data'))->pluck('name')->all();
        $this->assertSame(['Squat'], $names($this->getJson('/api/v1/exercises')->assertOk()));
        $withCustom = $this->getJson('/api/v1/exercises?include_custom=1')->assertOk();
        $this->assertSame(['My Squat Variation', 'Squat'], $names($withCustom));
        $this->assertTrue(collect($withCustom->json('data'))->firstWhere('id', $id)['is_custom']);
        $this->assertFalse(collect($withCustom->json('data'))->firstWhere('name', 'Squat')['is_custom']);
        $this->getJson("/api/v1/exercises/{$id}")->assertOk()->assertJsonPath('data.is_custom', true);

        Sanctum::actingAs($other);
        $this->assertSame(['Squat'], $names($this->getJson('/api/v1/exercises?include_custom=1')));

        Sanctum::actingAs($coach);
        $this->assertNotContains('My Squat Variation', $names($this->getJson('/api/v1/exercises?include_custom=1')));
    }

    public function test_quota_is_200_per_trainee(): void
    {
        $trainee = $this->createTrainee();
        $other = $this->createTrainee();
        $rows = [];
        for ($i = 0; $i < CustomExerciseService::MAX_ACTIVE; $i++) {
            $rows[] = ['created_by' => $trainee->id, 'name' => "Move {$i}", 'muscle_group' => 'full_body', 'is_public' => false, 'metric_type' => 'weight_reps', 'created_at' => now(), 'updated_at' => now()];
        }
        Exercise::insert($rows);

        Sanctum::actingAs($trainee);
        $this->postJson('/api/v1/trainee/exercises/custom', ['name' => 'One Too Many'])->assertUnprocessable();
        $this->postJson('/api/v1/trainee/programs', $this->plan([$this->row(['custom_exercise' => ['name' => 'One Too Many']])]))->assertUnprocessable();
        $this->assertDatabaseMissing('workout_programs', ['name' => 'My Plan']);

        Sanctum::actingAs($other);
        $this->postJson('/api/v1/trainee/exercises/custom', ['name' => 'Fine'])->assertCreated();
    }

    public function test_rate_limit_per_user(): void
    {
        $trainee = $this->createTrainee();
        Sanctum::actingAs($trainee);

        for ($i = 0; $i < 30; $i++) {
            $this->postJson('/api/v1/trainee/exercises/custom', ['name' => "Rate {$i}"])->assertCreated();
        }
        $this->postJson('/api/v1/trainee/exercises/custom', ['name' => 'Rate 31'])->assertStatus(429);
    }

    public function test_inline_custom_exercise_in_program_creates_reuses_and_dedupes(): void
    {
        $trainee = $this->createTrainee();
        $other = $this->createTrainee();
        Sanctum::actingAs($trainee);

        $response = $this->postJson('/api/v1/trainee/programs', $this->plan([
            $this->row(['sort_order' => 0, 'custom_exercise' => ['name' => 'Cable Fly Hold']]),
            $this->row(['sort_order' => 1, 'custom_exercise' => ['name' => '  cable fly hold ']]),
            $this->row(['sort_order' => 2, 'custom_exercise' => ['name' => 'Wall Sit', 'metric_type' => 'duration'], 'target_reps' => null, 'target_duration_seconds' => 45]),
        ]))->assertCreated();

        $exercises = $response->json('data.days.0.exercises');
        $this->assertSame($exercises[0]['exercise_id'], $exercises[1]['exercise_id']);
        $this->assertSame(2, Exercise::where('created_by', $trainee->id)->count());
        $this->assertSame(10, $exercises[0]['target_reps_min']);
        $this->assertSame(10, $exercises[0]['target_reps_max']);
        $this->assertSame(60, $exercises[0]['rest_seconds']);
        $this->assertSame('slow', $exercises[0]['notes']);
        $this->assertTrue($exercises[0]['exercise']['is_custom']);
        $this->assertSame('duration', $exercises[2]['exercise']['metric_type']);

        // Reuse by name via a second plan, and via the catalog id.
        $this->postJson('/api/v1/trainee/programs', $this->plan([$this->row(['custom_exercise' => ['name' => 'CABLE FLY HOLD']])], ['name' => 'Plan 2']))->assertCreated();
        $this->assertSame(2, Exercise::where('created_by', $trainee->id)->count());

        // Another trainee has an independent namespace.
        Sanctum::actingAs($other);
        $this->postJson('/api/v1/trainee/programs', $this->plan([$this->row(['custom_exercise' => ['name' => 'Cable Fly Hold']])]))->assertCreated();
        $this->assertSame(3, Exercise::where('is_public', false)->count());

        // Metric mismatch on reuse is rejected.
        Sanctum::actingAs($trainee);
        $this->postJson('/api/v1/trainee/programs', $this->plan([$this->row(['custom_exercise' => ['name' => 'Wall Sit', 'metric_type' => 'weight_reps']])], ['name' => 'Plan 3']))->assertUnprocessable();
    }

    public function test_exercise_source_validation_and_foreign_ids(): void
    {
        $trainee = $this->createTrainee();
        $other = $this->createTrainee();
        $foreign = $this->custom($other, 'Other Private');
        $own = $this->custom($trainee, 'Mine');
        Sanctum::actingAs($trainee);

        $this->postJson('/api/v1/trainee/programs', $this->plan([$this->row()]))->assertUnprocessable();
        $this->postJson('/api/v1/trainee/programs', $this->plan([$this->row(['exercise_id' => $own, 'custom_exercise' => ['name' => 'Both']])]))->assertUnprocessable();
        $this->postJson('/api/v1/trainee/programs', $this->plan([$this->row(['exercise_id' => $foreign])]))->assertUnprocessable();
        $this->postJson('/api/v1/trainee/programs', $this->plan([$this->row(['exercise_id' => $own, 'target_reps_min' => 5])]))->assertUnprocessable();
        $this->postJson('/api/v1/trainee/programs', $this->plan([$this->row(['exercise_id' => $own, 'notes' => str_repeat('n', 501)])]))->assertUnprocessable();
        $this->postJson('/api/v1/trainee/programs', $this->plan([$this->row(['exercise_id' => $own])]))->assertCreated();
    }

    public function test_delete_retires_when_referenced_and_history_survives(): void
    {
        $trainee = $this->createTrainee();
        $id = $this->custom($trainee, 'Rope Climb');
        $programId = (int) $this->postJson('/api/v1/trainee/programs', $this->plan([$this->row(['exercise_id' => $id])]))->assertCreated()->json('data.id');

        $this->deleteJson("/api/v1/trainee/exercises/custom/{$id}")->assertOk()->assertJsonPath('data.outcome', 'retired');
        $this->assertDatabaseHas('exercises', ['id' => $id]);
        $this->assertNotNull(Exercise::find($id)->archived_at);
        $this->getJson('/api/v1/trainee/exercises/custom')->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/exercises?include_custom=1')->assertJsonCount(0, 'data');

        // The plan still shows it, can be re-saved with it, but new plans cannot add it.
        $this->getJson("/api/v1/trainee/programs/{$programId}")->assertJsonPath('data.days.0.exercises.0.exercise.is_retired', true);
        $this->patchJson("/api/v1/trainee/programs/{$programId}", $this->plan([$this->row(['exercise_id' => $id])]))->assertOk();
        $this->postJson('/api/v1/trainee/programs', $this->plan([$this->row(['exercise_id' => $id])], ['name' => 'New']))->assertUnprocessable();
        $this->patchJson("/api/v1/trainee/exercises/custom/{$id}", ['name' => 'Renamed'])->assertNotFound();

        // Same name again restores the retired row (history keeps one exercise).
        $this->postJson('/api/v1/trainee/exercises/custom', ['name' => 'rope climb'])->assertCreated()->assertJsonPath('data.id', $id);
        $this->assertNull(Exercise::find($id)->archived_at);

        // Once the plan row is gone and nothing was logged, delete is a hard delete.
        $this->patchJson("/api/v1/trainee/programs/{$programId}", $this->plan([$this->row(['custom_exercise' => ['name' => 'Other Move']])]))->assertOk();
        $this->deleteJson("/api/v1/trainee/exercises/custom/{$id}")->assertOk()->assertJsonPath('data.outcome', 'deleted');
    }

    public function test_metric_type_locked_once_used(): void
    {
        $trainee = $this->createTrainee();
        $id = $this->custom($trainee, 'Locked Move');
        $this->postJson('/api/v1/trainee/programs', $this->plan([$this->row(['exercise_id' => $id])]))->assertCreated();

        $this->patchJson("/api/v1/trainee/exercises/custom/{$id}", ['metric_type' => 'duration'])->assertUnprocessable();
        $this->patchJson("/api/v1/trainee/exercises/custom/{$id}", ['name' => 'Locked Move 2'])->assertOk();
    }

    public function test_full_flow_three_manual_exercises_reorder_edit_delete_start_log_history_prs(): void
    {
        $trainee = $this->createTrainee();
        $coach = $this->createCoach();
        $this->linkCoach($coach, $trainee);
        Sanctum::actingAs($trainee);

        // 1. create with 3 manual exercises
        $created = $this->postJson('/api/v1/trainee/programs', $this->plan([
            $this->row(['sort_order' => 0, 'custom_exercise' => ['name' => 'Alpha Press'], 'target_sets' => 4, 'target_reps' => 8, 'rest_seconds' => 90, 'notes' => 'a']),
            $this->row(['sort_order' => 1, 'custom_exercise' => ['name' => 'Beta Row'], 'rest_seconds' => 60, 'notes' => 'b']),
            $this->row(['sort_order' => 2, 'custom_exercise' => ['name' => 'Gamma Curl'], 'rest_seconds' => 45, 'notes' => 'c']),
        ]))->assertCreated();
        $programId = (int) $created->json('data.id');
        $ids = collect($created->json('data.days.0.exercises'))->pluck('exercise_id')->all();
        $this->assertCount(3, array_unique($ids));
        [$alpha, $beta, $gamma] = $ids;

        // self-assignment exists (the app joins own programs to it)
        $this->getJson('/api/v1/trainee/assignments')->assertOk()->assertJsonPath('data.0.program.id', $programId);
        $assignment = WorkoutAssignment::query()->where('workout_program_id', $programId)->firstOrFail();

        // 2. reorder + edit + delete one: gamma first, alpha edited (5 sets, 6 reps), beta removed
        $this->patchJson("/api/v1/trainee/programs/{$programId}", $this->plan([
            $this->row(['sort_order' => 0, 'exercise_id' => $gamma, 'rest_seconds' => 45, 'notes' => 'c']),
            $this->row(['sort_order' => 1, 'exercise_id' => $alpha, 'target_sets' => 5, 'target_reps' => 6, 'rest_seconds' => 120, 'notes' => 'a2']),
        ]))->assertOk()
            ->assertJsonPath('data.days.0.exercises.0.exercise_id', $gamma)
            ->assertJsonPath('data.days.0.exercises.1.exercise_id', $alpha)
            ->assertJsonPath('data.days.0.exercises.1.target_sets', 5)
            ->assertJsonPath('data.days.0.exercises.1.notes', 'a2')
            ->assertJsonCount(2, 'data.days.0.exercises');

        // 3. start workout: log sets (bulk)
        $this->postJson('/api/v1/trainee/sessions', [
            'assignment_id' => $assignment->id,
            'started_at' => now()->subHours(2)->toIso8601String(),
            'completed_at' => now()->subHour()->toIso8601String(),
            'sets' => [
                ['exercise_id' => $alpha, 'set_number' => 1, 'weight_kg' => 50, 'reps' => 6, 'is_completed' => true],
                ['exercise_id' => $alpha, 'set_number' => 2, 'weight_kg' => 55, 'reps' => 5, 'is_completed' => true],
                ['exercise_id' => $gamma, 'set_number' => 1, 'weight_kg' => 15, 'reps' => 10, 'is_completed' => true],
            ],
        ])->assertCreated()->assertJsonPath('data.sets.0.exercise.is_custom', true);
        $sessionId = (int) $this->getJson('/api/v1/trainee/sessions')->assertOk()->json('data.0.id');

        // beta was removed from the plan: it cannot be logged any more
        $this->postJson('/api/v1/trainee/sessions', [
            'assignment_id' => $assignment->id,
            'started_at' => now()->subHours(2)->toIso8601String(),
            'sets' => [['exercise_id' => $beta, 'set_number' => 1, 'weight_kg' => 20, 'reps' => 10]],
        ])->assertUnprocessable();

        // 4. history + PRs include the custom exercises
        $this->getJson("/api/v1/trainee/sessions/{$sessionId}")->assertOk()->assertJsonCount(3, 'data.sets');
        $prs = $this->getJson('/api/v1/trainee/personal-records')->assertOk()->json('data');
        $this->assertContains($alpha, collect($prs)->pluck('exercise_id')->all());
        $this->assertContains('Alpha Press', collect($prs)->pluck('exercise_name')->all());
        $this->getJson("/api/v1/trainee/personal-records?exercise_id={$gamma}")->assertOk()->assertJsonPath('data.0.exercise_id', $gamma);
        $this->getJson('/api/v1/trainee/analytics')->assertOk();

        // 5. removing an exercise from the plan after logging keeps the history; editing the old session still works
        $this->patchJson("/api/v1/trainee/programs/{$programId}", $this->plan([
            $this->row(['sort_order' => 0, 'exercise_id' => $gamma]),
        ]))->assertOk()->assertJsonCount(1, 'data.days.0.exercises');
        $this->assertSame(0, WorkoutDayExercise::where('exercise_id', $alpha)->count());
        $this->assertDatabaseHas('workout_sets', ['workout_session_id' => $sessionId, 'exercise_id' => $alpha]);
        $this->assertDatabaseHas('personal_records', ['trainee_id' => $trainee->id, 'exercise_id' => $alpha]);
        $this->getJson("/api/v1/trainee/sessions/{$sessionId}")->assertJsonCount(3, 'data.sets');
        $this->patchJson("/api/v1/trainee/sessions/{$sessionId}", ['sets' => [
            ['exercise_id' => $alpha, 'set_number' => 1, 'weight_kg' => 52, 'reps' => 6, 'is_completed' => true],
        ]])->assertOk();
        // ...but alpha is retired on delete (still referenced by logged sets)
        $this->deleteJson("/api/v1/trainee/exercises/custom/{$alpha}")->assertOk()->assertJsonPath('data.outcome', 'retired');
        $this->getJson("/api/v1/trainee/sessions/{$sessionId}")->assertOk()->assertJsonPath('data.sets.0.exercise.name', 'Alpha Press');
    }

    public function test_coach_separation(): void
    {
        $trainee = $this->createTrainee();
        $coach = $this->createCoach();
        $rel = $this->linkCoach($coach, $trainee);
        $custom = $this->custom($trainee, 'Secret Move');

        // A coach cannot reference a trainee's custom exercise in a program.
        Sanctum::actingAs($coach);
        $this->postJson('/api/v1/coach/programs', [
            'name' => 'Coach Plan',
            'days' => [['day_number' => 1, 'name' => 'D', 'exercises' => [['exercise_id' => $custom, 'sort_order' => 0, 'target_sets' => 3, 'target_reps_min' => 8, 'target_reps_max' => 10]]]],
        ])->assertUnprocessable();
        $this->getJson('/api/v1/coach/programs')->assertOk();

        // The trainee logs a custom exercise on an own plan; the coach's views never list it.
        Sanctum::actingAs($trainee);
        $programId = (int) $this->postJson('/api/v1/trainee/programs', $this->plan([$this->row(['exercise_id' => $custom])]))->assertCreated()->json('data.id');
        $assignment = WorkoutAssignment::query()->where('workout_program_id', $programId)->firstOrFail();
        $this->postJson('/api/v1/trainee/sessions', [
            'assignment_id' => $assignment->id,
            'started_at' => now()->subHours(2)->toIso8601String(),
            'completed_at' => now()->subHour()->toIso8601String(),
            'sets' => [['exercise_id' => $custom, 'set_number' => 1, 'weight_kg' => 40, 'reps' => 10]],
        ])->assertCreated();

        Sanctum::actingAs($coach);
        $base = "/api/v1/coach/trainees/{$trainee->id}";
        $this->assertSame([], $this->getJson("{$base}/personal-records")->assertOk()->json('data'));
        $this->assertSame([], $this->getJson("{$base}/workouts")->assertOk()->json('data'));
        $this->getJson('/api/v1/coach/programs')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/exercises?include_custom=1&q=Secret')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/exercises/{$custom}")->assertNotFound();
    }

    public function test_trainee_cannot_edit_a_coach_program_or_another_trainees_plan(): void
    {
        $trainee = $this->createTrainee();
        $other = $this->createTrainee();
        $coach = $this->createCoach();
        $coachProgram = $this->makeProgram($coach);
        $this->custom($trainee, 'Mine');
        $theirs = (int) $this->postJson('/api/v1/trainee/programs', $this->plan([$this->row(['custom_exercise' => ['name' => 'Theirs']])]))->assertCreated()->json('data.id');

        Sanctum::actingAs($other);
        $this->patchJson("/api/v1/trainee/programs/{$theirs}", $this->plan([$this->row(['custom_exercise' => ['name' => 'Injected']])]))->assertNotFound();
        $this->patchJson("/api/v1/trainee/programs/{$coachProgram->id}", $this->plan([$this->row(['custom_exercise' => ['name' => 'Injected']])]))->assertNotFound();
        $this->assertDatabaseMissing('exercises', ['name' => 'Injected']);
    }
}
