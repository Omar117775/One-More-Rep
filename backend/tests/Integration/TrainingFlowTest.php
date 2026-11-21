<?php

namespace Tests\Integration;

use App\Models\Exercise;
use App\Models\PersonalRecord;
use App\Models\User;
use App\Models\WorkoutAssignment;
use App\Models\WorkoutDayExercise;
use App\Models\WorkoutSession;
use App\Services\Training\PersonalRecordService;
use Illuminate\Support\Collection;

/** Workout session CRUD and personal-record recalculation (SQL candidate selection) on PostgreSQL. */
class TrainingFlowTest extends FlowTestCase
{
    protected bool $autoSubscribe = true;

    private User $trainee;

    private WorkoutAssignment $assignment;

    /** @var array<string, Exercise> */
    private array $ex = [];

    protected function setUp(): void
    {
        parent::setUp();

        $coach = $this->createCoach();
        $this->trainee = $this->createTrainee();
        $this->linkCoach($coach, $this->trainee);
        $this->ex['lift'] = $this->makeExercise(['name' => 'Bench']);
        $program = $this->makeProgram($coach, $this->ex['lift']);
        $day = $program->days->first();
        $extra = [
            'bodyweight' => $this->makeExercise(['name' => 'Pull Up', 'equipment' => 'bodyweight', 'metric_type' => 'bodyweight_reps']),
            'timed' => $this->makeExercise(['name' => 'Plank', 'metric_type' => 'duration']),
            'distance' => $this->makeExercise(['name' => 'Row Erg', 'metric_type' => 'distance_duration']),
        ];
        foreach ($extra as $i => $exercise) {
            WorkoutDayExercise::create([
                'workout_program_day_id' => $day->id, 'exercise_id' => $exercise->id,
                'sort_order' => 10 + count($this->ex), 'target_sets' => 3, 'target_reps_min' => null, 'target_reps_max' => null,
            ]);
            $this->ex[$i] = $exercise;
        }
        $this->assignment = $this->makeAssignment($coach, $this->trainee, $program);
    }

    private function logSession(array $sets, int $hoursAgo = 1)
    {
        return $this->as($this->trainee)->postJson('/api/v1/trainee/sessions', [
            'assignment_id' => $this->assignment->id,
            'started_at' => now()->subHours($hoursAgo + 1)->toIso8601String(),
            'completed_at' => now()->subHours($hoursAgo)->toIso8601String(),
            'sets' => $sets,
        ]);
    }

    private function set(string $exercise, int $n, array $fields): array
    {
        return ['exercise_id' => $this->ex[$exercise]->id, 'set_number' => $n] + $fields;
    }

    /** @return Collection<string, PersonalRecord> */
    private function records(string $exercise): Collection
    {
        return PersonalRecord::query()->where('trainee_id', $this->trainee->id)
            ->where('exercise_id', $this->ex[$exercise]->id)->get()->keyBy(fn ($r) => $r->record_type->value);
    }

    public function test_weight_reps_prs_use_max_weight_and_epley_estimate(): void
    {
        $id = $this->logSession([
            $this->set('lift', 1, ['weight_kg' => 100, 'reps' => 5]),
            $this->set('lift', 2, ['weight_kg' => 90, 'reps' => 10]),
            $this->set('lift', 3, ['weight_kg' => 60, 'reps' => 13]),
        ])->assertCreated()->json('data.id');

        $r = $this->records('lift');
        $this->assertEquals(100, $r['max_weight']->value);
        $this->assertEquals(120.00, $r['estimated_1rm']->value);
        $this->assertSame(10, $r['estimated_1rm']->reps);
        $this->assertSame($id, $r['max_weight']->workout_session_id);
    }

    public function test_bodyweight_reps_excludes_added_load(): void
    {
        $this->logSession([
            $this->set('bodyweight', 1, ['reps' => 12]),
            $this->set('bodyweight', 2, ['reps' => 15, 'added_load_kg' => 10]),
        ])->assertCreated();

        $r = $this->records('bodyweight');
        $this->assertCount(1, $r);
        $this->assertEquals(12, $r['max_bodyweight_reps']->value);
    }

