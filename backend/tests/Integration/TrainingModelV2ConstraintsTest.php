<?php

namespace Tests\Integration;

use App\Models\Exercise;
use App\Models\User;
use App\Models\WorkoutAssignment;
use App\Models\WorkoutProgram;
use App\Models\WorkoutProgramDay;
use App\Models\WorkoutSession;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * PostgreSQL-only checks for the M3a constraints (metric types, soft-delete guard, personal records).
 */
class TrainingModelV2ConstraintsTest extends IntegrationTestCase
{
    private function user(string $email): User
    {
        return User::factory()->create(['email' => $email, 'email_verified_at' => now(), 'is_active' => true]);
    }

    private function exercise(User $owner, array $overrides = []): Exercise
    {
        return Exercise::create(array_merge([
            'created_by' => $owner->id,
            'name' => 'Back Squat',
            'muscle_group' => 'legs',
            'equipment' => 'barbell',
            'is_public' => true,
        ], $overrides));
    }

    /** @return array{trainee: User, exercise: Exercise, session: WorkoutSession} */
    private function context(string $suffix): array
    {
        $coach = $this->user("m3a-coach-{$suffix}@example.com");
        $trainee = $this->user("m3a-trainee-{$suffix}@example.com");
        $exercise = $this->exercise($coach);
        $program = WorkoutProgram::create(['coach_id' => $coach->id, 'name' => 'Program', 'is_active' => true]);
        WorkoutProgramDay::create(['workout_program_id' => $program->id, 'day_number' => 1, 'name' => 'Day 1']);
        $assignment = WorkoutAssignment::create([
            'workout_program_id' => $program->id,
            'trainee_id' => $trainee->id,
            'assigned_by' => $coach->id,
            'starts_on' => now()->toDateString(),
            'status' => 'active',
        ]);
        $session = WorkoutSession::create([
            'workout_assignment_id' => $assignment->id,
            'trainee_id' => $trainee->id,
            'started_at' => now()->subHour(),
            'completed_at' => now(),
        ]);

        return compact('trainee', 'exercise', 'session');
    }

    private function insertSet(array $context, array $attributes): int
    {
        return DB::table('workout_sets')->insertGetId(array_merge([
            'workout_session_id' => $context['session']->id,
            'exercise_id' => $context['exercise']->id,
            'set_number' => 1,
            'metric_type' => 'weight_reps',
            'reps' => 5,
            'is_completed' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ], $attributes));
    }

    private function assertRejected(callable $callback): void
    {
        // Run inside a savepoint: on PostgreSQL a failed statement aborts the enclosing (test) transaction,
        // so without it every later statement in the test fails with SQLSTATE 25P02.
        try {
            DB::transaction(fn () => $callback());
        } catch (QueryException) {
            $this->assertTrue(true);

            return;
        }

        $this->fail('Expected a database constraint violation.');
    }

    public function test_exercise_metric_type_check_and_default(): void
    {
        $owner = $this->user('m3a-metric@example.com');

        $this->assertSame('weight_reps', $this->exercise($owner)->fresh()->metric_type->value);
        $this->assertRejected(fn () => DB::table('exercises')->insert([
            'name' => 'Bad', 'muscle_group' => 'legs', 'metric_type' => 'nope', 'created_at' => now(), 'updated_at' => now(),
        ]));
    }

