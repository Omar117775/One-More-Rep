<?php

namespace Tests\Feature\Journeys;

use App\Http\Middleware\EnsureApiEmailIsVerified;

/**
 * Regression P2-01 (QA run QA-20261118-0215): role-gated routes with a bound child id must not reveal
 * whether the id exists to a caller with the wrong role. `role:` has to run before SubstituteBindings,
 * otherwise route-model binding answers 404 for a missing id and the role gate 403 for an existing one.
 */
class RoleGateBeforeBindingTest extends JourneyTestCase
{
    private function statusPair(string $existingUri, string $missingUri): array
    {
        return [$this->getJson($existingUri)->status(), $this->getJson($missingUri)->status()];
    }

    public function test_wrong_role_gets_identical_response_for_existing_and_missing_ids(): void
    {
        $trainee = $this->createTrainee();
        $coach = $this->createCoach();
        [, $assignmentId, $exerciseId] = $this->traineeOwnProgram($trainee);
        $sessionId = $this->logSession($trainee, $assignmentId, $exerciseId)->assertCreated()->json('data.id');
        $this->as($trainee);
        $cardioId = $this->postJson('/api/v1/trainee/cardio', ['activity_type' => 'running', 'duration_seconds' => 600, 'performed_at' => now()->subMinute()->toIso8601String()])->assertCreated()->json('data.id');
        $measurementId = $this->postJson('/api/v1/trainee/progress', ['measured_on' => now()->toDateString(), 'weight_kg' => 80])->assertCreated()->json('data.id');
        $this->adminLink($coach, $trainee);
        [$coachProgramId] = $this->coachProgramAssigned($coach, $trainee);

        $cases = [
            // [actor, existing uri, missing uri]
            [$coach, "/api/v1/trainee/sessions/{$sessionId}", '/api/v1/trainee/sessions/99999999'],
            [$coach, "/api/v1/trainee/cardio/{$cardioId}", '/api/v1/trainee/cardio/99999999'],
            [$coach, "/api/v1/trainee/progress/{$measurementId}", '/api/v1/trainee/progress/99999999'],
            [$coach, "/api/v1/trainee/assignments/{$assignmentId}", '/api/v1/trainee/assignments/99999999'],
            [$coach, "/api/v1/admin/users/{$trainee->id}/subscriptions", '/api/v1/admin/users/99999999/subscriptions'],
            [$trainee, "/api/v1/admin/users/{$coach->id}/subscriptions", '/api/v1/admin/users/99999999/subscriptions'],
            [$trainee, "/api/v1/coach/programs/{$coachProgramId}", '/api/v1/coach/programs/99999999'],
        ];

        foreach ($cases as [$actor, $existing, $missing]) {
            $this->as($actor);
            [$a, $b] = $this->statusPair($existing, $missing);
            $this->assertSame(403, $a, "{$existing}: wrong role must be refused");
            $this->assertSame($a, $b, "{$existing} vs {$missing}: existing and missing ids must not differ");
        }
    }

    public function test_right_role_keeps_legitimate_access_and_ownership_is_still_enforced(): void
    {
        $trainee = $this->createTrainee();
        $other = $this->createTrainee();
        $coach = $this->createCoach();
        $otherCoach = $this->createCoach();
        [, $assignmentId, $exerciseId] = $this->traineeOwnProgram($trainee);
        $sessionId = $this->logSession($trainee, $assignmentId, $exerciseId)->assertCreated()->json('data.id');
        $this->adminLink($coach, $trainee);
        [$coachProgramId] = $this->coachProgramAssigned($coach, $trainee);

        // Owner reads its own session; another trainee gets the same 404 as for a missing id.
        $this->as($trainee)->getJson("/api/v1/trainee/sessions/{$sessionId}")->assertOk();
        $this->as($other);
        $this->assertSame([404, 404], $this->statusPair("/api/v1/trainee/sessions/{$sessionId}", '/api/v1/trainee/sessions/99999999'));

        // Owning coach reads its program; another coach gets the same 404 as for a missing id.
        $this->as($coach)->getJson("/api/v1/coach/programs/{$coachProgramId}")->assertOk();
        $this->as($otherCoach);
        $this->assertSame([404, 404], $this->statusPair("/api/v1/coach/programs/{$coachProgramId}", '/api/v1/coach/programs/99999999'));

        // Super admin keeps access; a missing user is a plain 404 for the authorized role.
        $this->as($this->journeyAdmin());
        $this->getJson("/api/v1/admin/users/{$trainee->id}/subscriptions")->assertOk();
        $this->getJson('/api/v1/admin/users/99999999/subscriptions')->assertNotFound();
    }

    /** Regression P3-05: coach.service ran before active/verified; a disabled/unverified coach without the service got the generic 403. */
    public function test_disabled_or_unverified_coach_gets_specific_code_on_service_gated_routes(): void
    {
        $trainee = $this->createTrainee();
        [, $assignmentId, $exerciseId] = $this->traineeOwnProgram($trainee);
        $sessionId = $this->logSession($trainee, $assignmentId, $exerciseId)->assertCreated()->json('data.id');

        $disabled = $this->createCoach();
        $disabled->forceFill(['is_active' => false])->save();
        $this->as($disabled);
        $this->getJson("/api/v1/coach/trainees/{$trainee->id}/workouts/{$sessionId}")->assertForbidden()->assertJsonPath('code', 'account_disabled');

        $unverified = $this->createCoach();
        $unverified->forceFill(['email_verified_at' => null])->save();
        $this->as($unverified);
        $this->getJson("/api/v1/coach/trainees/{$trainee->id}/workouts/{$sessionId}")->assertForbidden()
            ->assertJsonPath('code', EnsureApiEmailIsVerified::CODE);
    }

    public function test_coach_without_service_and_unrelated_coach_get_identical_responses_on_child_routes(): void
    {
        $trainee = $this->createTrainee();
        [, $assignmentId, $exerciseId] = $this->traineeOwnProgram($trainee);
        $sessionId = $this->logSession($trainee, $assignmentId, $exerciseId)->assertCreated()->json('data.id');
        $noService = $this->createCoach();
        $this->adminLink($noService, $trainee, []);
        $unrelated = $this->createCoach();

        foreach ([$noService, $unrelated] as $coach) {
            $this->as($coach);
            [$a, $b] = $this->statusPair("/api/v1/coach/trainees/{$trainee->id}/workouts/{$sessionId}", "/api/v1/coach/trainees/{$trainee->id}/workouts/99999999");
            $this->assertSame(403, $a);
            $this->assertSame($a, $b);
        }
    }
}
