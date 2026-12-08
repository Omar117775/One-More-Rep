<?php

namespace Tests\Feature;

use App\Models\CardioSession;
use App\Models\ScheduleEntry;
use App\Models\User;
use App\Models\WorkoutAssignment;
use App\Models\WorkoutDayCardioItem;
use App\Models\WorkoutProgram;
use App\Models\WorkoutProgramDay;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;

/**
 * PRODUCT_DECISIONS_R1 #1 (schedule) and the planned-cardio completion rules of #4.
 */
class ScheduleTest extends FeatureTestCase
{
    use CreatesTrainingData;
    use CreatesUsers;

    protected function setUp(): void
    {
        parent::setUp();

        // Wednesday 2026-11-04 12:00 UTC; Cairo is UTC+2, so local date is also 2026-11-04.
        $this->travelTo(CarbonImmutable::parse('2026-11-04 12:00:00', 'UTC'));
    }

    /** Coach-owned program with day 1 (Monday) and an assignment for the trainee. */
    private function coachContext(): array
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $this->linkCoach($coach, $trainee);
        $program = $this->makeProgram($coach);
        $assignment = $this->makeAssignment($coach, $trainee, $program, [
            'starts_on' => '2026-11-01',
            'ends_on' => '2026-12-31',
        ]);