    public function test_duration_and_distance_sessions_store_but_create_no_prs(): void
    {
        $this->logSession([
            $this->set('timed', 1, ['duration_seconds' => 90]),
            $this->set('distance', 1, ['duration_seconds' => 1200, 'distance_km' => 4.5]),
        ])->assertCreated()->assertJsonCount(2, 'data.sets');

        $this->assertDatabaseHas('workout_sets', ['exercise_id' => $this->ex['timed']->id, 'metric_type' => 'duration', 'duration_seconds' => 90]);
        $this->assertDatabaseHas('workout_sets', ['exercise_id' => $this->ex['distance']->id, 'metric_type' => 'distance_duration']);
        $this->assertSame(0, PersonalRecord::query()->count());
    }

    public function test_epley_ties_across_rounding_pick_the_earliest_session(): void
    {
        // 70 x 6 and 60 x 12 both estimate to exactly 84.00; the earlier session must win.
        $later = $this->logSession([$this->set('lift', 1, ['weight_kg' => 70, 'reps' => 6])], 1)->assertCreated()->json('data.id');
        $earlier = $this->logSession([$this->set('lift', 1, ['weight_kg' => 60, 'reps' => 12])], 5)->assertCreated()->json('data.id');

        $r = $this->records('lift');
        $this->assertEquals(84.0, $r['estimated_1rm']->value);
        $this->assertSame($earlier, $r['estimated_1rm']->workout_session_id);
        $this->assertSame($later, $r['max_weight']->workout_session_id);
    }

    public function test_fractional_weights_survive_the_numeric_cast_candidate_selection(): void
    {
        $this->logSession([
            $this->set('lift', 1, ['weight_kg' => 82.5, 'reps' => 4]),
            $this->set('lift', 2, ['weight_kg' => 82.25, 'reps' => 4]),
            $this->set('lift', 3, ['weight_kg' => 33.33, 'reps' => 7]),
        ])->assertCreated();

        $r = $this->records('lift');
        $this->assertEquals(82.5, $r['max_weight']->value);
        $this->assertEquals(PersonalRecordService::epley(82.5, 4), (float) $r['estimated_1rm']->value);
    }

    public function test_update_delete_and_soft_delete_recalculate_records(): void
    {
        $big = $this->logSession([$this->set('lift', 1, ['weight_kg' => 140, 'reps' => 3])])->json('data.id');
        $small = $this->logSession([$this->set('lift', 1, ['weight_kg' => 100, 'reps' => 5])], 6)->json('data.id');
        $this->assertEquals(140, $this->records('lift')['max_weight']->value);

        $this->patchJson("/api/v1/trainee/sessions/{$big}", ['sets' => [$this->set('lift', 1, ['weight_kg' => 90, 'reps' => 3])]])->assertOk();
        $this->assertEquals(100, $this->records('lift')['max_weight']->value);
        $this->assertSame($small, $this->records('lift')['max_weight']->workout_session_id);

        $this->patchJson("/api/v1/trainee/sessions/{$small}", ['completed_at' => null])->assertOk();
        $this->assertEquals(90, $this->records('lift')['max_weight']->value);

        $this->deleteJson("/api/v1/trainee/sessions/{$big}")->assertNoContent();
        $this->assertSame(0, PersonalRecord::query()->count());
        $this->assertNotNull(WorkoutSession::withTrashed()->find($big)->deleted_at);
        $this->assertNotContains($big, $this->getJson('/api/v1/trainee/sessions')->assertOk()->json('data.*.id')); // top-level ids only: nested ids may collide
    }

    public function test_soft_deleted_and_incomplete_sets_never_qualify(): void
    {
        $session = $this->makeSession($this->trainee, $this->assignment, [], [
            ['exercise_id' => $this->ex['lift']->id, 'set_number' => 1, 'weight_kg' => 100, 'reps' => 5],
            ['exercise_id' => $this->ex['lift']->id, 'set_number' => 2, 'weight_kg' => 200, 'reps' => 5, 'is_completed' => false],
        ]);
        $service = app(PersonalRecordService::class);
        $service->recalculate($this->trainee->id, $this->ex['lift']->id);
        $service->recalculate($this->trainee->id, $this->ex['lift']->id);
        $this->assertSame(2, PersonalRecord::query()->count());
        $this->assertEquals(100, $this->records('lift')['max_weight']->value);

        $session->softDeleteBy($this->trainee->id);
        $service->recalculate($this->trainee->id, $this->ex['lift']->id);
        $this->assertSame(0, PersonalRecord::query()->count());
    }
}
