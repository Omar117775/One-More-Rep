<?php

namespace Tests\Feature\Journeys;

/** Journey 7: a nutrition-only entitlement never opens workout endpoints. */
class J07NutritionOnlyEntitlementJourneyTest extends JourneyTestCase
{
    public function test_nutrition_only_coach_is_denied_every_workout_endpoint(): void
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $this->adminLink($coach, $trainee, ['nutrition']);

        $this->assertCoachWorkoutAccess($coach, $trainee, false);

        // D-3: measurements are readable with either service; the roster lists the trainee.
        $this->getJson("/api/v1/coach/trainees/{$trainee->id}/progress")->assertOk();
        $this->getJson('/api/v1/coach/trainees')->assertOk()->assertJsonPath('data.0.services', ['nutrition']);

        // A coach with only nutrition cannot assign a workout program.
        $programId = $this->makeProgram($coach)->id;
        $this->postJson("/api/v1/coach/programs/{$programId}/assignments", ['trainee_id' => $trainee->id, 'starts_on' => now()->toDateString()])
            ->assertUnprocessable();

        // The trainee's independent workout features are unaffected.
        [, $assignmentId, $exerciseId] = $this->traineeOwnProgram($trainee);
        $sessionId = $this->logSession($trainee, $assignmentId, $exerciseId)->assertCreated()->json('data.id');
        $this->as($coach)->getJson("/api/v1/coach/trainees/{$trainee->id}/workouts")->assertForbidden();
        $existing = $this->getJson("/api/v1/coach/trainees/{$trainee->id}/workouts/{$sessionId}")->status();
        $this->assertSame(403, $existing, "existing session id must be 403, got {$existing}");
    }

    public function test_nutrition_only_coach_reaches_nutrition_endpoints(): void
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $this->adminLink($coach, $trainee, ['nutrition']);

        $this->assertCoachNutritionAccess($coach, $trainee, true);
    }
}
