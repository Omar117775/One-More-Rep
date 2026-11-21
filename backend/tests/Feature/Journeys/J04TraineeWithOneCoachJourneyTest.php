<?php

namespace Tests\Feature\Journeys;

/** Journey 4: a trainee with one coach keeps assigned and personal programs side by side (owner decision C, I-8 withdrawn). */
class J04TraineeWithOneCoachJourneyTest extends JourneyTestCase
{
    public function test_assigned_and_own_programs_coexist_and_the_coach_sees_only_coach_program_data(): void
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $this->adminLink($coach, $trainee, ['workout']);

        [, $coachAssignment, $coachExercise] = $this->coachProgramAssigned($coach, $trainee);
        // Having a coach does not block own programs.
        [$ownProgram, $ownAssignment, $ownExercise] = $this->traineeOwnProgram($trainee, null, 'Mine');

        $this->loginAs($trainee);
        $this->assertSame([$ownProgram], $this->ids($this->getJson('/api/v1/trainee/programs')->assertOk()), 'Own programs list never contains coach programs.');
        $assignments = $this->ids($this->getJson('/api/v1/trainee/assignments')->assertOk());
        $this->assertEqualsCanonicalizing([$coachAssignment, $ownAssignment], $assignments);

        $coachSession = $this->logSession($trainee, $coachAssignment, $coachExercise)->assertCreated()->json('data.id');
        $ownSession = $this->logSession($trainee, $ownAssignment, $ownExercise, [
            'started_at' => now()->subHours(5)->toIso8601String(), 'completed_at' => now()->subHours(4)->toIso8601String(),
        ])->assertCreated()->json('data.id');

        $this->as($trainee);
        $this->assertEqualsCanonicalizing([$coachSession, $ownSession], $this->ids($this->getJson('/api/v1/trainee/sessions')->assertOk()));
        $this->getJson('/api/v1/trainee/analytics')->assertOk()->assertJsonPath('data.workouts.sessions', 2);
        $workspace = $this->getJson("/api/v1/trainee/coaches/{$coach->id}/workspace")->assertOk();
        $this->assertSame([$coachAssignment], $this->ids($workspace, 'data.programs'));

        $this->as($coach);
        $base = "/api/v1/coach/trainees/{$trainee->id}";
        $this->assertSame([$coachSession], $this->ids($this->getJson("$base/workouts")->assertOk()));
        $this->getJson("$base/workouts/{$ownSession}")->assertNotFound();
        $this->getJson("$base/analytics")->assertOk()->assertJsonPath('data.workouts.sessions', 1);
        $this->assertSame([$coachAssignment], $this->ids($this->getJson('/api/v1/coach/assignments')->assertOk()));
        foreach ($this->getJson("$base/personal-records")->assertOk()->json('data') as $pr) {
            $this->assertSame($coachSession, $pr['workout_session_id'] ?? $coachSession, 'Coach sees PRs from coach-program sessions only.');
        }
    }
}
