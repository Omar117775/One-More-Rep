<?php

namespace Tests\Feature;

use App\Enums\Enums\ScheduleEntryStatus;
use App\Models\Exercise;
use App\Models\PersonalRecord;
use App\Models\Role;
use App\Models\ScheduleEntry;
use App\Models\User;
use App\Models\WorkoutAssignment;
use App\Models\WorkoutProgram;
use App\Services\Training\ScheduleService;
use Carbon\CarbonImmutable;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;

/** M6 security-review hardening: tenant isolation of the coach web dashboard. */
class CoachWebIsolationTest extends FeatureTestCase
{
    use CreatesTrainingData;
    use CreatesUsers;

    private User $coach;

    private User $trainee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-11-04 12:00:00', 'UTC'));

        $this->coach = $this->createCoach();
        $this->trainee = $this->createTrainee(['email_verified_at' => now()]);
        $this->linkCoach($this->coach, $this->trainee);
    }

    private function exercise(string $name): Exercise
    {
        return $this->makeExercise(['name' => $name]);
    }

    private function entry(User $trainee, WorkoutAssignment $assignment, string $date, string $status): ScheduleEntry
    {
        return ScheduleEntry::create([
            'trainee_id' => $trainee->id,
            'workout_assignment_id' => $assignment->id,
            'workout_program_day_id' => $assignment->program->days->first()->id,
            'scheduled_date' => $date,
            'status' => $status,
        ]);
    }

    /** @return array{program: WorkoutProgram, assignment: WorkoutAssignment, exercise: Exercise} */
    private function traineeOwned(User $owner): array
    {
        $exercise = $this->exercise('Private Lift');
        $program = $this->makeProgram($this->coach, $exercise, [
            'owner_type' => WorkoutProgram::OWNER_TRAINEE,
            'coach_id' => null,
            'trainee_owner_id' => $owner->id,
            'name' => 'Private Plan',
        ]);
        $assignment = $this->makeAssignment($owner, $owner, $program, ['starts_on' => '2026-11-01', 'ends_on' => '2026-12-31']);

        return compact('program', 'assignment', 'exercise');
    }

    private function ownAssignment(): WorkoutAssignment
    {
        return $this->makeAssignment($this->coach, $this->trainee, $this->makeProgram($this->coach), [
            'starts_on' => '2026-11-01', 'ends_on' => '2026-12-31',
        ]);
    }

    public function test_trainee_owned_program_ids_are_not_found_on_every_coach_program_route(): void
    {
        $id = $this->traineeOwned($this->trainee)['program']->id;

        $this->actingAs($this->coach)->get("/coach/programs/{$id}")->assertNotFound();
        $this->actingAs($this->coach)->get("/coach/programs/{$id}/edit")->assertNotFound();
        $this->actingAs($this->coach)->put("/coach/programs/{$id}", ['name' => 'Hijack'])->assertNotFound();
        $this->actingAs($this->coach)->delete("/coach/programs/{$id}")->assertNotFound();
        $this->actingAs($this->coach)->post("/coach/programs/{$id}/toggle-active")->assertNotFound();
        $this->actingAs($this->coach)->post('/coach/assignments', [
            'program_id' => $id, 'trainee_id' => $this->trainee->id, 'starts_on' => '2026-11-04',
        ])->assertSessionHasErrors('program_id');

        $fresh = WorkoutProgram::findOrFail($id);
        $this->assertSame('Private Plan', $fresh->name);
        $this->assertTrue($fresh->is_active);
        $this->assertSame(1, WorkoutAssignment::count());
        $this->actingAs($this->coach)->get('/coach/programs')->assertOk()->assertDontSee('Private Plan');
    }

    public function test_assign_form_posts_program_id_and_foreign_or_missing_ids_get_the_same_error(): void
    {
        $program = $this->makeProgram($this->coach);
        $foreign = $this->makeProgram($this->createCoach());

        $this->actingAs($this->coach)->get("/coach/trainees/{$this->trainee->id}")
            ->assertOk()
            ->assertSee('name="program_id"', false);

        $message = 'The selected program is not available.';
        foreach ([$foreign->id, 999999] as $id) {
            $this->actingAs($this->coach)->post('/coach/assignments', [
                'program_id' => $id, 'trainee_id' => $this->trainee->id, 'starts_on' => '2026-11-04',
            ])->assertSessionHasErrors(['program_id' => $message]);
        }

        $this->actingAs($this->coach)->post('/coach/assignments', [
            'program_id' => 'abc', 'trainee_id' => $this->trainee->id, 'starts_on' => '2026-11-04',
        ])->assertSessionHasErrors('program_id');
        $this->assertSame(0, WorkoutAssignment::count());

        $this->actingAs($this->coach)->post('/coach/assignments', [
            'program_id' => $program->id, 'trainee_id' => $this->trainee->id, 'starts_on' => '2026-11-04',
        ])->assertRedirect(route('coach.trainees.show', $this->trainee->id));
        $this->assertSame(1, WorkoutAssignment::count());
    }

    public function test_generate_and_cancel_on_trainee_owned_assignment_or_entry_are_not_found(): void
    {
        $owned = $this->traineeOwned($this->trainee);
        $scheduled = $this->entry($this->trainee, $owned['assignment'], '2026-11-06', 'scheduled');

        $this->actingAs($this->coach)->post("/coach/trainees/{$this->trainee->id}/schedule/generate", [
            'assignment_id' => $owned['assignment']->id, 'from' => '2026-11-04', 'to' => '2026-11-10',
        ])->assertNotFound();
        $this->actingAs($this->coach)->post("/coach/trainees/{$this->trainee->id}/schedule/{$scheduled->id}/cancel")->assertNotFound();

        $this->assertSame(1, ScheduleEntry::count());
        $this->assertSame(ScheduleEntryStatus::SCHEDULED, $scheduled->fresh()->status);
    }

    public function test_prs_and_adherence_exclude_trainee_owned_and_other_coach_programs(): void
    {
        $own = $this->ownAssignment();
        $private = $this->traineeOwned($this->trainee);
        $otherCoach = $this->createCoach();
        $foreignProgram = $this->makeProgram($otherCoach, $this->exercise('Foreign Lift'), ['name' => 'Foreign Plan']);
        $foreignAssignment = $this->makeAssignment($otherCoach, $this->trainee, $foreignProgram);

        $this->entry($this->trainee, $own, '2026-11-02', 'completed');
        foreach ([$private['assignment'], $foreignAssignment] as $other) {
            $this->entry($this->trainee, $other, '2026-10-28', 'missed');
            $this->entry($this->trainee, $other, '2026-10-29', 'missed');
        }

        $sessions = [
            [$this->makeSession($this->trainee, $own), $own->program->days->first()->exercises->first()->exercise_id],
            [$this->makeSession($this->trainee, $private['assignment']), $private['exercise']->id],
            [$this->makeSession($this->trainee, $foreignAssignment), $foreignProgram->days->first()->exercises->first()->exercise_id],
        ];
        foreach ($sessions as [$session, $exerciseId]) {
            PersonalRecord::create([
                'trainee_id' => $this->trainee->id, 'exercise_id' => $exerciseId, 'record_type' => 'max_weight',
                'value' => 100, 'reps' => 5, 'workout_session_id' => $session->id, 'workout_set_id' => $session->sets->first()->id, 'achieved_at' => now(),
            ]);
        }

        $adherence = app(ScheduleService::class)->adherenceSummary($this->trainee->id, $this->coach->id);
        $this->assertSame(1, $adherence['completed']);
        $this->assertSame(0, $adherence['missed']);
        $this->assertSame(100, $adherence['percent']);

        $this->actingAs($this->coach)->get("/coach/trainees/{$this->trainee->id}")
            ->assertOk()
            ->assertSee('Barbell Bench Press')
            ->assertDontSee('Private Lift')
            ->assertDontSee('Foreign Lift')
            ->assertDontSee('Private Plan')
            ->assertDontSee('Foreign Plan');
    }

    public function test_end_assignment_is_not_found_after_the_relationship_ended(): void
    {
        $former = $this->createTrainee(['email_verified_at' => now()]);
        $this->linkCoach($this->coach, $former, 'ended');
        $assignment = $this->makeAssignment($this->coach, $former, $this->makeProgram($this->coach));

        $this->actingAs($this->coach)->post("/coach/assignments/{$assignment->id}/end")->assertNotFound();
        $this->assertSame('active', $assignment->fresh()->status->value);
    }

    public function test_generate_and_cancel_on_a_former_trainee_are_not_found(): void
    {
        $former = $this->createTrainee(['email_verified_at' => now()]);
        $this->linkCoach($this->coach, $former, 'ended');
        $assignment = $this->makeAssignment($this->coach, $former, $this->makeProgram($this->coach), ['starts_on' => '2026-11-01', 'ends_on' => '2026-12-31']);
        $entry = $this->entry($former, $assignment, '2026-11-06', 'scheduled');

        $this->actingAs($this->coach)->post("/coach/trainees/{$former->id}/schedule/generate", [
            'assignment_id' => $assignment->id, 'from' => '2026-11-04', 'to' => '2026-11-10',
        ])->assertNotFound();
        $this->actingAs($this->coach)->post("/coach/trainees/{$former->id}/schedule/{$entry->id}/cancel")->assertNotFound();

        $this->assertSame(1, ScheduleEntry::count());
        $this->assertSame(ScheduleEntryStatus::SCHEDULED, $entry->fresh()->status);
    }

    public function test_agenda_without_range_is_not_found_for_unrelated_or_missing_trainees(): void
    {
        $stranger = $this->createTrainee(['email_verified_at' => now()]);

        $this->actingAs($this->coach)->get("/coach/trainees/{$stranger->id}")->assertNotFound();
        $this->actingAs($this->coach)->get('/coach/trainees/987654')->assertNotFound();
    }

    public function test_super_admin_coach_cannot_open_or_write_to_an_unassigned_trainee(): void
    {
        $dual = $this->createCoach(['email_verified_at' => now()]);
        $dual->roles()->syncWithoutDetaching([Role::firstOrCreate(['name' => 'super_admin'])->id]);
        $dual = $dual->fresh('roles');
        $this->assertTrue($dual->isSuperAdmin() && $dual->isCoach());

        $program = $this->makeProgram($dual);
        $foreign = $this->ownAssignment();
        $entry = $this->entry($this->trainee, $foreign, '2026-11-06', 'scheduled');

        $writes = fn () => [
            $this->actingAs($dual)->post('/coach/assignments', ['program_id' => $program->id, 'trainee_id' => $this->trainee->id, 'starts_on' => '2026-11-04']),
            $this->actingAs($dual)->post("/coach/trainees/{$this->trainee->id}/schedule/generate", ['assignment_id' => $foreign->id, 'from' => '2026-11-04', 'to' => '2026-11-10']),
            $this->actingAs($dual)->post("/coach/trainees/{$this->trainee->id}/schedule/{$entry->id}/cancel"),
            $this->actingAs($dual)->post("/coach/assignments/{$foreign->id}/end"),
        ];

        // Enforcement on: a multi-role account fails closed before reaching the controller.
        foreach ($writes() as $response) {
            $response->assertRedirect(route('coach.dashboard'))->assertSessionHas('error');
        }
        $this->assertSame(ScheduleEntryStatus::SCHEDULED, $entry->fresh()->status);

        // Enforcement off: the tenant checks themselves still refuse the unassigned trainee.
        config(['subscriptions.enforce' => false]);
        $this->actingAs($dual)->get("/coach/trainees/{$this->trainee->id}")->assertNotFound();
        $this->actingAs($dual)->post('/coach/assignments', [
            'program_id' => $program->id, 'trainee_id' => $this->trainee->id, 'starts_on' => '2026-11-04',
        ])->assertSessionHasErrors('trainee_id');
        $this->actingAs($dual)->post("/coach/trainees/{$this->trainee->id}/schedule/generate", [
            'assignment_id' => $foreign->id, 'from' => '2026-11-04', 'to' => '2026-11-10',
        ])->assertNotFound();
        $this->actingAs($dual)->post("/coach/trainees/{$this->trainee->id}/schedule/{$entry->id}/cancel")->assertNotFound();
        $this->actingAs($dual)->post("/coach/assignments/{$foreign->id}/end")->assertNotFound();

        $this->assertSame(ScheduleEntryStatus::SCHEDULED, $entry->fresh()->status);
        $this->assertSame('active', $foreign->fresh()->status->value);
    }
}
