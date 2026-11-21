<?php

namespace Tests\Feature\Journeys;

/** Journey 6: a workout-only entitlement opens workout endpoints and never nutrition. */
class J06WorkoutOnlyEntitlementJourneyTest extends JourneyTestCase
{
    public function test_workout_only_coach_reaches_workout_endpoints(): void
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $this->adminLink($coach, $trainee, ['workout']);

        [, $assignmentId, $exerciseId] = $this->coachProgramAssigned($coach, $trainee);
        $this->logSession($trainee, $assignmentId, $exerciseId)->assertCreated();

        $this->assertCoachWorkoutAccess($coach, $trainee, true);
        $this->getJson("/api/v1/coach/trainees/{$trainee->id}/progress")->assertOk();
        $this->getJson('/api/v1/coach/trainees')->assertOk()->assertJsonPath('data.0.services', ['workout']);

        $this->as($trainee)->getJson("/api/v1/trainee/coaches/{$coach->id}/workspace")->assertOk()
            ->assertJsonCount(1, 'data.services')->assertJsonPath('data.services.0.service', 'workout');
    }

    public function test_workout_only_coach_has_no_nutrition_access(): void
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $this->adminLink($coach, $trainee, ['workout']);

        $this->assertCoachNutritionAccess($coach, $trainee, false);
    }
}
