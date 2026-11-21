<?php

namespace Tests\Feature\Journeys;

/** Journey 8: workout + nutrition together, and per-relationship independence. */
class J08CombinedEntitlementJourneyTest extends JourneyTestCase
{
    public function test_combined_entitlement_opens_workout_surfaces(): void
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $this->adminLink($coach, $trainee, ['workout', 'nutrition']);
        [, $assignmentId, $exerciseId] = $this->coachProgramAssigned($coach, $trainee);
        $this->logSession($trainee, $assignmentId, $exerciseId)->assertCreated();

        $this->assertCoachWorkoutAccess($coach, $trainee, true);
        $this->getJson('/api/v1/coach/trainees')->assertOk()->assertJsonPath('data.0.services', ['nutrition', 'workout']);
        $this->as($trainee)->getJson("/api/v1/trainee/coaches/{$coach->id}/workspace")->assertOk()->assertJsonCount(2, 'data.services');
    }

    public function test_combined_entitlement_opens_nutrition_surfaces(): void
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $this->adminLink($coach, $trainee, ['workout', 'nutrition']);

        $this->assertCoachNutritionAccess($coach, $trainee, true);
    }

    public function test_an_entitlement_on_one_relationship_never_leaks_to_another_trainee_or_coach(): void
    {
        $coach = $this->createCoach();
        $other = $this->createCoach();
        $paid = $this->createTrainee();
        $bare = $this->createTrainee();
        $this->adminLink($coach, $paid, ['workout', 'nutrition']);
        $this->adminLink($coach, $bare, []);
        $this->adminLink($other, $paid, []);

        $this->assertCoachWorkoutAccess($coach, $paid, true);
        $this->assertCoachWorkoutAccess($coach, $bare, false);
        $this->assertCoachWorkoutAccess($other, $paid, false);
    }
}
