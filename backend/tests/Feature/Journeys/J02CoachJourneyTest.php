<?php

namespace Tests\Feature\Journeys;

/** Journey 2: a coach builds a program from the catalog, assigns it, schedules and reviews. */
class J02CoachJourneyTest extends JourneyTestCase
{
    public function test_coach_builds_assigns_schedules_and_reads_trainee_data(): void
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $this->adminLink($coach, $trainee);
        $this->makeExercise(['name' => 'Catalog Squat', 'muscle_group' => 'legs']);

        $this->loginAs($coach);
        $catalog = $this->getJson('/api/v1/exercises')->assertOk()->json('data');
        $exerciseId = collect($catalog)->firstWhere('name', 'Catalog Squat')['id'];

        [$programId, $assignmentId] = $this->coachProgramAssigned($coach, $trainee, $exerciseId, 'Leg Block');
        $this->getJson("/api/v1/coach/programs/{$programId}")->assertOk()->assertJsonPath('data.name', 'Leg Block');
        $this->getJson('/api/v1/coach/assignments')->assertOk()->assertJsonPath('data.0.id', $assignmentId);

        $from = now()->toDateString();
        $to = now()->addDays(6)->toDateString();
        $this->postJson("/api/v1/coach/trainees/{$trainee->id}/schedule/generate", ['assignment_id' => $assignmentId, 'from' => $from, 'to' => $to])
            ->assertCreated()->assertJsonPath('data.created', 1);
        $this->getJson("/api/v1/coach/trainees/{$trainee->id}/schedule?from={$from}&to={$to}")->assertOk()->assertJsonCount(7, 'data');

        $sessionId = $this->logSession($trainee, $assignmentId, $exerciseId)->assertCreated()->json('data.id');

        $this->as($coach);
        $base = "/api/v1/coach/trainees/{$trainee->id}";
        $this->assertSame([$sessionId], $this->ids($this->getJson("$base/workouts")->assertOk()));
        $this->getJson("$base/workouts/{$sessionId}")->assertOk()->assertJsonPath('data.id', $sessionId);
        $this->assertNotEmpty($this->getJson("$base/personal-records")->assertOk()->json('data'), 'First logged set sets a PR.');
        $this->getJson("$base/analytics")->assertOk()->assertJsonPath('data.workouts.sessions', 1);
        $this->getJson("$base/achievements")->assertOk();
        $this->getJson('/api/v1/coach/trainees')->assertOk()->assertJsonPath('data.0.id', $trainee->id);
    }

    public function test_expired_coach_can_read_but_not_write(): void
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $this->adminLink($coach, $trainee);
        [$programId, $assignmentId, $exerciseId] = $this->coachProgramAssigned($coach, $trainee);
        $this->logSession($trainee, $assignmentId, $exerciseId)->assertCreated();

        $this->expireSubscriptions($coach);
        $this->loginAs($coach);
        $base = "/api/v1/coach/trainees/{$trainee->id}";

        $this->getJson("$base/workouts")->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("$base/personal-records")->assertOk();
        $this->getJson("$base/analytics")->assertOk();
        $this->getJson("/api/v1/coach/programs/{$programId}")->assertOk();

        $this->postJson('/api/v1/coach/programs', $this->strengthProgramPayload($exerciseId))->assertForbidden()->assertJsonPath('code', 'subscription_expired');
        $this->patchJson("/api/v1/coach/programs/{$programId}", ['name' => 'Nope'])->assertForbidden()->assertJsonPath('code', 'subscription_expired');
        $this->postJson("/api/v1/coach/programs/{$programId}/assignments", ['trainee_id' => $trainee->id, 'starts_on' => now()->toDateString()])->assertForbidden();
        $this->postJson("$base/schedule/generate", ['assignment_id' => $assignmentId, 'from' => now()->toDateString(), 'to' => now()->addDays(6)->toDateString()])->assertForbidden();
        $this->postJson("/api/v1/coach/assignments/{$assignmentId}/end")->assertForbidden();
    }
}
