<?php

namespace Tests\Feature\Journeys;

use Illuminate\Support\Str;

/** Journey 3: a trainee with no coach builds and logs their own training. */
class J03IndependentTraineeJourneyTest extends JourneyTestCase
{
    public function test_trainee_without_coach_creates_program_logs_idempotently_and_reads_prs_and_achievements(): void
    {
        $trainee = $this->createTrainee();
        $coach = $this->createCoach();
        $other = $this->createTrainee();
        $this->adminLink($coach, $other);

        $this->loginAs($trainee);
        $this->getJson('/api/v1/trainee/relationships')->assertOk()->assertJsonCount(0, 'data');
        [$programId, $assignmentId, $exerciseId] = $this->traineeOwnProgram($trainee);

        $uuid = (string) Str::uuid();
        $payload = $this->sessionPayload($assignmentId, $exerciseId, ['client_session_id' => $uuid]);
        $first = $this->postJson('/api/v1/trainee/sessions', $payload)->assertCreated();
        $second = $this->postJson('/api/v1/trainee/sessions', $payload)->assertOk();
        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->getJson('/api/v1/trainee/sessions')->assertOk()->assertJsonCount(1, 'data');

        $this->assertNotEmpty($this->getJson('/api/v1/trainee/personal-records')->assertOk()->json('data'));
        $keys = collect($this->getJson('/api/v1/trainee/achievements')->assertOk()->json('data.earned'))->pluck('key')->all();
        $this->assertContains('first_workout', $keys);
        $this->getJson('/api/v1/trainee/analytics')->assertOk()->assertJsonPath('data.workouts.sessions', 1);

        // No coach sees any of it.
        foreach (['workouts', 'personal-records', 'analytics', 'achievements', 'cardio', 'schedule'] as $path) {
            $this->as($coach)->getJson("/api/v1/coach/trainees/{$trainee->id}/{$path}")->assertForbidden();
        }
        $this->as($coach);
        $this->assertNotContains($trainee->id, $this->ids($this->getJson('/api/v1/coach/trainees')->assertOk()));
        $this->getJson('/api/v1/coach/assignments')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/coach/programs/{$programId}")->assertNotFound();
    }
}
