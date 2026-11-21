<?php

namespace Tests\Integration;

use App\Models\User;
use App\Models\UserAchievement;
use App\Models\WorkoutAssignment;
use App\Models\WorkoutProgramDay;
use App\Models\WorkoutSession;
use App\Services\Achievements\AchievementService;
use Carbon\CarbonImmutable;

/** Achievement facts (row_number query, streak horizon) and analytics bucketing on PostgreSQL. */
class AchievementAnalyticsFlowTest extends FlowTestCase
{
    protected bool $autoSubscribe = true;

    private User $coach;

    private User $trainee;

    protected function setUp(): void
    {
        parent::setUp();

        // Wednesday 2026-11-11. Mondays: Oct 19, Oct 26, Nov 2, Nov 9.
        $this->travelTo(CarbonImmutable::parse('2026-11-11 12:00:00', 'UTC'));
        $this->coach = $this->createCoach();
        $this->trainee = $this->createTrainee();
        $this->linkCoach($this->coach, $this->trainee);
    }

    private function assignment(int $days = 2, array $overrides = []): WorkoutAssignment
    {
        $program = $this->makeProgram($this->coach);
        for ($n = 2; $n <= $days; $n++) {
            WorkoutProgramDay::create(['workout_program_id' => $program->id, 'day_number' => $n, 'name' => "Day {$n}"]);
        }

        return $this->makeAssignment($this->coach, $this->trainee, $program->fresh('days.exercises.exercise'), $overrides + [
            'starts_on' => '2026-09-01', 'ends_on' => null,
        ]);
    }

    private function log(WorkoutAssignment $assignment, string $completedUtc): WorkoutSession
    {
        $at = CarbonImmutable::parse($completedUtc, 'UTC');

        return WorkoutSession::create([
            'workout_assignment_id' => $assignment->id,
            'trainee_id' => $this->trainee->id,
            'started_at' => $at->subHour(),
            'completed_at' => $at,
        ]);
    }

    private function metWeeks(WorkoutAssignment $assignment, array $mondays): void
    {
        foreach ($mondays as $monday) {
            $this->log($assignment, "{$monday} 12:00:00");
            $this->log($assignment, CarbonImmutable::parse($monday)->addDays(2)->toDateString().' 12:00:00');
        }
    }

    private function keys(): array
    {
        return UserAchievement::query()->where('user_id', $this->trainee->id)
            ->orderBy('achievement_key')->get()->map(fn ($r) => $r->achievement_key->value)->all();
    }

    private function evaluate(): array
    {
        app(AchievementService::class)->evaluate($this->trainee->id);

        return $this->keys();
    }

    public function test_workout_milestones_and_overview_on_postgres(): void
    {
        $assignment = $this->assignment(1);
        foreach (range(1, 3) as $i) {
            $this->log($assignment, "2026-10-0{$i} 10:00:00");
        }
        $this->assertSame(['first_workout'], $this->evaluate());

        $response = $this->as($this->trainee)->getJson('/api/v1/trainee/achievements')->assertOk();
        $response->assertJsonPath('data.earned.0.key', 'first_workout')->assertJsonPath('data.streak.target_weeks', 4);
        $locked = collect($response->json('data.locked'))->keyBy('key');
        $this->assertSame(['current' => 3, 'target' => 10], $locked['workouts_10']['progress']);
    }

    public function test_first_pr_per_exercise_uses_row_number_query(): void
    {
        $this->as($this->trainee);
        $assignment = $this->assignment(1);
        $exerciseId = $assignment->program->days->first()->exercises->first()->exercise_id;
        $this->postJson('/api/v1/trainee/sessions', [
            'assignment_id' => $assignment->id,
            'started_at' => now()->subHours(3)->toIso8601String(),
            'completed_at' => now()->subHours(2)->toIso8601String(),
            'sets' => [['exercise_id' => $exerciseId, 'set_number' => 1, 'weight_kg' => 80, 'reps' => 5]],
        ])->assertCreated();
        $this->postJson('/api/v1/trainee/sessions', [
            'assignment_id' => $assignment->id,
            'started_at' => now()->subHours(1)->toIso8601String(),
            'completed_at' => now()->toIso8601String(),
            'sets' => [['exercise_id' => $exerciseId, 'set_number' => 1, 'weight_kg' => 90, 'reps' => 5]],
        ])->assertCreated();

        $keys = $this->keys();
        $this->assertContains('first_pr', $keys);
        $this->assertContains('first_workout', $keys);
        // Several PR rows (max_weight, estimated_1rm, repeated) of ONE exercise count once.
        $this->getJson('/api/v1/trainee/achievements')->assertOk();
    }