    public function test_set_metric_checks_are_enforced_per_type(): void
    {
        $context = $this->context('sets');
        $n = 1;
        $next = function (array $attrs) use ($context, &$n) {
            return $this->insertSet($context, array_merge(['set_number' => $n++], $attrs));
        };

        // Valid rows per type.
        $next(['metric_type' => 'weight_reps', 'weight_kg' => 50, 'reps' => 5]);
        $next(['metric_type' => 'bodyweight_reps', 'reps' => 8, 'added_load_kg' => 10]);
        $next(['metric_type' => 'duration', 'reps' => null, 'duration_seconds' => 60]);
        $next(['metric_type' => 'distance_duration', 'reps' => null, 'duration_seconds' => 600, 'distance_km' => 2.5]);

        // Invalid rows.
        $this->assertRejected(fn () => $next(['metric_type' => 'unknown']));
        $this->assertRejected(fn () => $next(['metric_type' => 'weight_reps', 'reps' => null]));
        $this->assertRejected(fn () => $next(['metric_type' => 'weight_reps', 'duration_seconds' => 5]));
        $this->assertRejected(fn () => $next(['metric_type' => 'weight_reps', 'reps' => 1001]));
        $this->assertRejected(fn () => $next(['metric_type' => 'bodyweight_reps', 'added_load_kg' => 1001]));
        $this->assertRejected(fn () => $next(['metric_type' => 'bodyweight_reps', 'reps' => null]));
        $this->assertRejected(fn () => $next(['metric_type' => 'duration', 'reps' => 5, 'duration_seconds' => 60]));
        $this->assertRejected(fn () => $next(['metric_type' => 'duration', 'reps' => null, 'duration_seconds' => 0]));
        $this->assertRejected(fn () => $next(['metric_type' => 'duration', 'reps' => null, 'duration_seconds' => 86401]));
        $this->assertRejected(fn () => $next(['metric_type' => 'distance_duration', 'reps' => null, 'duration_seconds' => 600]));
        $this->assertRejected(fn () => $next(['metric_type' => 'distance_duration', 'reps' => null, 'duration_seconds' => 600, 'distance_km' => 1001]));
        // 2026_11_07_000001: NULL measurements no longer pass the per-type checks.
        $this->assertRejected(fn () => $next(['metric_type' => 'duration', 'reps' => null, 'duration_seconds' => null]));
        $this->assertRejected(fn () => $next(['metric_type' => 'distance_duration', 'reps' => null, 'duration_seconds' => null, 'distance_km' => 5]));
    }

    public function test_day_exercise_targets_may_omit_reps_but_not_half_set(): void
    {
        $context = $this->context('targets');
        $day = WorkoutProgramDay::query()->firstOrFail();
        $row = fn (array $attrs) => DB::table('workout_day_exercises')->insert(array_merge([
            'workout_program_day_id' => $day->id,
            'exercise_id' => $context['exercise']->id,
            'sort_order' => random_int(0, 50),
            'target_sets' => 3,
            'created_at' => now(),
            'updated_at' => now(),
        ], $attrs));

        $row(['sort_order' => 0, 'target_reps_min' => null, 'target_reps_max' => null, 'target_duration_seconds' => 60]);
        $this->assertRejected(fn () => $row(['sort_order' => 1, 'target_reps_min' => 5, 'target_reps_max' => null]));
        $this->assertRejected(fn () => $row(['sort_order' => 2, 'target_reps_min' => 9, 'target_reps_max' => 5]));
        $this->assertRejected(fn () => $row(['sort_order' => 3, 'target_duration_seconds' => 0]));
        $this->assertRejected(fn () => $row(['sort_order' => 4, 'target_reps_min' => null, 'target_reps_max' => null, 'target_distance_km' => 1001]));
        $this->assertRejected(fn () => $row(['sort_order' => 5, 'target_reps_min' => null, 'target_reps_max' => 5]));
        $row(['sort_order' => 6, 'target_reps_min' => 5, 'target_reps_max' => 10]);
    }

    public function test_model_soft_delete_by_actor_satisfies_check(): void
    {
        $context = $this->context('softdeleteby');

        $context['session']->softDeleteBy($context['trainee']->id);

        $row = DB::table('workout_sessions')->where('id', $context['session']->id)->first();
        $this->assertNotNull($row->deleted_at);
        $this->assertSame($context['trainee']->id, (int) $row->deleted_by);
    }

