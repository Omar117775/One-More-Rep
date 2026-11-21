<?php

namespace Tests\Feature;

use App\Enums\Enums\ScheduleEntryStatus;
use App\Enums\Enums\WorkoutAssignmentStatus;
use App\Models\CoachTraineeRelationship;
use App\Models\PersonalRecord;
use App\Models\Role;
use App\Models\ScheduleEntry;
use App\Models\User;
use App\Models\UserAchievement;
use App\Models\WorkoutAssignment;
use App\Models\WorkoutProgramDay;
use App\Models\WorkoutSession;
use App\Models\WorkoutSet;
use App\Services\Achievements\AchievementService;
use App\Services\Training\PersonalRecordService;
use App\Services\Training\ScheduleService;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;

class AchievementsTest extends FeatureTestCase
{
    use CreatesTrainingData;
    use CreatesUsers;

    // Wednesday 2026-11-11 12:00 UTC. Mondays: Oct 19, Oct 26, Nov 2, Nov 9 (current week).
    private const NOW = '2026-11-11 12:00:00';

    private User $coach;

    private User $trainee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse(self::NOW, 'UTC'));
        $this->coach = $this->createCoach();
        $this->trainee = $this->createTrainee();
        $this->linkCoach($this->coach, $this->trainee);
    }

    private function service(): AchievementService
    {
        return app(AchievementService::class);
    }

    private function keys(?User $user = null): array
    {
        return UserAchievement::query()->where('user_id', ($user ?? $this->trainee)->id)
            ->orderBy('achievement_key')->get()->map(fn ($r) => $r->achievement_key->value)->all();
    }

    /** Assignment of a program with $days training days, active over the whole test period. */
    private function assignment(int $days = 2, array $overrides = [], ?User $trainee = null): WorkoutAssignment
    {
        $program = $this->makeProgram($this->coach);
        for ($n = 2; $n <= $days; $n++) {
            WorkoutProgramDay::create(['workout_program_id' => $program->id, 'day_number' => $n, 'name' => "Day {$n}"]);
        }
        $program = $program->fresh('days.exercises.exercise');

        $assignment = $this->makeAssignment($this->coach, $trainee ?? $this->trainee, $program, array_merge([
            'starts_on' => '2026-09-01',
            'ends_on' => null,
        ], $overrides));

        if ($days === 0) {
            // Program with no training days (rows only removed after the assignment loaded its exercises).
            DB::table('workout_program_days')->where('workout_program_id', $program->id)->delete();
        }

        return $assignment;
    }

    private function log(WorkoutAssignment $assignment, string $completedUtc, ?User $trainee = null, bool $completed = true): WorkoutSession
    {
        $at = CarbonImmutable::parse($completedUtc, 'UTC');

        return WorkoutSession::create([
            'workout_assignment_id' => $assignment->id,
            'trainee_id' => ($trainee ?? $this->trainee)->id,
            'started_at' => $at->subHour(),
            'completed_at' => $completed ? $at : null,
        ]);
    }

    /** Two distinct training days in each given Monday-week (Monday and Wednesday, midday UTC). */
    private function metWeeks(WorkoutAssignment $assignment, array $mondays): void
    {
        foreach ($mondays as $monday) {
            $this->log($assignment, "{$monday} 12:00:00");
            $this->log($assignment, CarbonImmutable::parse($monday)->addDays(2)->toDateString().' 12:00:00');
        }
    }

    // --- workout-count rules -------------------------------------------------------------------

    public function test_workout_count_milestones_award_at_exact_boundaries(): void
    {
        $assignment = $this->assignment(1);

        $this->assertSame([], $this->service()->evaluate($this->trainee->id));

        for ($i = 1; $i <= 9; $i++) {
            $this->log($assignment, '2026-10-01 10:00:00');
        }
        $this->service()->evaluate($this->trainee->id);
        $this->assertSame(['first_workout'], $this->keys());

        $this->log($assignment, '2026-10-02 10:00:00');
        $this->assertSame(['workouts_10'], $this->service()->evaluate($this->trainee->id));

        for ($i = 11; $i <= 49; $i++) {
            $this->log($assignment, '2026-10-03 10:00:00');
        }
        $this->service()->evaluate($this->trainee->id);
        $this->assertNotContains('workouts_50', $this->keys());

        $this->log($assignment, '2026-10-04 10:00:00');
        $this->assertSame(['workouts_50'], $this->service()->evaluate($this->trainee->id));

        for ($i = 51; $i <= 100; $i++) {
            $this->log($assignment, '2026-10-05 10:00:00');
        }
        $this->assertSame(['workouts_100'], $this->service()->evaluate($this->trainee->id));
    }

    public function test_only_completed_non_deleted_sessions_count(): void
    {
        $assignment = $this->assignment(1);
        $this->log($assignment, '2026-10-01 10:00:00', null, false);
        $deleted = $this->log($assignment, '2026-10-02 10:00:00');
        $deleted->softDeleteBy($this->trainee->id);

        $this->assertSame([], $this->service()->evaluate($this->trainee->id));

        $this->log($assignment, '2026-10-03 10:00:00');
        $this->assertSame(['first_workout'], $this->service()->evaluate($this->trainee->id));
    }

    public function test_earned_at_is_the_source_completion_time_and_never_revoked_after_soft_delete(): void
    {
        $assignment = $this->assignment(1);
        $session = $this->log($assignment, '2026-10-01 10:00:00');
        $this->service()->evaluate($this->trainee->id);

        $row = UserAchievement::query()->where('user_id', $this->trainee->id)->firstOrFail();
        $this->assertSame('2026-10-01 10:00:00', $row->earned_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('workout_session', $row->source_type);
        $this->assertSame($session->id, $row->source_id);

        $session->softDeleteBy($this->trainee->id);
        $this->service()->evaluate($this->trainee->id);

        $this->assertSame(['first_workout'], $this->keys());
    }

    public function test_repeated_and_racing_evaluations_never_duplicate(): void
    {
        $assignment = $this->assignment(1);
        $this->log($assignment, '2026-10-01 10:00:00');

        $this->assertSame(['first_workout'], $this->service()->evaluate($this->trainee->id));
        $this->assertSame([], $this->service()->evaluate($this->trainee->id));
        $this->assertSame([], $this->service()->evaluate($this->trainee->id));

        // A concurrent evaluator that already inserted the row: insert-or-ignore swallows the conflict.
        DB::table('user_achievements')->where('user_id', $this->trainee->id)->delete();
        $row = [
            'user_id' => $this->trainee->id, 'achievement_key' => 'first_workout',
            'earned_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ];
        DB::table('user_achievements')->insert($row);
        $this->assertSame([], $this->service()->evaluate($this->trainee->id));
        $this->assertSame(1, UserAchievement::query()->where('user_id', $this->trainee->id)->count());

        // The unique index is the backstop.
        $this->expectException(QueryException::class);
        DB::table('user_achievements')->insert($row);
    }

    // --- personal-record rules -----------------------------------------------------------------

    private function sessionWithPrs(int $exerciseCount): void
    {
        $assignment = $this->assignment(1);
        $sets = [];
        for ($n = 1; $n <= $exerciseCount; $n++) {
            $exercise = $this->makeExercise(['name' => "Lift {$n}"]);
            $sets[] = ['exercise_id' => $exercise->id, 'set_number' => $n, 'weight_kg' => 50 + $n, 'reps' => 5];
        }
        $session = $this->makeSession($this->trainee, $assignment, ['completed_at' => '2026-10-01 10:00:00'], $sets);
        app(PersonalRecordService::class)->recalculateForSession($session);
    }

    public function test_pr_achievements_count_distinct_exercises_not_record_types(): void
    {
        $this->sessionWithPrs(9);
        // 9 exercises x 2 record types = 18 rows, but only 9 distinct exercises.
        $this->assertSame(18, PersonalRecord::query()->where('trainee_id', $this->trainee->id)->count());
        $this->service()->evaluate($this->trainee->id);
        $this->assertSame(['first_pr', 'first_workout'], $this->keys());
    }

    public function test_ten_distinct_exercise_prs_award_prs_10(): void
    {
        $this->sessionWithPrs(10);
        $this->service()->evaluate($this->trainee->id);
        $this->assertContains('prs_10', $this->keys());
        $this->assertContains('first_pr', $this->keys());
    }

    public function test_prs_of_a_soft_deleted_session_do_not_qualify(): void
    {
        $this->sessionWithPrs(1);
        $session = WorkoutSession::query()->where('trainee_id', $this->trainee->id)->firstOrFail();
        $session->softDeleteBy($this->trainee->id);
        app(PersonalRecordService::class)->recalculateExercises($this->trainee->id, $session->sets()->pluck('exercise_id')->all());

        $this->assertSame([], $this->service()->evaluate($this->trainee->id));
    }

    // --- weekly streak -------------------------------------------------------------------------

    private function streakAwarded(): bool
    {
        $this->service()->evaluate($this->trainee->id);

        return in_array('streak_4_weeks', $this->keys(), true);
    }

    private function streak(): array
    {
        return $this->service()->overview($this->trainee)['streak'];
    }

    public function test_four_consecutive_met_weeks_award_the_streak_with_the_meeting_session_time(): void
    {
        $assignment = $this->assignment(2);
        $this->metWeeks($assignment, ['2026-10-19', '2026-10-26', '2026-11-02', '2026-11-09']);

        $this->assertTrue($this->streakAwarded());
        $row = UserAchievement::query()->where('achievement_key', 'streak_4_weeks')->firstOrFail();
        // Target is 2 days, met by the Wednesday session of the 4th week.
        $this->assertSame('2026-11-11 12:00:00', $row->earned_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-09', $row->meta['week_start']);
        $this->assertSame(['current_weeks' => 4, 'best_weeks' => 4, 'target_weeks' => 4], $this->streak());
    }

    public function test_running_current_week_is_pending_not_broken(): void
    {
        $assignment = $this->assignment(2);
        $this->metWeeks($assignment, ['2026-10-19', '2026-10-26', '2026-11-02']);
        $this->log($assignment, '2026-11-09 12:00:00'); // 1 of 2 days so far

        $this->assertFalse($this->streakAwarded());
        $this->assertSame(3, $this->streak()['current_weeks']);
    }

    public function test_finished_week_below_target_breaks_the_streak(): void
    {
        $assignment = $this->assignment(2);
        $this->metWeeks($assignment, ['2026-10-19', '2026-11-02', '2026-11-09']);
        $this->log($assignment, '2026-10-26 12:00:00'); // only 1 of 2 days

        $this->assertFalse($this->streakAwarded());
        $this->assertSame(['current_weeks' => 2, 'best_weeks' => 2, 'target_weeks' => 4], $this->streak());
    }

    public function test_two_sessions_on_one_day_are_a_single_training_day(): void
    {
        $assignment = $this->assignment(2);
        $this->metWeeks($assignment, ['2026-10-19', '2026-10-26', '2026-11-09']);
        $this->log($assignment, '2026-11-02 08:00:00');
        $this->log($assignment, '2026-11-02 18:00:00');

        $this->assertFalse($this->streakAwarded());
    }

    public function test_soft_deleted_session_drops_a_week_below_target_for_new_evaluations(): void
    {
        $assignment = $this->assignment(2);
        $this->metWeeks($assignment, ['2026-10-19', '2026-10-26', '2026-11-02', '2026-11-09']);
        WorkoutSession::query()->where('completed_at', '2026-10-28 12:00:00')->firstOrFail()->softDeleteBy($this->trainee->id);

        $this->assertFalse($this->streakAwarded());
    }

    public function test_week_boundary_uses_the_trainee_timezone(): void
    {
        // Sun 2026-11-01 22:30 UTC is Mon 2026-11-02 00:30 in Cairo (UTC+2) but still Sunday in UTC.
        $assignment = $this->assignment(2);
        $this->metWeeks($assignment, ['2026-10-19', '2026-10-26', '2026-11-09']);
        $this->log($assignment, '2026-11-01 22:30:00');
        $this->log($assignment, '2026-11-03 12:00:00');

        $this->trainee->traineeProfile->update(['timezone' => 'UTC']);
        $this->assertFalse($this->streakAwarded(), 'UTC: the Sunday session belongs to the previous week');

        $this->trainee->traineeProfile->update(['timezone' => 'Africa/Cairo']);
        $this->assertTrue($this->streakAwarded(), 'Cairo: the session is Monday of the new week');
    }

    public function test_week_without_an_applicable_program_is_ineligible_and_breaks_the_run(): void
    {
        // Assignment starts Wednesday Oct 21: the week of Oct 19 is not fully covered.
        $assignment = $this->assignment(2, ['starts_on' => '2026-10-21']);
        $this->metWeeks($assignment, ['2026-10-19', '2026-10-26', '2026-11-02', '2026-11-09']);

        $this->assertFalse($this->streakAwarded());
        $this->assertSame(3, $this->streak()['best_weeks']);
    }

    public function test_program_change_during_a_week_makes_that_week_ineligible(): void
    {
        $first = $this->assignment(2, ['ends_on' => '2026-10-28', 'status' => WorkoutAssignmentStatus::ENDED]);
        $second = $this->assignment(2, ['starts_on' => '2026-10-29']);
        $this->metWeeks($first, ['2026-10-19']);
        $this->metWeeks($second, ['2026-10-26', '2026-11-02', '2026-11-09']);

        $this->assertFalse($this->streakAwarded());
        $this->assertSame(2, $this->streak()['best_weeks']);
    }

    public function test_overlapping_assignments_and_empty_programs_are_ineligible(): void
    {
        $a = $this->assignment(2);
        $this->assignment(2); // second assignment covering the same weeks: ambiguous target
        $this->metWeeks($a, ['2026-10-19', '2026-10-26', '2026-11-02', '2026-11-09']);
        $this->assertFalse($this->streakAwarded());

        $other = $this->createTrainee();
        $this->linkCoach($this->coach, $other);
        $empty = $this->assignment(0, [], $other);
        foreach (['2026-10-19', '2026-10-26', '2026-11-02', '2026-11-09'] as $monday) {
            $this->log($empty, "{$monday} 12:00:00", $other);
        }
        $this->service()->evaluate($other->id);
        $this->assertNotContains('streak_4_weeks', $this->keys($other));
    }

    public function test_rest_days_do_not_break_a_streak_and_target_follows_the_program(): void
    {
        // 3-day program: three distinct days per week; the days without sessions are rest days.
        $assignment = $this->assignment(3);
        foreach (['2026-10-19', '2026-10-26', '2026-11-02', '2026-11-09'] as $monday) {
            foreach ([0, 1, 2] as $offset) {
                $this->log($assignment, CarbonImmutable::parse($monday)->addDays($offset)->toDateString().' 12:00:00');
            }
        }
        $this->assertTrue($this->streakAwarded());
    }

    // --- hooks, API, gating, isolation ---------------------------------------------------------

    public function test_logging_a_session_through_the_api_awards_after_commit_and_delete_does_not_revoke(): void
    {
        $assignment = $this->assignment(1, ['starts_on' => '2026-11-01']);
        $exercise = $assignment->program->days->first()->exercises->first()->exercise;
        Sanctum::actingAs($this->trainee);

        $id = $this->postJson('/api/v1/trainee/sessions', [
            'assignment_id' => $assignment->id,
            'started_at' => '2026-11-11T10:00:00Z',
            'completed_at' => '2026-11-11T11:00:00Z',
            'sets' => [['exercise_id' => $exercise->id, 'set_number' => 1, 'weight_kg' => 60, 'reps' => 10, 'is_completed' => true]],
        ])->assertCreated()->json('data.id');

        $this->assertSame(['first_pr', 'first_workout'], $this->keys());

        $this->deleteJson("/api/v1/trainee/sessions/{$id}")->assertNoContent();
        $this->assertSame(['first_pr', 'first_workout'], $this->keys());
    }

    public function test_trainee_overview_lists_earned_locked_progress_and_streak(): void
    {
        $assignment = $this->assignment(1);
        foreach (range(1, 3) as $i) {
            $this->log($assignment, "2026-10-0{$i} 10:00:00");
        }
        $this->service()->evaluate($this->trainee->id);
        Sanctum::actingAs($this->trainee);

        $response = $this->getJson('/api/v1/trainee/achievements')->assertOk();
        $response->assertJsonPath('data.earned.0.key', 'first_workout')
            ->assertJsonPath('data.streak.target_weeks', 4);
        $locked = collect($response->json('data.locked'))->keyBy('key');
        $this->assertSame(['current' => 3, 'target' => 10], $locked['workouts_10']['progress']);
        $this->assertSame(['current' => 0, 'target' => 1], $locked['first_pr']['progress']);
        $this->assertNotNull($response->json('data.earned.0.earned_at'));
        $this->assertCount(7, array_merge($response->json('data.earned'), $response->json('data.locked')));
    }

    public function test_expired_trainee_can_read_and_evaluation_keeps_working(): void
    {
        $assignment = $this->assignment(1);
        $this->log($assignment, '2026-10-01 10:00:00');
        $this->expireSubscriptions($this->trainee);

        $this->assertSame(['first_workout'], $this->service()->evaluate($this->trainee->id));
        Sanctum::actingAs($this->trainee);
        $this->getJson('/api/v1/trainee/achievements')->assertOk()->assertJsonPath('data.earned.0.key', 'first_workout');
    }

    public function test_trainee_only_sees_their_own_achievements(): void
    {
        $other = $this->createTrainee();
        $this->log($this->assignment(1, [], $other), '2026-10-01 10:00:00', $other);
        $this->service()->evaluate($other->id);

        Sanctum::actingAs($this->trainee);
        $this->getJson('/api/v1/trainee/achievements')->assertOk()->assertJsonCount(0, 'data.earned');
    }

    public function test_coach_reads_only_active_trainees_achievements(): void
    {
        $this->log($this->assignment(1), '2026-10-01 10:00:00');
        $this->service()->evaluate($this->trainee->id);

        Sanctum::actingAs($this->coach);
        $this->getJson("/api/v1/coach/trainees/{$this->trainee->id}/achievements")
            ->assertOk()->assertJsonPath('data.earned.0.key', 'first_workout');

        $stranger = $this->createTrainee();
        $this->getJson("/api/v1/coach/trainees/{$stranger->id}/achievements")->assertForbidden();

        Sanctum::actingAs($this->createCoach());
        $this->getJson("/api/v1/coach/trainees/{$this->trainee->id}/achievements")->assertForbidden();

        Sanctum::actingAs($this->coach);
        CoachTraineeRelationship::query()->where('trainee_id', $this->trainee->id)
            ->update(['status' => 'ended', 'ended_at' => now()]);
        $this->getJson("/api/v1/coach/trainees/{$this->trainee->id}/achievements")->assertForbidden();
    }

    public function test_coach_projection_exposes_only_badge_ownership(): void
    {
        // Trainee trains under coach A; coach B is a second active coach with both services.
        $coachB = $this->createCoach();
        $this->linkCoach($coachB, $this->trainee);
        $assignment = $this->assignment(1);
        foreach (range(1, 10) as $i) {
            $this->log($assignment, '2026-10-'.str_pad((string) $i, 2, '0', STR_PAD_LEFT).' 10:00:00');
        }
        $this->service()->evaluate($this->trainee->id);

        // Coach B sees none of the badges sourced from coach A's program.
        Sanctum::actingAs($coachB);
        $this->getJson("/api/v1/coach/trainees/{$this->trainee->id}/achievements")->assertOk()->assertJsonCount(0, 'data.earned');

        Sanctum::actingAs($this->coach);
        $response = $this->getJson("/api/v1/coach/trainees/{$this->trainee->id}/achievements")->assertOk();

        $this->assertSame(['data'], array_keys($response->json()));
        $this->assertSame(['earned'], array_keys($response->json('data')));
        // workouts_10 is an all-training aggregate and is hidden from the coach.
        $this->assertCount(1, $response->json('data.earned'));
        foreach ($response->json('data.earned') as $row) {
            $this->assertSame(['earned_at', 'key', 'target', 'type'], collect($row)->keys()->sort()->values()->all());
        }
        $this->assertStringNotContainsString('source_id', $response->getContent());
        $this->assertStringNotContainsString('warrior_state', $response->getContent());
        $this->assertStringNotContainsString('streak', $response->getContent());
        $this->assertStringNotContainsString('progress', $response->getContent());
    }

    public function test_super_admin_with_coach_role_not_assigned_gets_403(): void
    {
        $admin = $this->createSuperAdmin();
        $admin->roles()->syncWithoutDetaching([Role::firstOrCreate(['name' => 'coach'])->id]);

        Sanctum::actingAs($admin->fresh());
        $this->getJson("/api/v1/coach/trainees/{$this->trainee->id}/achievements")->assertForbidden();
    }

    public function test_streak_horizon_ignores_weeks_older_than_five_years(): void
    {
        $assignment = $this->assignment(2, ['starts_on' => '2019-01-01']);
        $this->metWeeks($assignment, ['2020-01-06', '2020-01-13', '2020-01-20', '2020-01-27']);

        $this->assertFalse($this->streakAwarded());
        $this->assertSame(0, $this->streak()['best_weeks']);
        $this->assertSame(['first_workout'], $this->keys());
    }

    public function test_evaluation_failure_does_not_break_session_logging(): void
    {
        $schedule = app(ScheduleService::class);
        $this->app->bind(AchievementService::class, fn () => new class($schedule) extends AchievementService
        {
            public function evaluate(int $traineeId, ?CarbonImmutable $now = null): array
            {
                throw new RuntimeException('boom');
            }
        });

        $assignment = $this->assignment(1, ['starts_on' => '2026-11-01']);
        $exercise = $assignment->program->days->first()->exercises->first()->exercise;
        Sanctum::actingAs($this->trainee);

        $id = $this->postJson('/api/v1/trainee/sessions', [
            'assignment_id' => $assignment->id,
            'started_at' => '2026-11-11T10:00:00Z',
            'completed_at' => '2026-11-11T11:00:00Z',
            'sets' => [['exercise_id' => $exercise->id, 'set_number' => 1, 'weight_kg' => 60, 'reps' => 10, 'is_completed' => true]],
        ])->assertCreated()->json('data.id');

        $this->assertNotNull(WorkoutSession::query()->find($id));
        $this->assertSame([], $this->keys());
    }

    public function test_roles_and_authentication_are_enforced(): void
    {
        $this->getJson('/api/v1/trainee/achievements')->assertUnauthorized();
        $this->getJson("/api/v1/coach/trainees/{$this->trainee->id}/achievements")->assertUnauthorized();

        Sanctum::actingAs($this->coach);
        $this->getJson('/api/v1/trainee/achievements')->assertForbidden();

        Sanctum::actingAs($this->trainee);
        $this->getJson("/api/v1/coach/trainees/{$this->trainee->id}/achievements")->assertForbidden();
    }

    // --- warrior state -------------------------------------------------------------------------

    private function warrior(): array
    {
        return $this->service()->overview($this->trainee)['warrior_state'];
    }

    public function test_warrior_state_is_ready_without_data_and_inactive_after_three_days(): void
    {
        $this->assertSame('ready', $this->warrior()['state']);
        $this->assertNull($this->warrior()['signals']['days_since_last_workout']);

        $assignment = $this->assignment(1);
        $this->log($assignment, '2026-11-08 10:00:00'); // 3 local days before Nov 11
        $this->service()->evaluate($this->trainee->id);
        UserAchievement::query()->update(['earned_at' => '2026-10-01 10:00:00']);
        $state = $this->warrior();
        $this->assertSame('inactive', $state['state']);
        $this->assertSame(3, $state['signals']['days_since_last_workout']);

        $this->log($assignment, '2026-11-09 10:00:00');
        $this->assertSame('ready', $this->warrior()['state']);
    }

    public function test_warrior_state_trained_today_milestone_pr_and_rest_day(): void
    {
        $assignment = $this->assignment(1);
        $this->log($assignment, '2026-11-11 10:00:00');
        $this->assertSame('trained_today', $this->warrior()['state']);

        $this->service()->evaluate($this->trainee->id);
        $this->assertSame('milestone_earned', $this->warrior()['state']);
        $this->assertSame(['first_workout'], $this->warrior()['signals']['milestones_last_24h']);

        UserAchievement::query()->update(['earned_at' => '2026-10-01 10:00:00']);
        $this->assertSame('trained_today', $this->warrior()['state']);

        $session = WorkoutSession::query()->firstOrFail();
        $exercise = $this->makeExercise(['name' => 'PR lift']);
        $set = WorkoutSet::create([
            'workout_session_id' => $session->id, 'exercise_id' => $exercise->id, 'set_number' => 1,
            'metric_type' => 'weight_reps', 'weight_kg' => 80, 'reps' => 5, 'is_completed' => true,
        ]);
        PersonalRecord::create([
            'trainee_id' => $this->trainee->id, 'exercise_id' => $exercise->id, 'record_type' => 'max_weight',
            'value' => 80, 'reps' => 5, 'workout_session_id' => $session->id, 'workout_set_id' => $set->id,
            'achieved_at' => '2026-11-11 11:00:00',
        ]);
        $this->assertSame('personal_record', $this->warrior()['state']);

        // Rest day: nothing trained today, a rest-day entry scheduled for today's local date.
        $session->softDeleteBy($this->trainee->id);
        PersonalRecord::query()->delete();
        ScheduleEntry::create([
            'trainee_id' => $this->trainee->id, 'workout_assignment_id' => $assignment->id,
            'scheduled_date' => '2026-11-11', 'status' => ScheduleEntryStatus::REST_DAY,
        ]);
        $this->assertSame('rest_day', $this->warrior()['state']);
    }

    // --- backfill ------------------------------------------------------------------------------

    public function test_backfill_dry_run_writes_nothing_and_apply_is_idempotent(): void
    {
        $assignment = $this->assignment(1);
        foreach (range(1, 10) as $i) {
            $this->log($assignment, '2026-10-'.str_pad((string) $i, 2, '0', STR_PAD_LEFT).' 10:00:00');
        }

        $this->artisan('achievements:backfill')->expectsOutputToContain('Would award (dry run): 2 achievements to 1 users.')->assertSuccessful();
        $this->assertSame(0, UserAchievement::query()->count());

        $this->artisan('achievements:backfill', ['--apply' => true])->expectsOutputToContain('Awarded: 2 achievements')->assertSuccessful();
        $this->assertSame(['first_workout', 'workouts_10'], $this->keys());

        $this->artisan('achievements:backfill', ['--apply' => true])->expectsOutputToContain('Awarded: 0 achievements')->assertSuccessful();
        $this->assertSame(2, UserAchievement::query()->count());
    }
}
