<?php

namespace Tests\Feature;

use App\Models\CardioSession;
use App\Models\ScheduleEntry;
use App\Models\TraineeProfile;
use App\Models\User;
use App\Models\WorkoutAssignment;
use App\Models\WorkoutDayCardioItem;
use App\Models\WorkoutProgram;
use App\Services\Training\ScheduleService;
use App\Services\Training\WorkoutProgramService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;

/**
 * Security review follow-ups for M3b: schedule isolation, generation limits, input hardening.
 */
class ScheduleHardeningTest extends FeatureTestCase
{
    use CreatesTrainingData;
    use CreatesUsers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-11-04 12:00:00', 'UTC'));
    }

    private function ownProgramPayload(int $exerciseId, string $name = 'Own', int $dayNumber = 1): array
    {
        return [
            'name' => $name,
            'days' => [[
                'day_number' => $dayNumber,
                'name' => 'Day',
                'exercises' => [['exercise_id' => $exerciseId, 'sort_order' => 1, 'target_sets' => 3, 'target_reps_min' => 5, 'target_reps_max' => 8]],
                'cardio_items' => [['sort_order' => 0, 'activity_type' => 'running', 'target_duration_seconds' => 900]],
            ]],
        ];
    }

    private function ownAssignment(User $trainee, int $dayNumber = 1): WorkoutAssignment
    {
        Sanctum::actingAs($trainee);
        $programId = $this->postJson('/api/v1/trainee/programs', $this->ownProgramPayload($this->makeExercise()->id, 'Own', $dayNumber))
            ->assertCreated()->json('data.id');

        return WorkoutAssignment::query()->where('workout_program_id', $programId)->firstOrFail();
    }

    private function week(): array
    {
        return ['from' => '2026-11-04', 'to' => '2026-11-10'];
    }

    public function test_ending_coach_relationship_cancels_future_rest_days_and_trainee_can_schedule_independently(): void
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $relationship = $this->linkCoach($coach, $trainee);
        $assignment = $this->makeAssignment($coach, $trainee, $this->makeProgram($coach), ['starts_on' => '2026-11-01', 'ends_on' => null]);

        Sanctum::actingAs($coach);
        $this->postJson("/api/v1/coach/trainees/{$trainee->id}/schedule/generate", ['assignment_id' => $assignment->id] + $this->week())->assertCreated();
        $this->assertGreaterThan(0, ScheduleEntry::query()->where('status', 'rest_day')->count());

        app(WorkoutProgramService::class)->endActiveForRelationship(null, $coach->id, $trainee->id);
        $relationship->update(['status' => 'ended', 'ended_at' => now()]);

        // Only entries dated after the end date (today) are cancelled; none remain scheduled or resting in the future.
        $this->assertSame(0, ScheduleEntry::query()->whereIn('status', ['scheduled', 'rest_day'])->where('scheduled_date', '>', '2026-11-04')->count());
        $this->assertGreaterThan(0, ScheduleEntry::query()->where('status', 'canceled')->count());

        $own = $this->ownAssignment($trainee, 1);
        $this->postJson('/api/v1/trainee/schedule/generate', ['assignment_id' => $own->id, 'from' => '2026-11-05', 'to' => '2026-11-10'])
            ->assertCreated()
            ->assertJsonPath('data.created', 1)
            ->assertJsonPath('data.rest_days', 5)
            ->assertJsonPath('data.skipped', 0);
    }

    public function test_cancel_future_entries_uses_trainee_timezone_when_assignment_has_no_end_date(): void
    {
        // 2026-11-04 12:00 UTC is already 2026-11-05 02:00 in Kiritimati.
        $trainee = $this->createTrainee();
        TraineeProfile::query()->where('user_id', $trainee->id)->update(['timezone' => 'Pacific/Kiritimati']);
        $coach = $this->createCoach();
        $assignment = $this->makeAssignment($coach, $trainee, $this->makeProgram($coach), ['ends_on' => null]);
        foreach (['2026-11-05', '2026-11-06'] as $date) {
            ScheduleEntry::create(['trainee_id' => $trainee->id, 'workout_assignment_id' => $assignment->id, 'scheduled_date' => $date, 'status' => 'rest_day']);
        }

        app(ScheduleService::class)->cancelFutureEntries($assignment);

        $this->assertSame('rest_day', ScheduleEntry::query()->where('scheduled_date', '2026-11-05')->first()->status->value);
        $this->assertSame('canceled', ScheduleEntry::query()->where('scheduled_date', '2026-11-06')->first()->status->value);
    }

    public function test_private_entries_never_affect_coach_generation_or_its_output(): void
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $this->linkCoach($coach, $trainee);
        $assignment = $this->makeAssignment($coach, $trainee, $this->makeProgram($coach), ['starts_on' => '2026-11-01', 'ends_on' => null]);

        // Private entries of the trainee: a rest day on the coach Monday and one on another date.
        $private = $this->makeAssignment($coach, $trainee, $this->makeProgram($coach), ['starts_on' => '2026-11-01', 'ends_on' => '2026-11-02', 'status' => 'ended']);
        foreach (['2026-11-09', '2026-11-06'] as $date) {
            ScheduleEntry::create(['trainee_id' => $trainee->id, 'workout_assignment_id' => $private->id, 'scheduled_date' => $date, 'status' => 'rest_day']);
        }

        Sanctum::actingAs($coach);
        $withPrivate = $this->postJson("/api/v1/coach/trainees/{$trainee->id}/schedule/generate", ['assignment_id' => $assignment->id] + $this->week())
            ->assertCreated()->json('data');

        $this->assertSame(['created' => 1, 'rest_days' => 6, 'skipped' => 0], $withPrivate);
        $this->assertSame(1, ScheduleEntry::query()->where('workout_assignment_id', $assignment->id)->where('scheduled_date', '2026-11-09')->where('status', 'scheduled')->count());

        // Same output on a clean trainee.
        $clean = $this->createTrainee();
        $this->linkCoach($coach, $clean);
        $cleanAssignment = $this->makeAssignment($coach, $clean, $this->makeProgram($coach), ['starts_on' => '2026-11-01', 'ends_on' => null]);
        $this->postJson("/api/v1/coach/trainees/{$clean->id}/schedule/generate", ['assignment_id' => $cleanAssignment->id] + $this->week())
            ->assertCreated()->assertJsonPath('data', $withPrivate);
    }

    public function test_generation_window_is_bounded_and_rate_limited(): void
    {
        $trainee = $this->createTrainee();
        $assignment = $this->ownAssignment($trainee);

        // today + 92 days = 2027-02-04
        $this->postJson('/api/v1/trainee/schedule/generate', ['assignment_id' => $assignment->id, 'from' => '2027-02-03', 'to' => '2027-02-05'])->assertUnprocessable();
        $this->postJson('/api/v1/trainee/schedule/generate', ['assignment_id' => $assignment->id, 'from' => '2027-02-03', 'to' => '2027-02-04'])->assertCreated();
        $this->postJson('/api/v1/trainee/schedule/generate', ['assignment_id' => $assignment->id, 'from' => '2026-11-03', 'to' => '2026-11-04'])->assertUnprocessable();
        $this->postJson('/api/v1/trainee/schedule/generate', ['assignment_id' => 0, 'from' => '2026-11-04', 'to' => '2026-11-04'])->assertUnprocessable();

        // 1 successful + 3 rejected-by-validation so far; validation failures still count against the limiter.
        $status = 201;
        for ($i = 0; $i < 40 && $status !== 429; $i++) {
            $status = $this->postJson('/api/v1/trainee/schedule/generate', ['assignment_id' => $assignment->id, 'from' => '2026-11-04', 'to' => '2026-11-05'])->status();
        }
        $this->assertSame(429, $status);
    }

    public function test_coach_generate_route_is_rate_limited(): void
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $this->linkCoach($coach, $trainee);
        $assignment = $this->makeAssignment($coach, $trainee, $this->makeProgram($coach), ['starts_on' => '2026-11-01']);

        Sanctum::actingAs($coach);
        $status = 201;
        for ($i = 0; $i < 35 && $status !== 429; $i++) {
            $status = $this->postJson("/api/v1/coach/trainees/{$trainee->id}/schedule/generate", ['assignment_id' => $assignment->id, 'from' => '2026-11-04', 'to' => '2026-11-05'])->status();
        }
        $this->assertSame(429, $status);
    }

    public function test_active_own_program_cap(): void
    {
        $trainee = $this->createTrainee();
        $exercise = $this->makeExercise();
        Sanctum::actingAs($trainee);

        for ($i = 1; $i <= 10; $i++) {
            $this->postJson('/api/v1/trainee/programs', $this->ownProgramPayload($exercise->id, "P{$i}"))->assertCreated();
        }
        $this->postJson('/api/v1/trainee/programs', $this->ownProgramPayload($exercise->id, 'P11'))->assertUnprocessable();
        $this->assertSame(10, WorkoutProgram::query()->ownedByTrainee($trainee->id)->count());

        // Deactivating one frees a slot; the cap is per trainee.
        $first = WorkoutProgram::query()->ownedByTrainee($trainee->id)->orderBy('id')->firstOrFail();
        $this->deleteJson("/api/v1/trainee/programs/{$first->id}")->assertOk();
        $this->postJson('/api/v1/trainee/programs', $this->ownProgramPayload($exercise->id, 'P11'))->assertCreated();

        Sanctum::actingAs($this->createTrainee());
        $this->postJson('/api/v1/trainee/programs', $this->ownProgramPayload($exercise->id, 'Other'))->assertCreated();
    }

    public function test_cardio_link_ids_must_be_positive_integers(): void
    {
        $trainee = $this->createTrainee();
        Sanctum::actingAs($trainee);
        $cardio = ['activity_type' => 'running', 'duration_seconds' => 600, 'performed_at' => now()->subHour()->toIso8601String()];

        foreach ([0, '0', -1] as $bad) {
            $this->postJson('/api/v1/trainee/cardio', $cardio + ['workout_day_cardio_item_id' => $bad, 'schedule_entry_id' => 1])->assertUnprocessable();
            $this->postJson('/api/v1/trainee/cardio', $cardio + ['workout_day_cardio_item_id' => 1, 'schedule_entry_id' => $bad])->assertUnprocessable();
        }
        $this->assertSame(0, CardioSession::query()->count());
        $this->assertSame(0, WorkoutDayCardioItem::query()->count());
    }

    public function test_session_must_be_within_one_day_of_the_entry_date(): void
    {
        $trainee = $this->createTrainee();
        $assignment = $this->ownAssignment($trainee);
        $exerciseId = $assignment->program->days()->first()->exercises()->first()->exercise_id;
        $dayId = $assignment->program->days()->first()->id;

        $far = ScheduleEntry::create(['trainee_id' => $trainee->id, 'workout_assignment_id' => $assignment->id, 'workout_program_day_id' => $dayId, 'scheduled_date' => '2026-11-09', 'status' => 'scheduled']);
        $near = ScheduleEntry::create(['trainee_id' => $trainee->id, 'workout_assignment_id' => $assignment->id, 'workout_program_day_id' => $dayId, 'scheduled_date' => '2026-11-05', 'status' => 'scheduled']);

        $payload = fn (int $entryId) => [
            'assignment_id' => $assignment->id,
            'schedule_entry_id' => $entryId,
            'started_at' => now()->subHours(2)->toIso8601String(),
            'completed_at' => now()->subHour()->toIso8601String(),
            'sets' => [['exercise_id' => $exerciseId, 'set_number' => 1, 'reps' => 5, 'weight_kg' => 40]],
        ];

        $this->postJson('/api/v1/trainee/sessions', $payload($far->id))->assertUnprocessable();
        $this->assertSame('scheduled', $far->fresh()->status->value);
        $this->assertDatabaseCount('workout_sessions', 0);

        $this->postJson('/api/v1/trainee/sessions', $payload($near->id))->assertCreated();
        $this->assertSame('completed', $near->fresh()->status->value);
    }

    public function test_the_schedule_validation_message_is_arabic_for_accept_language_ar(): void
    {
        $trainee = $this->createTrainee();
        $assignment = $this->ownAssignment($trainee);
        $exerciseId = $assignment->program->days()->first()->exercises()->first()->exercise_id;
        $dayId = $assignment->program->days()->first()->id;
        $far = ScheduleEntry::create(['trainee_id' => $trainee->id, 'workout_assignment_id' => $assignment->id, 'workout_program_day_id' => $dayId, 'scheduled_date' => '2026-11-09', 'status' => 'scheduled']);

        $payload = [
            'assignment_id' => $assignment->id,
            'schedule_entry_id' => $far->id,
            'started_at' => now()->subHours(2)->toIso8601String(),
            'completed_at' => now()->subHour()->toIso8601String(),
            'sets' => [['exercise_id' => $exerciseId, 'set_number' => 1, 'reps' => 5, 'weight_kg' => 40]],
        ];

        $english = $this->postJson('/api/v1/trainee/sessions', $payload)->assertUnprocessable();
        $this->assertSame('The session date must be within one day of the scheduled date.', $english->json('errors.schedule_entry_id.0'));

        $arabic = $this->withHeader('Accept-Language', 'ar')->postJson('/api/v1/trainee/sessions', $payload)->assertUnprocessable();
        $this->assertSame('يجب أن يكون تاريخ الجلسة ضمن يوم واحد من التاريخ المجدول.', $arabic->json('errors.schedule_entry_id.0'));
    }

    public function test_session_date_is_evaluated_in_the_trainee_timezone(): void
    {
        // 10:00 UTC on 11-04 is 11-05 00:00 in Kiritimati: an entry on 11-07 is 2 days away there but 3 in UTC;
        // an entry on 11-06 is within one day only because of the timezone.
        $this->travelTo(CarbonImmutable::parse('2026-11-04 12:00:00', 'UTC'));
        $trainee = $this->createTrainee();
        TraineeProfile::query()->where('user_id', $trainee->id)->update(['timezone' => 'Pacific/Kiritimati']);
        $assignment = $this->ownAssignment($trainee);
        $exerciseId = $assignment->program->days()->first()->exercises()->first()->exercise_id;
        $entry = ScheduleEntry::create(['trainee_id' => $trainee->id, 'workout_assignment_id' => $assignment->id, 'workout_program_day_id' => $assignment->program->days()->first()->id, 'scheduled_date' => '2026-11-06', 'status' => 'scheduled']);

        $this->postJson('/api/v1/trainee/sessions', [
            'assignment_id' => $assignment->id,
            'schedule_entry_id' => $entry->id,
            'started_at' => '2026-11-04T10:00:00Z',
            'completed_at' => '2026-11-04T11:00:00Z',
            'sets' => [['exercise_id' => $exerciseId, 'set_number' => 1, 'reps' => 5, 'weight_kg' => 40]],
        ])->assertCreated();
        $this->assertSame('completed', $entry->fresh()->status->value);
    }

    public function test_migration_backfills_profile_timezone_from_valid_non_default_user_timezone(): void
    {
        $migration = require database_path('migrations/2026_11_02_100006_add_timezone_to_trainee_profiles_table.php');

        $make = function (string $userTimezone): User {
            $user = $this->createTrainee();
            $user->forceFill(['timezone' => $userTimezone])->save();

            return $user;
        };
        $la = $make('America/Los_Angeles');
        $utc = $make('UTC');
        $bad = $make('Not/AZone');

        $migration->down(); // all profiles still hold the default, so the guard allows it
        $migration->up();

        $zone = fn (User $user) => DB::table('trainee_profiles')->where('user_id', $user->id)->value('timezone');
        $this->assertSame('America/Los_Angeles', $zone($la));
        $this->assertSame('Africa/Cairo', $zone($utc));
        $this->assertSame('Africa/Cairo', $zone($bad));
    }

    public function test_migration_downs_refuse_to_destroy_data(): void
    {
        $trainee = $this->createTrainee();
        TraineeProfile::query()->where('user_id', $trainee->id)->update(['timezone' => 'Asia/Tokyo']);

        $tz = require database_path('migrations/2026_11_02_100006_add_timezone_to_trainee_profiles_table.php');
        try {
            $tz->down();
            $this->fail('Expected the timezone down() guard to refuse.');
        } catch (\RuntimeException) {
            $this->assertTrue(true);
        }

        ScheduleEntry::create(['trainee_id' => $trainee->id, 'scheduled_date' => '2026-11-05', 'status' => 'canceled']);
        $schedule = require database_path('migrations/2026_11_02_100008_create_schedule_entries_table.php');
        try {
            $schedule->down();
            $this->fail('Expected the schedule down() guard to refuse.');
        } catch (\RuntimeException) {
            $this->assertTrue(true);
        }
    }

    public function test_coach_web_dashboard_never_shows_trainee_owned_assignments_or_sessions(): void
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee(['name' => 'Visible Trainee']);
        $assignment = $this->ownAssignment($trainee);
        $program = $assignment->program;
        $program->forceFill(['name' => 'SECRET-PRIVATE-PLAN'])->save();
        $exerciseId = $program->days()->first()->exercises()->first()->exercise_id;
        $this->postJson('/api/v1/trainee/sessions', [
            'assignment_id' => $assignment->id,
            'started_at' => now()->subHours(2)->toIso8601String(),
            'completed_at' => now()->subHour()->toIso8601String(),
            'sets' => [['exercise_id' => $exerciseId, 'set_number' => 1, 'reps' => 5, 'weight_kg' => 40]],
        ])->assertCreated();

        // The trainee gains this coach afterwards; the coach's own program is separate.
        $this->linkCoach($coach, $trainee);
        $coachProgram = $this->makeProgram($coach, null, ['name' => 'COACH-PLAN']);
        $this->makeAssignment($coach, $trainee, $coachProgram);

        $this->actingAs($coach);
        foreach (['/coach/dashboard', '/coach/trainees', "/coach/trainees/{$trainee->id}", '/coach/programs'] as $url) {
            $response = $this->get($url)->assertOk();
            $response->assertDontSee('SECRET-PRIVATE-PLAN');
        }
        $this->get("/coach/trainees/{$trainee->id}")->assertSee('COACH-PLAN');
        $this->get('/coach/dashboard')->assertViewHas('activeAssignmentsCount', 1)
            ->assertViewHas('recentSessions', fn ($sessions) => $sessions->isEmpty())
            ->assertViewHas('programCount', 1);
        $this->get("/coach/trainees/{$trainee->id}")->assertViewHas('trainee', function ($viewTrainee) {
            return $viewTrainee->workoutSessions->isEmpty()
                && $viewTrainee->workoutAssignments->count() === 1
                && $viewTrainee->workoutAssignments->first()->program->owner_type === 'coach';
        });
    }
}
