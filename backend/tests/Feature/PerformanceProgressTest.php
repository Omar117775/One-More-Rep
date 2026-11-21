<?php

namespace Tests\Feature;

use App\Models\Exercise;
use App\Models\User;
use App\Models\WorkoutAssignment;
use App\Models\WorkoutProgram;
use App\Services\Training\PersonalRecordService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;

/** Owner decision J: progress is compared only between equivalent configurations of the same exercise. */
class PerformanceProgressTest extends FeatureTestCase
{
    use CreatesTrainingData;
    use CreatesUsers;

    /** @return array{coach: User, trainee: User, program: WorkoutProgram, assignment: WorkoutAssignment, exercise: Exercise} */
    private function context(?Exercise $exercise = null): array
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $this->linkCoach($coach, $trainee);
        $program = $this->makeProgram($coach, $exercise);
        $assignment = $this->makeAssignment($coach, $trainee, $program);

        return compact('coach', 'trainee', 'program', 'assignment') + ['exercise' => $program->days->first()->exercises->first()->exercise];
    }

    /** One completed session at $daysAgo with the given [set_number, weight, reps] triples. */
    private function logDay(array $c, int $daysAgo, array $sets): void
    {
        $at = CarbonImmutable::now()->subDays($daysAgo)->subHour();
        $this->makeSession($c['trainee'], $c['assignment'], ['started_at' => $at, 'completed_at' => $at->addMinutes(50)], array_map(
            fn (array $s) => ['exercise_id' => $c['exercise']->id, 'set_number' => $s[0], 'weight_kg' => $s[1], 'reps' => $s[2]],
            $sets,
        ));
    }

    private function progress(array $c, string $query = '')
    {
        Sanctum::actingAs($c['trainee']);

        return $this->getJson("/api/v1/trainee/performance/exercises/{$c['exercise']->id}/progress{$query}")->assertOk();
    }

    public function test_reps_at_the_same_weight_are_compared(): void
    {
        $c = $this->context();
        $this->logDay($c, 14, [[1, 40, 8]]);
        $this->logDay($c, 7, [[1, 40, 9]]);

        $response = $this->progress($c);
        $sessions = $response->json('data.sessions');

        $this->assertCount(2, $sessions);
        $this->assertNull($sessions[0]['configurations'][0]['reps_delta'], 'first time at this weight has nothing to compare with');
        $this->assertSame(1, $sessions[1]['configurations'][0]['reps_delta']);
        $this->assertSame('40.00', $sessions[1]['configurations'][0]['weight_kg']);
    }

    public function test_different_weights_are_never_compared(): void
    {
        $c = $this->context();
        $this->logDay($c, 14, [[1, 40, 8]]);
        $this->logDay($c, 7, [[1, 50, 6]]);

        $sessions = $this->progress($c)->json('data.sessions');

        $this->assertNull($sessions[1]['configurations'][0]['reps_delta']);
        // Max weight is its own measure: +10 kg, independent of the rep counts.
        $this->assertEquals(10.0, $sessions[1]['max_weight_delta_kg']);
    }

    public function test_deltas_use_the_previous_session_inside_the_n_plus_one_window_and_skip_other_weights(): void
    {
        $c = $this->context();
        $this->logDay($c, 21, [[1, 40, 8]]);
        $this->logDay($c, 14, [[1, 50, 5]]);
        $this->logDay($c, 7, [[1, 40, 10]]);

        // Two sessions: the 50 kg session in between is skipped, the delta refers to the 40 kg session (+2 reps).
        $sessions = $this->progress($c, '?sessions=2')->json('data.sessions');
        $this->assertCount(2, $sessions);
        $this->assertNull($sessions[0]['configurations'][0]['reps_delta']);

        $all = $this->progress($c, '?sessions=3')->json('data.sessions');
        $this->assertSame(2, $all[2]['configurations'][0]['reps_delta']);

        // The query only looks at the last N+1 sessions: with N = 1 the 40 kg session is out of reach, so no delta.
        $one = $this->progress($c, '?sessions=1')->json('data.sessions');
        $this->assertCount(1, $one);
        $this->assertNull($one[0]['configurations'][0]['reps_delta']);
    }

    public function test_volume_estimated_one_rm_and_personal_records(): void
    {
        $c = $this->context();
        $this->logDay($c, 3, [[1, 40, 10], [2, 50, 5]]);

        $session = $this->progress($c)->json('data.sessions.0');

        $this->assertEquals(40 * 10 + 50 * 5, $session['volume_kg']);
        $this->assertSame(2, $session['sets']);
        $this->assertEquals(50.0, $session['max_weight_kg']);
        $this->assertEquals(round(50 * (1 + 5 / 30), 2) > round(40 * (1 + 10 / 30), 2) ? round(50 * (1 + 5 / 30), 2) : round(40 * (1 + 10 / 30), 2), $session['estimated_1rm_kg']);
        app(PersonalRecordService::class)->recalculateExercises($c['trainee']->id, [$c['exercise']->id]);
        $this->assertContains('max_weight', array_column($this->progress($c)->json('data.personal_records'), 'record_type'));
    }

    public function test_incomplete_sets_and_deleted_or_open_sessions_do_not_count(): void
    {
        $c = $this->context();
        $this->makeSession($c['trainee'], $c['assignment'], ['started_at' => now()->subDays(2), 'completed_at' => now()->subDays(2)->addHour()], [
            ['exercise_id' => $c['exercise']->id, 'set_number' => 1, 'weight_kg' => 40, 'reps' => 8, 'is_completed' => false],
            ['exercise_id' => $c['exercise']->id, 'set_number' => 2, 'weight_kg' => 40, 'reps' => 6],
        ]);
        $this->makeSession($c['trainee'], $c['assignment'], ['started_at' => now()->subDay(), 'completed_at' => null], [
            ['exercise_id' => $c['exercise']->id, 'set_number' => 1, 'weight_kg' => 99, 'reps' => 1],
        ]);

        $sessions = $this->progress($c)->json('data.sessions');

        $this->assertCount(1, $sessions);
        $this->assertSame(1, $sessions[0]['sets']);
        $this->assertSame(6, $sessions[0]['configurations'][0]['best_reps']);
    }

    public function test_summary_totals_frequency_and_personal_records(): void
    {
        $c = $this->context();
        $this->logDay($c, 1, [[1, 40, 10], [2, 40, 8]]);
        $this->logDay($c, 3, [[1, 60, 5]]);
        $this->logDay($c, 40, [[1, 100, 1]]); // outside a week and a month

        Sanctum::actingAs($c['trainee']);
        $week = $this->getJson('/api/v1/trainee/performance/summary?period=week')->assertOk()->json('data');

        $this->assertSame(3, $week['sets']);
        $this->assertSame(23, $week['reps']);
        $this->assertEquals(40 * 10 + 40 * 8 + 60 * 5, $week['volume_kg']);
        $this->assertSame(2, $week['sessions']);
        $this->assertSame(2, $week['active_days']);
        $this->assertEquals(2.0, $week['sessions_per_week']);
        $this->assertSame($c['exercise']->id, $week['top_exercises'][0]['exercise_id']);

        $this->assertSame(3, $this->getJson('/api/v1/trainee/performance/summary?period=month')->json('data.sets'));
        $this->assertSame(4, $this->getJson('/api/v1/trainee/performance/summary?period=90d')->json('data.sets'));
        $this->getJson('/api/v1/trainee/performance/summary?period=year')->assertStatus(422);
    }

    public function test_tenant_isolation(): void
    {
        $shared = $this->makeExercise();
        $mine = $this->context($shared);
        $this->logDay($mine, 2, [[1, 40, 8]]);
        $theirs = $this->context($shared);
        $this->logDay($theirs, 2, [[1, 200, 3]]);

        // Their numbers never show in mine, even when asking for the same exercise id.
        Sanctum::actingAs($mine['trainee']);
        $history = $this->getJson("/api/v1/trainee/performance/exercises/{$shared->id}/history")->assertOk()->json('data');
        $this->assertCount(1, $history);
        $this->assertSame([], array_values(array_filter($history, fn ($r) => $r['weight_kg'] === '200.00')));

        $summary = $this->getJson('/api/v1/trainee/performance/summary?period=week')->json('data');
        $this->assertSame(1, $summary['sets']);

        // A private exercise of another user is a 404, not an empty page.
        $private = Exercise::create(['created_by' => $theirs['trainee']->id, 'name' => 'Secret move', 'muscle_group' => 'chest', 'equipment' => 'barbell', 'instructions' => 'x', 'is_public' => false]);
        $this->getJson("/api/v1/trainee/performance/exercises/{$private->id}/history")->assertNotFound();
        $this->getJson("/api/v1/trainee/performance/exercises/{$private->id}/progress")->assertNotFound();
        $this->getJson('/api/v1/trainee/performance/exercises/999999/history')->assertNotFound();

        // Coaches and admins have no access to these trainee endpoints.
        Sanctum::actingAs($mine['coach']);
        $this->getJson('/api/v1/trainee/performance/summary')->assertStatus(403);
    }

    public function test_history_keyset_pagination(): void
    {
        $c = $this->context();
        foreach (range(1, 5) as $day) {
            $this->logDay($c, $day, [[1, 40 + $day, 8], [2, 40 + $day, 7]]);
        }

        Sanctum::actingAs($c['trainee']);
        $url = "/api/v1/trainee/performance/exercises/{$c['exercise']->id}/history";
        $seen = [];
        $cursor = null;
        $pages = 0;

        do {
            $page = $this->getJson($url.'?per_page=4'.($cursor ? '&cursor='.$cursor : ''))->assertOk()->json();
            $seen = array_merge($seen, array_column($page['data'], 'set_id'));
            $cursor = $page['meta']['next_cursor'];
            $pages++;
        } while ($cursor !== null && $pages < 10);

        $this->assertSame(3, $pages);
        $this->assertCount(10, $seen);
        $this->assertCount(10, array_unique($seen), 'no row appears twice across pages');
        // Newest first.
        $first = $this->getJson($url.'?per_page=4')->json('data');
        $this->assertGreaterThanOrEqual($first[3]['performed_at'], $first[0]['performed_at']);

        $this->getJson($url.'?cursor=garbage')->assertStatus(422);
        $this->getJson($url.'?per_page=101')->assertStatus(422);
    }

    public function test_bodyweight_and_distance_configurations_are_separate(): void
    {
        $c = $this->context();
        $bodyweight = Exercise::create(['created_by' => $c['coach']->id, 'name' => 'Pull-up', 'muscle_group' => 'back', 'equipment' => 'bodyweight', 'instructions' => 'x', 'is_public' => true, 'metric_type' => 'bodyweight_reps']);
        $program = $this->makeProgram($c['coach'], $bodyweight);
        $assignment = $this->makeAssignment($c['coach'], $c['trainee'], $program);

        foreach ([[10, 8, null], [5, 9, null], [5, 5, 10]] as [$daysAgo, $reps, $load]) {
            $at = CarbonImmutable::now()->subDays($daysAgo);
            $this->makeSession($c['trainee'], $assignment, ['started_at' => $at, 'completed_at' => $at->addHour()], [
                ['exercise_id' => $bodyweight->id, 'set_number' => 1, 'metric_type' => 'bodyweight_reps', 'reps' => $reps, 'added_load_kg' => $load],
            ]);
        }

        Sanctum::actingAs($c['trainee']);
        $sessions = $this->getJson("/api/v1/trainee/performance/exercises/{$bodyweight->id}/progress")->assertOk()->json('data.sessions');

        $this->assertSame(1, $sessions[1]['configurations'][0]['reps_delta'], 'bodyweight 8 -> 9 is +1');
        // Weighted pull-ups (+10 kg) are a different configuration and have no previous value.
        $weighted = collect($sessions[1]['configurations'])->firstWhere('added_load_kg', '10.00') ?? collect($sessions[2]['configurations'])->firstWhere('added_load_kg', '10.00');
        $this->assertNotNull($weighted);
        $this->assertNull($weighted['reps_delta']);
    }

    public function test_tampered_and_malformed_cursors_are_rejected(): void
    {
        $c = $this->context();
        $this->logDay($c, 1, [[1, 40, 8], [2, 40, 8]]);
        Sanctum::actingAs($c['trainee']);
        $url = "/api/v1/trainee/performance/exercises/{$c['exercise']->id}/history?per_page=1&cursor=";
        $encode = fn (array $payload) => rtrim(strtr(base64_encode(json_encode($payload)), '+/', '-_'), '=');

        $valid = $this->getJson($url)->assertOk()->json('meta.next_cursor');
        $this->assertNotNull($valid);
        $this->getJson($url.$valid)->assertOk();

        $bad = [
            'garbage',
            $encode(['t' => 'not a date', 'i' => 1]),
            $encode(['t' => "2026-11-05 10:00:00' OR 1=1 --", 'i' => 1]),
            $encode(['t' => '2026-13-45 99:99:99', 'i' => 1]),
            $encode(['t' => '2026-02-31 10:00:00', 'i' => 1]),
            $encode(['t' => '2026-11-05T10:00:00Z', 'i' => 1]),
            $encode(['t' => '1970-01-01 00:00:00', 'i' => 1]),
            $encode(['t' => '2026-11-05 10:00:00', 'i' => '1; DROP TABLE x']),
            $encode(['t' => '2026-11-05 10:00:00', 'i' => -4]),
            $encode(['t' => '2026-11-05 10:00:00']),
            $encode(['t' => ['x'], 'i' => 1]),
            rtrim(strtr(base64_encode('{"t":'), '+/', '-_'), '='),
            str_repeat('A', 300),
        ];

        foreach ($bad as $cursor) {
            $this->getJson($url.urlencode($cursor))->assertStatus(422)->assertJsonValidationErrors('cursor');
        }
    }

    public function test_a_set_whose_trainee_differs_from_its_session_is_never_counted(): void
    {
        $c = $this->context();
        $other = $this->createTrainee();
        $this->logDay($c, 1, [[1, 40, 8]]);
        // Corrupt row: the set claims the caller, but the session belongs to someone else.
        $foreign = $this->makeSession($other, $this->makeAssignment($c['coach'], $other, $c['program']), [], [['exercise_id' => $c['exercise']->id, 'set_number' => 1, 'weight_kg' => 300, 'reps' => 1]]);
        DB::table('workout_sets')->where('workout_session_id', $foreign->id)->update(['trainee_id' => $c['trainee']->id]);

        Sanctum::actingAs($c['trainee']);
        $history = $this->getJson("/api/v1/trainee/performance/exercises/{$c['exercise']->id}/history")->assertOk()->json('data');
        $this->assertCount(1, $history);
        $this->assertSame(1, $this->progress($c)->json('data.sessions.0.sets'));
        $this->assertSame(1, $this->getJson('/api/v1/trainee/performance/summary?period=week')->json('data.sets'));
    }
}
