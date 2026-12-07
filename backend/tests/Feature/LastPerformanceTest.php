<?php

namespace Tests\Feature;

use App\Models\Exercise;
use App\Models\User;
use App\Models\WorkoutAssignment;
use App\Models\WorkoutProgram;
use Carbon\CarbonImmutable;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;

/** "Last time" pre-fill: latest completed performance per exercise, own data only. */
class LastPerformanceTest extends FeatureTestCase
{
    use CreatesTrainingData;
    use CreatesUsers;

    private const URL = '/api/v1/trainee/performance/last';

    /** @return array{coach: User, trainee: User, program: WorkoutProgram, assignment: WorkoutAssignment, exercise: Exercise} */
    private function context(): array
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $this->linkCoach($coach, $trainee);
        $program = $this->makeProgram($coach);
        $assignment = $this->makeAssignment($coach, $trainee, $program);

        return compact('coach', 'trainee', 'program', 'assignment') + ['exercise' => $program->days->first()->exercises->first()->exercise];
    }

    private function log(array $c, int $daysAgo, array $sets, bool $completed = true, ?User $trainee = null): void
    {
        $at = CarbonImmutable::now()->subDays($daysAgo)->subHour();
        $this->makeSession($trainee ?? $c['trainee'], $c['assignment'], ['started_at' => $at, 'completed_at' => $completed ? $at->addMinutes(50) : null], array_map(
            fn (array $s) => ['exercise_id' => $c['exercise']->id, 'set_number' => $s[0], 'weight_kg' => $s[1], 'reps' => $s[2]],
            $sets,
        ));
    }

    private function last(User $user, array $ids)
    {
        Sanctum::actingAs($user);

        return $this->getJson(self::URL.'?'.http_build_query(['exercise_ids' => $ids]));
    }

    public function test_returns_latest_completed_sets_ignoring_older_and_in_progress_sessions(): void
    {
        $c = $this->context();
        $this->log($c, 20, [[1, 40, 8], [2, 40, 8], [3, 40, 8]]);
        $this->log($c, 7, [[1, 50, 6], [2, 52.5, 5]]);
        $this->log($c, 0, [[1, 99, 1]], false);

        $data = $this->last($c['trainee'], [$c['exercise']->id])->assertOk()->json('data');

        $this->assertCount(1, $data);
        $this->assertSame($c['exercise']->id, $data[0]['exercise_id']);
        $this->assertCount(2, $data[0]['sets']);
        $this->assertSame(1, $data[0]['sets'][0]['set_number']);
        $this->assertSame('50.00', $data[0]['sets'][0]['weight_kg']);
        $this->assertSame(6, $data[0]['sets'][0]['reps']);
        $this->assertSame('52.50', $data[0]['sets'][1]['weight_kg']);
        $this->assertNotNull($data[0]['sets'][0]['performed_at']);
    }

    public function test_never_done_exercise_is_omitted(): void
    {
        $c = $this->context();
        $this->log($c, 0, [[1, 99, 1]], false);

        $this->last($c['trainee'], [$c['exercise']->id, 999999])->assertOk()->assertExactJson(['data' => []]);
    }

    public function test_cardio_fields_are_returned(): void
    {
        $c = $this->context();
        $at = CarbonImmutable::now()->subDay();
        $this->makeSession($c['trainee'], $c['assignment'], ['started_at' => $at, 'completed_at' => $at->addHour()], [
            ['exercise_id' => $c['exercise']->id, 'set_number' => 1, 'metric_type' => 'distance_duration', 'duration_seconds' => 1800, 'distance_km' => 5.25],
        ]);

        $set = $this->last($c['trainee'], [$c['exercise']->id])->assertOk()->json('data.0.sets.0');

        $this->assertSame(1800, $set['duration_seconds']);
        $this->assertSame('5.25', $set['distance_km']);
        $this->assertSame('distance_duration', $set['metric_type']);
    }

    public function test_other_trainees_data_is_never_returned(): void
    {
        $c = $this->context();
        $this->log($c, 3, [[1, 80, 5]]);

        // A second trainee with a NEWER completed session on the same exercise.
        $other = $this->createTrainee();
        $this->linkCoach($c['coach'], $other);
        $o = ['assignment' => $this->makeAssignment($c['coach'], $other, $c['program'])] + $c;
        $this->log($o, 1, [[1, 120, 2]], true, $other);

        $mine = $this->last($c['trainee'], [$c['exercise']->id])->assertOk()->json('data');
        $this->assertCount(1, $mine);
        $this->assertSame('80.00', $mine[0]['sets'][0]['weight_kg']);

        $theirs = $this->last($other, [$c['exercise']->id])->assertOk()->json('data');
        $this->assertSame('120.00', $theirs[0]['sets'][0]['weight_kg']);
        $this->assertNotSame($mine[0]['session_id'], $theirs[0]['session_id']);

        $stranger = $this->createTrainee();
        $this->last($stranger, [$c['exercise']->id])->assertOk()->assertExactJson(['data' => []]);
    }

    public function test_deleted_session_falls_back_to_the_previous_one(): void
    {
        $c = $this->context();
        $this->log($c, 7, [[1, 50, 6]]);
        $this->log($c, 1, [[1, 60, 4]]);

        $newest = $this->last($c['trainee'], [$c['exercise']->id])->assertOk()->json('data.0');
        $this->assertSame('60.00', $newest['sets'][0]['weight_kg']);

        Sanctum::actingAs($c['trainee']);
        $this->deleteJson('/api/v1/trainee/sessions/'.$newest['session_id'])->assertSuccessful();

        $this->assertSame('50.00', $this->last($c['trainee'], [$c['exercise']->id])->assertOk()->json('data.0.sets.0.weight_kg'));
    }

    public function test_coach_and_guest_are_rejected(): void
    {
        $c = $this->context();

        $this->getJson(self::URL.'?exercise_ids[]=1')->assertUnauthorized();
        $this->last($c['coach'], [$c['exercise']->id])->assertForbidden();
    }

    public function test_validation_limits(): void
    {
        $c = $this->context();
        Sanctum::actingAs($c['trainee']);

        $this->getJson(self::URL)->assertUnprocessable();
        $this->getJson(self::URL.'?exercise_ids[]=abc')->assertUnprocessable();
        $this->getJson(self::URL.'?exercise_ids[]=0')->assertUnprocessable();
        $this->getJson(self::URL.'?'.http_build_query(['exercise_ids' => range(1, 51)]))->assertUnprocessable();
        $this->getJson(self::URL.'?'.http_build_query(['exercise_ids' => range(1, 50)]))->assertOk();
    }

    public function test_in_progress_update_persists_and_reloads(): void
    {
        $c = $this->context();
        $exerciseId = $c['exercise']->id;
        Sanctum::actingAs($c['trainee']);

        $id = $this->postJson('/api/v1/trainee/sessions', [
            'assignment_id' => $c['assignment']->id,
            'started_at' => now()->subHour()->toIso8601String(),
            'sets' => [['exercise_id' => $exerciseId, 'set_number' => 1, 'weight_kg' => 60, 'reps' => 10]],
        ])->assertCreated()->assertJsonPath('data.completed_at', null)->json('data.id');

        $this->patchJson("/api/v1/trainee/sessions/{$id}", ['sets' => [
            ['exercise_id' => $exerciseId, 'set_number' => 1, 'weight_kg' => 72.5, 'reps' => 7],
        ]])->assertOk();

        $set = $this->getJson("/api/v1/trainee/sessions/{$id}")->assertOk()->json('data.sets.0');
        $this->assertEquals(72.5, $set['weight_kg']);
        $this->assertSame(7, $set['reps']);

        // Still in progress: not offered as "last time".
        $this->getJson(self::URL.'?exercise_ids[]='.$exerciseId)->assertOk()->assertExactJson(['data' => []]);

        $this->patchJson("/api/v1/trainee/sessions/{$id}", ['completed_at' => now()->toIso8601String()])->assertOk();
        $this->getJson(self::URL.'?exercise_ids[]='.$exerciseId)->assertOk()->assertJsonPath('data.0.sets.0.reps', 7);
    }
}
