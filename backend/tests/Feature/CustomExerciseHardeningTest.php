<?php

namespace Tests\Feature;

use App\Models\Exercise;
use App\Models\ScheduleEntry;
use App\Models\WorkoutAssignment;
use App\Models\WorkoutProgram;
use App\Services\Training\CustomExerciseService;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;

/** Security-review follow-ups for P5 custom exercises: admin exclusion, quotas, edits after logging. */
class CustomExerciseHardeningTest extends FeatureTestCase
{
    use CreatesTrainingData;
    use CreatesUsers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now('UTC')->setTime(12, 0));
    }

    private function custom($trainee, string $name = 'Sandbag Carry'): int
    {
        Sanctum::actingAs($trainee);

        return (int) $this->postJson('/api/v1/trainee/exercises/custom', ['name' => $name])->assertCreated()->json('data.id');
    }

    private function row(array $extra = []): array
    {
        return array_merge(['sort_order' => 0, 'target_sets' => 3, 'target_reps' => 10], $extra);
    }

    private function plan(array $exercises, array $overrides = []): array
    {
        return array_merge(['name' => 'My Plan', 'days' => [['day_number' => 1, 'name' => 'Day A', 'exercises' => $exercises]]], $overrides);
    }

    private function fillQuota($trainee): void
    {
        $rows = [];
        for ($i = 0; $i < CustomExerciseService::MAX_ACTIVE; $i++) {
            $rows[] = ['created_by' => $trainee->id, 'name' => "Move {$i}", 'muscle_group' => 'full_body', 'is_public' => false, 'metric_type' => 'weight_reps', 'created_at' => now(), 'updated_at' => now()];
        }
        Exercise::insert($rows);
    }

    public function test_admin_library_excludes_trainee_private_exercises_and_denies_management(): void
    {
        $trainee = $this->createTrainee();
        $admin = $this->createSuperAdmin();
        $coach = $this->createCoach();
        $custom = $this->custom($trainee, 'Hidden From Admin');
        $this->makeExercise(['name' => 'Public One']);
        $this->makeExercise(['name' => 'Coach Legacy', 'is_public' => false], $coach);

        Sanctum::actingAs($admin);
        $names = collect($this->getJson('/api/v1/admin/exercises')->assertOk()->json('data'))->pluck('name')->all();
        $this->assertContains('Public One', $names);
        $this->assertContains('Coach Legacy', $names);
        $this->assertNotContains('Hidden From Admin', $names);
        $this->getJson('/api/v1/admin/exercises?is_public=0&search=Hidden')->assertOk()->assertJsonCount(0, 'data');

        // API: update (valid and invalid payloads), publish attempt and delete are all 404.
        $this->patchJson("/api/v1/admin/exercises/{$custom}", ['name' => 'Renamed by admin'])->assertNotFound();
        $this->patchJson("/api/v1/admin/exercises/{$custom}", ['is_public' => true])->assertNotFound();
        $this->patchJson("/api/v1/admin/exercises/{$custom}", ['name' => ''])->assertNotFound();
        $this->deleteJson("/api/v1/admin/exercises/{$custom}")->assertNotFound();

        // Web: list, edit, update and review.
        $this->actingAs($admin)->get(route('admin.exercises'))->assertOk()->assertDontSee('Hidden From Admin')->assertSee('Public One');
        $this->get(route('admin.exercises.edit', $custom))->assertNotFound();
        $this->put(route('admin.exercises.update', $custom), ['name' => 'Renamed by admin', 'muscle_group' => 'chest', 'metric_type' => 'weight_reps'])->assertNotFound();
        $this->post(route('admin.exercises.review', $custom))->assertNotFound();

        $this->assertDatabaseHas('exercises', ['id' => $custom, 'name' => 'Hidden From Admin', 'is_public' => false, 'created_by' => $trainee->id]);
    }

    public function test_private_exercise_the_caller_cannot_view_is_404_never_403(): void
    {
        $trainee = $this->createTrainee();
        $coach = $this->createCoach();
        $coachPrivate = $this->makeExercise(['name' => 'Coach Private', 'is_public' => false], $coach);
        $custom = $this->custom($trainee);

        Sanctum::actingAs($trainee);
        $this->getJson("/api/v1/exercises/{$coachPrivate->id}")->assertNotFound();
        $this->getJson('/api/v1/exercises/99999')->assertNotFound();
        $this->getJson("/api/v1/exercises/{$custom}")->assertOk();
        Sanctum::actingAs($coach);
        $this->getJson("/api/v1/exercises/{$custom}")->assertNotFound();
        $this->getJson("/api/v1/exercises/{$coachPrivate->id}")->assertOk();
    }

    public function test_non_numeric_ids_are_404(): void
    {
        Sanctum::actingAs($this->createTrainee());

        $this->patchJson('/api/v1/trainee/exercises/custom/abc', ['name' => 'Whatever'])->assertNotFound();
        $this->deleteJson('/api/v1/trainee/exercises/custom/abc')->assertNotFound();
        $this->getJson('/api/v1/exercises/abc')->assertNotFound();
    }

    public function test_restoring_a_retired_exercise_respects_the_active_quota(): void
    {
        $trainee = $this->createTrainee();
        $id = $this->custom($trainee, 'Retire Me');
        $this->postJson('/api/v1/trainee/programs', $this->plan([$this->row(['exercise_id' => $id])]))->assertCreated();
        $this->deleteJson("/api/v1/trainee/exercises/custom/{$id}")->assertOk()->assertJsonPath('data.outcome', 'retired');
        $this->fillQuota($trainee);

        // Explicit create (restore) and inline restore are both rejected at 200 active.
        $this->postJson('/api/v1/trainee/exercises/custom', ['name' => 'retire me'])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson('/api/v1/trainee/programs', $this->plan([$this->row(['custom_exercise' => ['name' => 'Retire Me']])], ['name' => 'Second']))->assertUnprocessable();
        $this->assertNotNull(Exercise::find($id)->archived_at);
    }

    public function test_inline_creation_is_capped_per_request_and_program_writes_are_rate_limited(): void
    {
        $trainee = $this->createTrainee();
        Sanctum::actingAs($trainee);

        $first = [];
        for ($i = 0; $i < 30; $i++) {
            $first[] = $this->row(['sort_order' => $i, 'custom_exercise' => ['name' => "Inline {$i}"]]);
        }
        $this->postJson('/api/v1/trainee/programs', $this->plan($first))->assertCreated();
        $this->assertSame(30, Exercise::where('created_by', $trainee->id)->count());

        $other = [];
        for ($i = 0; $i < 30; $i++) {
            $other[] = $this->row(['sort_order' => $i, 'custom_exercise' => ['name' => "Other {$i}"]]);
        }
        $second = ['name' => 'Two', 'days' => [
            ['day_number' => 1, 'name' => 'Day A', 'exercises' => $other],
            ['day_number' => 2, 'name' => 'Day B', 'exercises' => [$this->row(['custom_exercise' => ['name' => 'Extra One']])]],
        ]];
        $this->postJson('/api/v1/trainee/programs', $second)->assertUnprocessable()->assertJsonValidationErrors('days');
        $this->assertSame(30, Exercise::where('created_by', $trainee->id)->count());

        $programId = (int) WorkoutProgram::query()->ownedByTrainee($trainee->id)->value('id');
        // 2 writes were already counted above (one 201, one 422 that failed validation after the limiter).
        for ($i = 0; $i < 28; $i++) {
            $this->patchJson("/api/v1/trainee/programs/{$programId}", ['name' => "Name {$i}"])->assertOk();
        }
        $this->patchJson("/api/v1/trainee/programs/{$programId}", ['name' => 'Over limit'])->assertStatus(429);
    }

    public function test_session_writes_with_a_foreign_exercise_id_are_rejected(): void
    {
        $trainee = $this->createTrainee();
        $other = $this->createTrainee();
        $mine = $this->custom($trainee, 'Mine');
        $theirs = $this->custom($other, 'Theirs');

        Sanctum::actingAs($trainee);
        $programId = (int) $this->postJson('/api/v1/trainee/programs', $this->plan([$this->row(['exercise_id' => $mine])]))->assertCreated()->json('data.id');
        $assignment = WorkoutAssignment::query()->where('workout_program_id', $programId)->firstOrFail();
        $sessionId = (int) $this->postJson('/api/v1/trainee/sessions', [
            'assignment_id' => $assignment->id,
            'started_at' => now()->subHours(2)->toIso8601String(),
            'completed_at' => now()->subHour()->toIso8601String(),
            'sets' => [['exercise_id' => $mine, 'set_number' => 1, 'weight_kg' => 40, 'reps' => 10]],
        ])->assertCreated()->json('data.id');

        $this->patchJson("/api/v1/trainee/sessions/{$sessionId}", ['sets' => [['exercise_id' => $theirs, 'set_number' => 1, 'weight_kg' => 40, 'reps' => 10]]])
            ->assertUnprocessable();
        $this->postJson('/api/v1/trainee/sessions', [
            'assignment_id' => $assignment->id,
            'started_at' => now()->subHours(2)->toIso8601String(),
            'sets' => [['exercise_id' => $theirs, 'set_number' => 1, 'weight_kg' => 40, 'reps' => 10]],
        ])->assertUnprocessable();
        $this->assertDatabaseMissing('workout_sets', ['exercise_id' => $theirs]);
    }

    public function test_scheduled_day_cannot_be_removed_but_exercises_can_be_replaced_keeping_history(): void
    {
        $trainee = $this->createTrainee();
        $a = $this->custom($trainee, 'Move A');
        $b = $this->custom($trainee, 'Move B');
        $programId = (int) $this->postJson('/api/v1/trainee/programs', ['name' => 'Two Days', 'days' => [
            ['day_number' => 1, 'name' => 'Day A', 'exercises' => [$this->row(['exercise_id' => $a])]],
            ['day_number' => 2, 'name' => 'Day B', 'exercises' => [$this->row(['exercise_id' => $b])]],
        ]])->assertCreated()->json('data.id');
        $assignment = WorkoutAssignment::query()->where('workout_program_id', $programId)->firstOrFail();
        $day2 = $assignment->program->days()->where('day_number', 2)->firstOrFail();
        $this->postJson('/api/v1/trainee/sessions', [
            'assignment_id' => $assignment->id,
            'started_at' => now()->subHours(2)->toIso8601String(),
            'completed_at' => now()->subHour()->toIso8601String(),
            'sets' => [['exercise_id' => $a, 'set_number' => 1, 'weight_kg' => 60, 'reps' => 5]],
        ])->assertCreated();
        ScheduleEntry::create(['trainee_id' => $trainee->id, 'workout_assignment_id' => $assignment->id, 'workout_program_day_id' => $day2->id, 'scheduled_date' => now()->addDay()->toDateString(), 'status' => 'scheduled']);

        // Removing the scheduled day 2 is refused and nothing changes.
        $this->patchJson("/api/v1/trainee/programs/{$programId}", ['days' => [['day_number' => 1, 'name' => 'Day A', 'exercises' => [$this->row(['exercise_id' => $a])]]]])
            ->assertUnprocessable()->assertJsonValidationErrors('days');
        $this->assertDatabaseHas('workout_program_days', ['id' => $day2->id]);

        // Replacing every exercise keeps day ids, logged sets and PRs.
        $this->patchJson("/api/v1/trainee/programs/{$programId}", ['days' => [
            ['day_number' => 1, 'name' => 'Day A', 'exercises' => [$this->row(['exercise_id' => $b])]],
            ['day_number' => 2, 'name' => 'Day B', 'exercises' => [$this->row(['exercise_id' => $b])]],
        ]])->assertOk();
        $this->assertDatabaseHas('workout_program_days', ['id' => $day2->id]);
        $this->assertDatabaseHas('workout_sets', ['exercise_id' => $a]);
        $this->assertDatabaseHas('personal_records', ['trainee_id' => $trainee->id, 'exercise_id' => $a]);
        $this->assertNotEmpty($this->getJson("/api/v1/trainee/personal-records?exercise_id={$a}")->assertOk()->json('data'));
    }

    public function test_coach_programs_stay_frozen_and_coach_builder_rejects_custom_ids(): void
    {
        $trainee = $this->createTrainee();
        $coach = $this->createCoach();
        $this->linkCoach($coach, $trainee);
        $custom = $this->custom($trainee);
        $public = $this->makeExercise(['name' => 'Public Row']);

        Sanctum::actingAs($coach);
        $payload = fn (int $exerciseId) => ['name' => 'Coach Plan', 'days' => [['day_number' => 1, 'name' => 'Day A', 'exercises' => [
            ['exercise_id' => $exerciseId, 'sort_order' => 0, 'target_sets' => 3, 'target_reps_min' => 8, 'target_reps_max' => 10],
        ]]]];
        $programId = (int) $this->postJson('/api/v1/coach/programs', $payload($public->id))->assertCreated()->json('data.id');
        $this->patchJson("/api/v1/coach/programs/{$programId}", ['days' => $payload($custom)['days']])->assertUnprocessable();
        $this->postJson('/api/v1/coach/programs', $payload($custom))->assertUnprocessable();
        // Inline custom exercises are an own-program feature only.
        $this->postJson('/api/v1/coach/programs', ['name' => 'Coach Plan', 'days' => [['day_number' => 1, 'name' => 'Day A', 'exercises' => [
            ['custom_exercise' => ['name' => 'Injected'], 'sort_order' => 0, 'target_sets' => 3, 'target_reps_min' => 8, 'target_reps_max' => 10],
        ]]]])->assertUnprocessable();
        $this->assertDatabaseMissing('exercises', ['name' => 'Injected']);

        // Assigned coach programs cannot have their days replaced.
        $this->postJson("/api/v1/coach/programs/{$programId}/assignments", ['trainee_id' => $trainee->id, 'starts_on' => now()->toDateString()])->assertCreated();
        $this->patchJson("/api/v1/coach/programs/{$programId}", ['days' => $payload($public->id)['days']])->assertUnprocessable();
    }

    public function test_same_name_inline_creates_its_own_row_and_a_foreign_id_is_422(): void
    {
        $one = $this->createTrainee();
        $two = $this->createTrainee();
        $foreign = $this->custom($two, 'Shared Name');

        Sanctum::actingAs($one);
        $this->postJson('/api/v1/trainee/programs', $this->plan([$this->row(['exercise_id' => $foreign])]))->assertUnprocessable();
        $created = $this->postJson('/api/v1/trainee/programs', $this->plan([$this->row(['custom_exercise' => ['name' => 'Shared Name']])]))->assertCreated();
        $this->assertNotSame($foreign, $created->json('data.days.0.exercises.0.exercise_id'));
        $this->assertSame(1, Exercise::where('created_by', $one->id)->count());
        $this->assertSame(1, Exercise::where('created_by', $two->id)->count());
    }
}