        return compact('coach', 'trainee', 'program', 'assignment');
    }

    /** Trainee-owned program created through the API (day 1 = Monday). */
    private function ownContext(): array
    {
        $trainee = $this->createTrainee();
        $exercise = $this->makeExercise();
        Sanctum::actingAs($trainee);
        $programId = (int) $this->postJson('/api/v1/trainee/programs', [
            'name' => 'Own',
            'days' => [[
                'day_number' => 1,
                'name' => 'Push',
                'exercises' => [['exercise_id' => $exercise->id, 'sort_order' => 1, 'target_sets' => 3, 'target_reps_min' => 5, 'target_reps_max' => 8]],
                'cardio_items' => [['sort_order' => 0, 'activity_type' => 'running', 'target_duration_seconds' => 900]],
            ]],
        ])->assertCreated()->json('data.id');

        $assignment = WorkoutAssignment::query()->where('workout_program_id', $programId)->firstOrFail();

        return compact('trainee', 'exercise', 'assignment') + ['program' => WorkoutProgram::findOrFail($programId)];
    }

    private function range(): array
    {
        return ['from' => '2026-11-04', 'to' => '2026-11-10']; // Wed..Tue, includes Monday 2026-11-09
    }

    /**
     * QA API coverage (2026-11-11): the coach API cancel route had no test (only its web twin). A coach with a live
     * relationship cancels an entry of their trainee; another coach and the trainee themselves cannot.
     */
    public function test_coach_api_cancels_only_their_trainees_schedule_entries(): void
    {
        $ctx = $this->coachContext();
        Sanctum::actingAs($ctx['coach']);
        $this->postJson("/api/v1/coach/trainees/{$ctx['trainee']->id}/schedule/generate", ['assignment_id' => $ctx['assignment']->id] + $this->range())
            ->assertCreated();
        $entry = ScheduleEntry::query()->where('trainee_id', $ctx['trainee']->id)->where('status', 'scheduled')->firstOrFail();

        // Another coach (no relationship) is refused and the entry is unchanged.
        Sanctum::actingAs($this->createCoach());
        $denied = $this->postJson("/api/v1/coach/trainees/{$ctx['trainee']->id}/schedule/{$entry->id}/cancel");
        $this->assertContains($denied->status(), [403, 404]);
        $this->assertSame('scheduled', $entry->fresh()->status->value ?? $entry->fresh()->status);

        // The trainee cannot use the coach route.
        Sanctum::actingAs($ctx['trainee']);
        $this->postJson("/api/v1/coach/trainees/{$ctx['trainee']->id}/schedule/{$entry->id}/cancel")->assertForbidden();

        // The assigned coach can.
        Sanctum::actingAs($ctx['coach']);
        $this->postJson("/api/v1/coach/trainees/{$ctx['trainee']->id}/schedule/{$entry->id}/cancel")->assertOk();
        $this->assertNotSame('scheduled', $entry->fresh()->status->value ?? $entry->fresh()->status);
    }

    public function test_trainee_generates_schedule_with_explicit_rest_days_and_is_idempotent(): void
    {
        $ctx = $this->ownContext();

        $this->postJson('/api/v1/trainee/schedule/generate', ['assignment_id' => $ctx['assignment']->id] + $this->range())
            ->assertCreated()
            ->assertJsonPath('data.created', 1)
            ->assertJsonPath('data.rest_days', 6)
            ->assertJsonPath('data.skipped', 0);

        $this->postJson('/api/v1/trainee/schedule/generate', ['assignment_id' => $ctx['assignment']->id] + $this->range())
            ->assertCreated()
            ->assertJsonPath('data.created', 0)
            ->assertJsonPath('data.rest_days', 0)
            ->assertJsonPath('data.skipped', 7);

        $this->assertSame(7, ScheduleEntry::query()->count());

        $response = $this->getJson('/api/v1/trainee/schedule?from=2026-11-09&to=2026-11-09')->assertOk();
        $response->assertJsonPath('data.0.scheduled_date', '2026-11-09')
            ->assertJsonPath('data.0.status', 'scheduled')
            ->assertJsonPath('data.0.day.name', 'Push')
            ->assertJsonPath('data.0.day.cardio_items.0.activity_type', 'running');
        $this->getJson('/api/v1/trainee/schedule?from=2026-11-04&to=2026-11-04')
            ->assertJsonPath('data.0.status', 'rest_day');
        $this->assertDatabaseHas('audit_logs', ['actor_user_id' => $ctx['trainee']->id, 'action' => 'schedule.generated']);
    }

    public function test_schedule_range_and_generation_limits(): void
    {
        $ctx = $this->ownContext();

        $this->getJson('/api/v1/trainee/schedule?from=2026-11-01&to=2027-03-01')->assertUnprocessable();
        $this->getJson('/api/v1/trainee/schedule?from=2026-11-05&to=2026-11-01')->assertUnprocessable();
        $this->getJson('/api/v1/trainee/schedule')->assertUnprocessable();
        $this->getJson('/api/v1/trainee/schedule?from=2026-11-01&to=2027-01-31')->assertOk(); // exactly 92 days

        $this->postJson('/api/v1/trainee/schedule/generate', [
            'assignment_id' => $ctx['assignment']->id, 'from' => '2026-11-04', 'to' => '2027-03-01',
        ])->assertUnprocessable();
        // Past dates (before today in the trainee timezone) are rejected.
        $this->postJson('/api/v1/trainee/schedule/generate', [
            'assignment_id' => $ctx['assignment']->id, 'from' => '2026-11-03', 'to' => '2026-11-05',
        ])->assertUnprocessable();
    }

    public function test_trainee_cannot_schedule_coach_assignment_or_someone_elses(): void
    {
        $coachCtx = $this->coachContext();
        $own = $this->ownContext();

        Sanctum::actingAs($coachCtx['trainee']);
        $this->postJson('/api/v1/trainee/schedule/generate', ['assignment_id' => $coachCtx['assignment']->id] + $this->range())->assertNotFound();
        $this->assertSame(0, ScheduleEntry::query()->count());

        Sanctum::actingAs($coachCtx['trainee']);
        $this->postJson('/api/v1/trainee/schedule/generate', ['assignment_id' => $own['assignment']->id] + $this->range())->assertNotFound();
    }

    public function test_coach_generates_for_active_trainee_and_only_sees_own_entries(): void
    {
        $ctx = $this->coachContext();
        Sanctum::actingAs($ctx['coach']);

        $this->postJson("/api/v1/coach/trainees/{$ctx['trainee']->id}/schedule/generate", ['assignment_id' => $ctx['assignment']->id] + $this->range())
            ->assertCreated()
            ->assertJsonPath('data.created', 1);

        $this->getJson("/api/v1/coach/trainees/{$ctx['trainee']->id}/schedule?from=2026-11-04&to=2026-11-10")
            ->assertOk()
            ->assertJsonCount(7, 'data');

        // A private rest day created by the trainee on another date is invisible to the coach.
        ScheduleEntry::create([
            'trainee_id' => $ctx['trainee']->id,
            'workout_assignment_id' => null,
            'scheduled_date' => '2026-11-20',
            'status' => 'canceled',
        ]);
        $this->getJson("/api/v1/coach/trainees/{$ctx['trainee']->id}/schedule?from=2026-11-15&to=2026-11-30")
            ->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_coach_schedule_access_requires_an_active_assignment_to_that_trainee(): void
    {
        $ctx = $this->coachContext();
        $stranger = $this->createCoach();
        $ended = $this->createCoach();
        $this->linkCoach($ended, $ctx['trainee'], 'ended');

        foreach ([$stranger, $ended] as $coach) {
            Sanctum::actingAs($coach);
            $this->getJson("/api/v1/coach/trainees/{$ctx['trainee']->id}/schedule?from=2026-11-04&to=2026-11-10")->assertForbidden();
            $this->postJson("/api/v1/coach/trainees/{$ctx['trainee']->id}/schedule/generate", ['assignment_id' => $ctx['assignment']->id] + $this->range())->assertForbidden();
        }

        $this->assertSame(0, ScheduleEntry::query()->count());
    }

    public function test_coach_cannot_use_another_coachs_assignment_for_own_trainee(): void
    {
        $ctx = $this->coachContext();
        $otherCoach = $this->createCoach();
        $otherTrainee = $this->createTrainee();
        $this->linkCoach($otherCoach, $otherTrainee);

        Sanctum::actingAs($otherCoach);
        $this->postJson("/api/v1/coach/trainees/{$otherTrainee->id}/schedule/generate", ['assignment_id' => $ctx['assignment']->id] + $this->range())->assertNotFound();
    }

    public function test_cancel_rules_and_isolation(): void
    {
        $ctx = $this->coachContext();
        $own = $this->ownContext();
        $this->postJson('/api/v1/trainee/schedule/generate', ['assignment_id' => $own['assignment']->id] + $this->range())->assertCreated();

        $entry = ScheduleEntry::query()->where('trainee_id', $own['trainee']->id)->where('status', 'scheduled')->firstOrFail();

        // Another trainee and any coach get 404.
        Sanctum::actingAs($ctx['trainee']);
        $this->postJson("/api/v1/trainee/schedule/{$entry->id}/cancel")->assertNotFound();
        $this->linkCoach($ctx['coach'], $own['trainee']);
        Sanctum::actingAs($ctx['coach']);
        $this->postJson("/api/v1/coach/trainees/{$own['trainee']->id}/schedule/{$entry->id}/cancel")->assertNotFound();

        Sanctum::actingAs($own['trainee']);
        $this->postJson("/api/v1/trainee/schedule/{$entry->id}/cancel")->assertOk()->assertJsonPath('data.status', 'canceled');
        $this->postJson("/api/v1/trainee/schedule/{$entry->id}/cancel")->assertUnprocessable();

        // Regenerating never resurrects a canceled entry.
        $this->postJson('/api/v1/trainee/schedule/generate', ['assignment_id' => $own['assignment']->id] + $this->range())->assertCreated()
            ->assertJsonPath('data.created', 0);
        $this->assertSame('canceled', $entry->fresh()->status->value);
    }

    public function test_coach_cancels_entry_of_coach_owned_assignment(): void
    {
        $ctx = $this->coachContext();
        Sanctum::actingAs($ctx['coach']);
        $this->postJson("/api/v1/coach/trainees/{$ctx['trainee']->id}/schedule/generate", ['assignment_id' => $ctx['assignment']->id] + $this->range())->assertCreated();
        $entry = ScheduleEntry::query()->where('status', 'scheduled')->firstOrFail();

        $this->postJson("/api/v1/coach/trainees/{$ctx['trainee']->id}/schedule/{$entry->id}/cancel")->assertOk()->assertJsonPath('data.status', 'canceled');
        $this->assertDatabaseHas('audit_logs', ['actor_user_id' => $ctx['coach']->id, 'action' => 'schedule.entry_canceled']);
    }

    public function test_completing_a_linked_session_completes_entry_and_deleting_it_reverts(): void
    {
        $own = $this->ownContext();
        $this->postJson('/api/v1/trainee/schedule/generate', ['assignment_id' => $own['assignment']->id] + $this->range())->assertCreated();
        $entry = ScheduleEntry::query()->where('status', 'scheduled')->firstOrFail();
        // Log the workout on the scheduled day (Monday 2026-11-09).
        $this->travelTo(CarbonImmutable::parse('2026-11-09 12:00:00', 'UTC'));

        $payload = [
            'assignment_id' => $own['assignment']->id,
            'schedule_entry_id' => $entry->id,
            'started_at' => now()->subHours(2)->toIso8601String(),
            'completed_at' => now()->subHour()->toIso8601String(),
            'sets' => [['exercise_id' => $own['exercise']->id, 'set_number' => 1, 'reps' => 5, 'weight_kg' => 40]],
        ];

        // An in-progress session cannot complete an entry.
        $this->postJson('/api/v1/trainee/sessions', array_diff_key($payload, ['completed_at' => 1]))->assertUnprocessable();
        $this->assertSame('scheduled', $entry->fresh()->status->value);

        $sessionId = $this->postJson('/api/v1/trainee/sessions', $payload)->assertCreated()->json('data.id');
        $this->assertSame('completed', $entry->fresh()->status->value);
        $this->assertSame($sessionId, $entry->fresh()->workout_session_id);

        // The same entry cannot be completed twice.
        $this->postJson('/api/v1/trainee/sessions', $payload)->assertUnprocessable();

        $this->deleteJson("/api/v1/trainee/sessions/{$sessionId}")->assertNoContent();
        $this->assertSame('scheduled', $entry->fresh()->status->value);
        $this->assertNull($entry->fresh()->workout_session_id);
    }

    public function test_deleting_session_of_a_past_entry_reverts_to_missed(): void
    {
        $own = $this->ownContext();
        $entry = ScheduleEntry::create([
            'trainee_id' => $own['trainee']->id,
            'workout_assignment_id' => $own['assignment']->id,
            'workout_program_day_id' => $own['program']->days()->first()->id,
            'scheduled_date' => '2026-11-03',
            'status' => 'scheduled',
        ]);

        $sessionId = $this->postJson('/api/v1/trainee/sessions', [
            'assignment_id' => $own['assignment']->id,
            'schedule_entry_id' => $entry->id,
            'started_at' => now()->subHours(2)->toIso8601String(),
            'completed_at' => now()->subHour()->toIso8601String(),
            'sets' => [['exercise_id' => $own['exercise']->id, 'set_number' => 1, 'reps' => 5, 'weight_kg' => 40]],
        ])->assertCreated()->json('data.id');

        $this->deleteJson("/api/v1/trainee/sessions/{$sessionId}")->assertNoContent();
        $this->assertSame('missed', $entry->fresh()->status->value);
    }

    public function test_session_cannot_link_to_another_trainees_or_assignments_entry(): void
    {
        $own = $this->ownContext();
        $ctx = $this->coachContext();
        $foreignEntry = ScheduleEntry::create([
            'trainee_id' => $ctx['trainee']->id,
            'workout_assignment_id' => $ctx['assignment']->id,
            'workout_program_day_id' => $ctx['program']->days->first()->id,
            'scheduled_date' => '2026-11-09',
            'status' => 'scheduled',
        ]);

        Sanctum::actingAs($own['trainee']);
        $this->postJson('/api/v1/trainee/sessions', [
            'assignment_id' => $own['assignment']->id,
            'schedule_entry_id' => $foreignEntry->id,
            'started_at' => now()->subHours(2)->toIso8601String(),
            'completed_at' => now()->subHour()->toIso8601String(),
            'sets' => [['exercise_id' => $own['exercise']->id, 'set_number' => 1, 'reps' => 5, 'weight_kg' => 40]],
        ])->assertUnprocessable();
        $this->assertSame('scheduled', $foreignEntry->fresh()->status->value);
        $this->assertDatabaseCount('workout_sessions', 0);
    }

    public function test_planned_cardio_completion_links_once_and_validates_ownership(): void
    {
        $own = $this->ownContext();
        $this->postJson('/api/v1/trainee/schedule/generate', ['assignment_id' => $own['assignment']->id] + $this->range())->assertCreated();
        $entry = ScheduleEntry::query()->where('status', 'scheduled')->firstOrFail();
        $item = WorkoutDayCardioItem::query()->firstOrFail();

        $cardio = [
            'activity_type' => 'running',
            'duration_seconds' => 1000,
            'distance_km' => 2.5,
            'performed_at' => now()->subHour()->toIso8601String(),
        ];

        // Both ids are required together.
        $this->postJson('/api/v1/trainee/cardio', $cardio + ['workout_day_cardio_item_id' => $item->id])->assertUnprocessable();

        $created = $this->postJson('/api/v1/trainee/cardio', $cardio + ['workout_day_cardio_item_id' => $item->id, 'schedule_entry_id' => $entry->id])
            ->assertCreated()
            ->assertJsonPath('data.workout_day_cardio_item_id', $item->id)
            ->assertJsonPath('data.schedule_entry_id', $entry->id);

        // Planned target stays on the item, actual on the session.
        $this->assertSame(900, $item->fresh()->target_duration_seconds);
        $this->assertSame(1000, CardioSession::findOrFail($created->json('data.id'))->duration_seconds);

        // No duplicate completion of the same planned item.
        $this->postJson('/api/v1/trainee/cardio', $cardio + ['workout_day_cardio_item_id' => $item->id, 'schedule_entry_id' => $entry->id])->assertUnprocessable();
        $this->assertSame(1, CardioSession::query()->count());

        // After soft deleting, it can be completed again.
        $this->deleteJson('/api/v1/trainee/cardio/'.$created->json('data.id'))->assertNoContent();
        $this->postJson('/api/v1/trainee/cardio', $cardio + ['workout_day_cardio_item_id' => $item->id, 'schedule_entry_id' => $entry->id])->assertCreated();
    }

    public function test_planned_cardio_replay_with_client_entry_id_returns_200_not_planned_unique_error(): void
    {
        $own = $this->ownContext();
        $this->postJson('/api/v1/trainee/schedule/generate', ['assignment_id' => $own['assignment']->id] + $this->range())->assertCreated();
        $entry = ScheduleEntry::query()->where('status', 'scheduled')->firstOrFail();
        $item = WorkoutDayCardioItem::query()->firstOrFail();
        $body = [
            'activity_type' => 'running',
            'duration_seconds' => 1000,
            'performed_at' => '2026-01-15T08:00:00+00:00',
            'workout_day_cardio_item_id' => $item->id,
            'schedule_entry_id' => $entry->id,
            'client_entry_id' => (string) Str::uuid(),
        ];

        $first = $this->postJson('/api/v1/trainee/cardio', $body)->assertCreated();
        $replay = $this->postJson('/api/v1/trainee/cardio', $body)->assertOk();

        $this->assertSame($first->json('data.id'), $replay->json('data.id'));
        $this->assertSame(1, CardioSession::query()->count());
    }

    public function test_planned_cardio_cannot_reference_foreign_entries_items_or_canceled_entries(): void
    {
        $own = $this->ownContext();
        $this->postJson('/api/v1/trainee/schedule/generate', ['assignment_id' => $own['assignment']->id] + $this->range())->assertCreated();
        $entry = ScheduleEntry::query()->where('status', 'scheduled')->firstOrFail();
        $item = WorkoutDayCardioItem::query()->firstOrFail();
        $restDay = ScheduleEntry::query()->where('status', 'rest_day')->firstOrFail();

        $cardio = ['activity_type' => 'running', 'duration_seconds' => 600, 'performed_at' => now()->subHour()->toIso8601String()];

        // Another trainee cannot use these ids.
        $other = $this->createTrainee();
        Sanctum::actingAs($other);
        $this->postJson('/api/v1/trainee/cardio', $cardio + ['workout_day_cardio_item_id' => $item->id, 'schedule_entry_id' => $entry->id])->assertUnprocessable();

        Sanctum::actingAs($own['trainee']);
        // Rest-day entries have no planned items.
        $this->postJson('/api/v1/trainee/cardio', $cardio + ['workout_day_cardio_item_id' => $item->id, 'schedule_entry_id' => $restDay->id])->assertUnprocessable();
        // An item that does not belong to the entry's day.
        $otherDay = WorkoutProgramDay::create(['workout_program_id' => $own['program']->id, 'day_number' => 2, 'name' => 'Other']);
        $foreignItem = $otherDay->cardioItems()->create(['sort_order' => 0, 'activity_type' => 'cycling', 'target_duration_seconds' => 60]);
        $this->postJson('/api/v1/trainee/cardio', $cardio + ['workout_day_cardio_item_id' => $foreignItem->id, 'schedule_entry_id' => $entry->id])->assertUnprocessable();
        // Canceled entries are not completable.
        $entry->forceFill(['status' => 'canceled'])->save();
        $this->postJson('/api/v1/trainee/cardio', $cardio + ['workout_day_cardio_item_id' => $item->id, 'schedule_entry_id' => $entry->id])->assertUnprocessable();

        $this->assertSame(0, CardioSession::query()->count());
    }

    public function test_coach_never_sees_cardio_planned_in_the_trainees_personal_program(): void
    {
        $own = $this->ownContext();
        $this->postJson('/api/v1/trainee/schedule/generate', ['assignment_id' => $own['assignment']->id] + $this->range())->assertCreated();
        $entry = ScheduleEntry::query()->where('status', 'scheduled')->firstOrFail();
        $item = WorkoutDayCardioItem::query()->firstOrFail();
        $this->postJson('/api/v1/trainee/cardio', [
            'activity_type' => 'running', 'duration_seconds' => 600, 'performed_at' => now()->subHour()->toIso8601String(),
            'workout_day_cardio_item_id' => $item->id, 'schedule_entry_id' => $entry->id,
        ])->assertCreated();

        $coach = $this->createCoach();
        $this->linkCoach($coach, $own['trainee']);
        Sanctum::actingAs($coach);
        // Cardio linked to a personal program is private: not listed, not readable, not in analytics.
        $this->getJson("/api/v1/coach/trainees/{$own['trainee']->id}/cardio")->assertOk()->assertJsonCount(0, 'data');
        $cardioId = CardioSession::query()->firstOrFail()->id;
        $this->getJson("/api/v1/coach/trainees/{$own['trainee']->id}/cardio/{$cardioId}")->assertNotFound();
    }

    public function test_ending_an_assignment_cancels_future_scheduled_entries(): void
    {
        $ctx = $this->coachContext();
        Sanctum::actingAs($ctx['coach']);
        $this->postJson("/api/v1/coach/trainees/{$ctx['trainee']->id}/schedule/generate", ['assignment_id' => $ctx['assignment']->id] + $this->range())->assertCreated();

        $this->postJson("/api/v1/coach/assignments/{$ctx['assignment']->id}/end")->assertOk();

        $this->assertSame(0, ScheduleEntry::query()->where('status', 'scheduled')->count());
        $this->assertSame(6, ScheduleEntry::query()->where('status', 'canceled')->count()); // Monday workout + 5 future rest days
    }

    public function test_profile_timezone_is_validated_stored_and_exposed(): void
    {
        $trainee = $this->createTrainee();
        Sanctum::actingAs($trainee);

        $this->getJson('/api/v1/profile')->assertOk()->assertJsonPath('data.trainee_profile.timezone', 'Africa/Cairo');
        $this->patchJson('/api/v1/profile', ['timezone' => 'Mars/Olympus'])->assertUnprocessable();
        $this->patchJson('/api/v1/profile', ['timezone' => 'America/Los_Angeles'])
            ->assertOk()
            ->assertJsonPath('data.trainee_profile.timezone', 'America/Los_Angeles');

        $this->assertInstanceOf(User::class, $trainee);
    }
}