    public function test_soft_delete_audit_columns_require_deleted_at(): void
    {
        $context = $this->context('softdelete');

        $this->assertRejected(fn () => DB::table('workout_sessions')
            ->where('id', $context['session']->id)
            ->update(['deleted_by' => $context['trainee']->id, 'deleted_at' => null]));

        DB::table('workout_sessions')->where('id', $context['session']->id)
            ->update(['deleted_by' => $context['trainee']->id, 'deleted_at' => now()]);
        $this->assertSoftDeleted('workout_sessions', ['id' => $context['session']->id]);

        $this->assertRejected(fn () => DB::table('cardio_sessions')->insert([
            'trainee_id' => $context['trainee']->id, 'activity_type' => 'running', 'duration_seconds' => 60,
            'performed_at' => now(), 'deleted_by' => $context['trainee']->id, 'created_at' => now(), 'updated_at' => now(),
        ]));
        $this->assertRejected(fn () => DB::table('body_measurements')->insert([
            'trainee_id' => $context['trainee']->id, 'weight_kg' => 80, 'measured_on' => now()->toDateString(),
            'deleted_by' => $context['trainee']->id, 'created_at' => now(), 'updated_at' => now(),
        ]));
    }

    public function test_personal_record_unique_and_checks(): void
    {
        $context = $this->context('pr');
        $setId = $this->insertSet($context, ['weight_kg' => 100]);

        $record = fn (array $attrs = []) => DB::table('personal_records')->insert(array_merge([
            'trainee_id' => $context['trainee']->id,
            'exercise_id' => $context['exercise']->id,
            'record_type' => 'max_weight',
            'value' => 100,
            'reps' => 5,
            'workout_session_id' => $context['session']->id,
            'workout_set_id' => $setId,
            'achieved_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ], $attrs));

        $record();

        // One row per (trainee, exercise, type).
        $this->assertRejected(fn () => $record());
        // A different type is fine.
        $record(['record_type' => 'estimated_1rm', 'value' => 116.67]);

        $this->assertRejected(fn () => $record(['record_type' => 'bogus']));
        $this->assertRejected(fn () => $record(['record_type' => 'max_bodyweight_reps', 'value' => 0]));
        $this->assertRejected(fn () => $record(['record_type' => 'max_bodyweight_reps', 'value' => -1]));
        $this->assertRejected(fn () => $record(['record_type' => 'max_bodyweight_reps', 'value' => 5, 'reps' => 0]));
        $this->assertRejected(fn () => $record(['record_type' => 'max_bodyweight_reps', 'value' => 5, 'reps' => 1001]));

        // Deleting the source set cascades the record away.
        DB::table('workout_sets')->where('id', $setId)->delete();
        $this->assertSame(0, DB::table('personal_records')->count());
    }

    /** 2026_11_08_100003: one live session per (trainee, client_session_id); deleted sessions and NULL keys excluded. */
    public function test_client_session_id_unique_per_trainee_for_live_sessions(): void
    {
        $context = $this->context('idem');
        $key = '7f8b5a1e-2c3d-4e5f-8a9b-0c1d2e3f4a5b';
        $session = fn () => DB::table('workout_sessions')->insertGetId([
            'workout_assignment_id' => $context['session']->workout_assignment_id,
            'trainee_id' => $context['trainee']->id,
            'client_session_id' => $key,
            'started_at' => now()->subHour(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $first = $session();
        $this->assertRejected($session);

        // A soft-deleted session frees the key.
        DB::table('workout_sessions')->where('id', $first)->update(['deleted_at' => now(), 'deleted_by' => $context['trainee']->id]);
        $this->assertIsInt($session());

        // NULL keys never collide.
        DB::table('workout_sessions')->where('id', $context['session']->id)->update(['client_session_id' => null]);
        $this->assertSame(1, DB::table('workout_sessions')->where('trainee_id', $context['trainee']->id)->whereNull('client_session_id')->count());
    }
}