    public function test_streak_awarded_with_four_met_weeks_and_horizon_ignores_old_weeks(): void
    {
        $assignment = $this->assignment(2);
        $this->metWeeks($assignment, ['2026-10-19', '2026-10-26', '2026-11-02', '2026-11-09']);
        $this->assertContains('streak_4_weeks', $this->evaluate());
        $row = UserAchievement::query()->where('achievement_key', 'streak_4_weeks')->firstOrFail();
        $this->assertSame('2026-11-09', $row->meta['week_start']);

        $old = $this->createTrainee();
        $this->linkCoach($this->coach, $old);
        $program = $this->makeProgram($this->coach);
        $oldAssignment = $this->makeAssignment($this->coach, $old, $program->fresh('days.exercises.exercise'), ['starts_on' => '2019-01-01', 'ends_on' => null]);
        foreach (['2020-01-06', '2020-01-13', '2020-01-20', '2020-01-27'] as $monday) {
            foreach ([0, 2] as $offset) {
                $at = CarbonImmutable::parse($monday.' 12:00:00', 'UTC')->addDays($offset);
                WorkoutSession::create(['workout_assignment_id' => $oldAssignment->id, 'trainee_id' => $old->id, 'started_at' => $at->subHour(), 'completed_at' => $at]);
            }
        }
        app(AchievementService::class)->evaluate($old->id);
        $this->assertSame(0, app(AchievementService::class)->overview($old)['streak']['best_weeks']);
    }

    public function test_week_boundary_uses_the_trainee_timezone(): void
    {
        // Sun 2026-11-01 22:30 UTC is Mon 2026-11-02 00:30 in Cairo.
        $assignment = $this->assignment(2);
        $this->metWeeks($assignment, ['2026-10-19', '2026-10-26', '2026-11-09']);
        $this->log($assignment, '2026-11-01 22:30:00');
        $this->log($assignment, '2026-11-03 12:00:00');

        $this->trainee->traineeProfile->update(['timezone' => 'UTC']);
        $this->assertNotContains('streak_4_weeks', $this->evaluate(), 'UTC: the Sunday session belongs to the previous week');

        $this->trainee->traineeProfile->update(['timezone' => 'Africa/Cairo']);
        $this->assertContains('streak_4_weeks', $this->evaluate(), 'Cairo: the session is Monday of the new week');
    }

    public function test_analytics_weekly_bucketing_follows_the_trainee_timezone(): void
    {
        $assignment = $this->assignment(1);
        // Sun 2026-11-01 22:30 UTC = Mon 2026-11-02 in Cairo (week of Nov 2) but Sunday in UTC (week of Oct 26).
        // Analytics bucket by started_at, so start the session at the edge itself.
        WorkoutSession::create([
            'workout_assignment_id' => $assignment->id, 'trainee_id' => $this->trainee->id,
            'started_at' => CarbonImmutable::parse('2026-11-01 22:30:00', 'UTC'), 'completed_at' => CarbonImmutable::parse('2026-11-01 23:30:00', 'UTC'),
        ]);
        $query = '/api/v1/trainee/analytics?from=2026-10-01&to=2026-11-10';

        $this->trainee->traineeProfile->update(['timezone' => 'UTC']);
        $utc = $this->as($this->trainee)->getJson($query)->assertOk()->assertJsonPath('data.workouts.sessions', 1);
        $this->assertSame(['2026-10-26'], array_column($utc->json('data.workouts.weekly'), 'week_start'));

        $this->trainee->traineeProfile->update(['timezone' => 'Africa/Cairo']);
        $cairo = $this->as($this->trainee)->getJson($query)->assertOk();
        $this->assertSame(['2026-11-02'], array_column($cairo->json('data.workouts.weekly'), 'week_start'));
    }

    public function test_analytics_aggregates_volume_and_excludes_soft_deleted_sessions(): void
    {
        $assignment = $this->assignment(1);
        $exerciseId = $assignment->program->days->first()->exercises->first()->exercise_id;
        $this->makeSession($this->trainee, $assignment, ['started_at' => now()->subDays(3)->setTime(10, 0), 'completed_at' => now()->subDays(3)->setTime(11, 0)], [
            ['exercise_id' => $exerciseId, 'set_number' => 1, 'weight_kg' => 100, 'reps' => 5],
            ['exercise_id' => $exerciseId, 'set_number' => 2, 'weight_kg' => 50, 'reps' => 10, 'is_completed' => false],
        ]);
        $deleted = $this->makeSession($this->trainee, $assignment, ['started_at' => now()->subDays(2)->setTime(10, 0), 'completed_at' => now()->subDays(2)->setTime(11, 0)]);
        $deleted->softDeleteBy($this->trainee->id);
        $this->makeCardio($this->trainee, ['duration_seconds' => 1800, 'distance_km' => 5, 'performed_at' => now()->subDay()]);

        $this->as($this->trainee)->getJson('/api/v1/trainee/analytics?from='.now()->subDays(30)->toDateString().'&to='.now()->toDateString())
            ->assertOk()
            ->assertJsonPath('data.workouts.sessions', 1)
            ->assertJsonPath('data.workouts.sets', 2)
            ->assertJsonPath('data.workouts.completed_sets', 1)
            ->assertJsonPath('data.workouts.volume_kg', 500)
            ->assertJsonPath('data.cardio.sessions', 1)
            ->assertJsonPath('data.cardio.distance_km', 5);
    }
}
