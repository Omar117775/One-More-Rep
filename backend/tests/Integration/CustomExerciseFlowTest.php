<?php

namespace Tests\Integration;

use App\Models\Exercise;
use App\Models\WorkoutAssignment;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/** PostgreSQL: independent workouts with manual exercises, the new CHECKs and the RESTRICT foreign keys. */
class CustomExerciseFlowTest extends FlowTestCase
{
    protected bool $autoSubscribe = true;

    private function plan(array $exercises, string $name = 'PG Plan'): array
    {
        return ['name' => $name, 'days' => [['day_number' => 1, 'name' => 'Day A', 'exercises' => $exercises]]];
    }

    private function row(int $sort, array $extra): array
    {
        return array_merge(['sort_order' => $sort, 'target_sets' => 3, 'target_reps' => 10, 'rest_seconds' => 60, 'notes' => 'n'], $extra);
    }

    public function test_full_flow_with_inline_exercises_history_and_retire(): void
    {
        $trainee = $this->createTrainee();
        $coach = $this->createCoach();
        $this->linkCoach($coach, $trainee);
        $this->as($trainee);

        $created = $this->postJson('/api/v1/trainee/programs', $this->plan([
            $this->row(0, ['custom_exercise' => ['name' => 'Alpha Press']]),
            $this->row(1, ['custom_exercise' => ['name' => 'alpha press']]),
            $this->row(2, ['custom_exercise' => ['name' => 'Beta Hold', 'metric_type' => 'duration'], 'target_reps' => null, 'target_duration_seconds' => 30]),
        ]))->assertCreated();
        $programId = (int) $created->json('data.id');
        $alpha = $created->json('data.days.0.exercises.0.exercise_id');
        $beta = $created->json('data.days.0.exercises.2.exercise_id');
        $this->assertSame($alpha, $created->json('data.days.0.exercises.1.exercise_id'));
        $this->assertSame(2, Exercise::where('created_by', $trainee->id)->count());

        $assignment = WorkoutAssignment::query()->where('workout_program_id', $programId)->firstOrFail();
        $this->postJson('/api/v1/trainee/sessions', [
            'assignment_id' => $assignment->id,
            'started_at' => now()->subHours(2)->toIso8601String(),
            'completed_at' => now()->subHour()->toIso8601String(),
            'sets' => [
                ['exercise_id' => $alpha, 'set_number' => 1, 'weight_kg' => 40, 'reps' => 8],
                ['exercise_id' => $beta, 'set_number' => 1, 'duration_seconds' => 30],
            ],
        ])->assertCreated();
        $this->assertContains($alpha, collect($this->getJson('/api/v1/trainee/personal-records')->assertOk()->json('data'))->pluck('exercise_id')->all());

        // Edit the plan after logging: drop alpha. History and PRs stay; the exercise is retired, not deleted.
        $this->patchJson("/api/v1/trainee/programs/{$programId}", $this->plan([$this->row(0, ['exercise_id' => $beta, 'target_reps' => null, 'target_duration_seconds' => 45])]))->assertOk();
        $this->assertDatabaseHas('workout_sets', ['exercise_id' => $alpha]);
        $this->deleteJson("/api/v1/trainee/exercises/custom/{$alpha}")->assertOk()->assertJsonPath('data.outcome', 'retired');
        $this->assertNotNull(Exercise::find($alpha)->archived_at);

        // Coach separation and ownership.
        $this->as($coach);
        $this->getJson("/api/v1/coach/trainees/{$trainee->id}/personal-records")->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/exercises/{$alpha}")->assertNotFound();
        $this->as($this->createTrainee());
        $this->deleteJson("/api/v1/trainee/exercises/custom/{$alpha}")->assertNotFound();
    }

    public function test_check_constraints_and_restrict_foreign_keys(): void
    {
        $trainee = $this->createTrainee();
        $now = now();
        $id = DB::table('exercises')->insertGetId(['created_by' => $trainee->id, 'name' => 'Private Move', 'muscle_group' => 'full_body', 'is_public' => false, 'metric_type' => 'weight_reps', 'created_at' => $now, 'updated_at' => $now]);

        $rejected = function (callable $callback): bool {
            try {
                DB::transaction($callback);

                return false;
            } catch (QueryException) {
                return true;
            }
        };

        // A retired exercise can never be public; NULL archived_at stays valid for both.
        $this->assertTrue($rejected(fn () => DB::table('exercises')->where('id', $id)->update(['is_public' => true, 'archived_at' => $now])));
        DB::table('exercises')->where('id', $id)->update(['is_public' => true]);
        DB::table('exercises')->where('id', $id)->update(['is_public' => false, 'archived_at' => $now]);

        // Notes are capped at 500 characters (NULL passes explicitly).
        $program = DB::table('workout_programs')->insertGetId(['owner_type' => 'trainee', 'trainee_owner_id' => $trainee->id, 'name' => 'Plan', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        $day = DB::table('workout_program_days')->insertGetId(['workout_program_id' => $program, 'day_number' => 1, 'name' => 'Day', 'created_at' => $now, 'updated_at' => $now]);
        $row = ['workout_program_day_id' => $day, 'exercise_id' => $id, 'sort_order' => 0, 'target_sets' => 3, 'target_reps_min' => 5, 'target_reps_max' => 5, 'created_at' => $now, 'updated_at' => $now];
        $this->assertTrue($rejected(fn () => DB::table('workout_day_exercises')->insert($row + ['notes' => str_repeat('x', 501)])));
        DB::table('workout_day_exercises')->insert($row + ['notes' => null]);

        // RESTRICT: a referenced exercise cannot be hard-deleted.
        $this->assertTrue($rejected(fn () => DB::table('exercises')->where('id', $id)->delete()));
    }
}
