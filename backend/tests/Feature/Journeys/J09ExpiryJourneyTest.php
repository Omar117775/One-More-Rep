<?php

namespace Tests\Feature\Journeys;

use App\Models\ServiceEntitlement;
use App\Models\Subscription;

/** Journey 9: platform subscription expiry (trainee and coach) and service entitlement expiry/revocation. */
class J09ExpiryJourneyTest extends JourneyTestCase
{
    public function test_trainee_subscription_boundary_blocks_writes_and_keeps_reads(): void
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $this->adminLink($coach, $trainee, ['workout']);
        [, $coachAssignment, $coachExercise] = $this->coachProgramAssigned($coach, $trainee);
        [, $ownAssignment, $ownExercise] = $this->traineeOwnProgram($trainee);
        $this->logSession($trainee, $coachAssignment, $coachExercise)->assertCreated();

        // Boundary: access until ends_at, none after.
        Subscription::query()->where('user_id', $trainee->id)->update(['status' => 'active', 'starts_at' => now()->subDay(), 'ends_at' => now()->addMinutes(30)]);
        $this->logSession($trainee, $ownAssignment, $ownExercise, ['started_at' => now()->subHours(6)->toIso8601String(), 'completed_at' => now()->subHours(5)->toIso8601String()])->assertCreated();
        $this->travel(31)->minutes();

        $this->loginAs($trainee);
        $this->postJson('/api/v1/trainee/sessions', $this->sessionPayload($ownAssignment, $ownExercise))->assertForbidden()->assertJsonPath('code', 'subscription_expired');
        $this->postJson('/api/v1/trainee/programs', $this->strengthProgramPayload($ownExercise))->assertForbidden()->assertJsonPath('code', 'subscription_expired');
        $this->postJson('/api/v1/trainee/progress', ['measured_on' => now()->toDateString(), 'weight_kg' => 80])->assertForbidden();
        $this->postJson('/api/v1/trainee/schedule/generate', ['assignment_id' => $ownAssignment, 'from' => now()->toDateString(), 'to' => now()->addDays(6)->toDateString()])->assertForbidden();

        // Reads and history stay open; the coach still reads coach-program data.
        $this->getJson('/api/v1/trainee/sessions')->assertOk();
        $this->getJson('/api/v1/trainee/personal-records')->assertOk();
        $this->getJson('/api/v1/trainee/achievements')->assertOk();
        $this->getJson('/api/v1/subscription')->assertOk();
        $this->assertCoachWorkoutAccess($coach, $trainee, true);
    }

    public function test_expired_trainee_can_renew_through_payment_and_activation_code(): void
    {
        $trainee = $this->createTrainee();
        $plan = $this->makePlan('trainee', ['created_by' => $this->journeyAdmin()->id]);
        $this->expireSubscriptions($trainee);

        $paymentId = $this->submitPayment($trainee, $plan)->assertCreated()->json('data.id');
        $this->as($this->journeyAdmin());
        $code = $this->postJson("/api/v1/admin/payments/{$paymentId}/approve", ['amount' => '650.00'])->assertOk()->json('data.activation_code.code');
        $this->as($trainee)->postJson('/api/v1/activation-codes/redeem', ['code' => $code])->assertCreated();
        $this->getJson('/api/v1/trainee/sessions')->assertOk();
    }

    public function test_coach_subscription_boundary_blocks_writes_and_keeps_reads(): void
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $this->adminLink($coach, $trainee);
        [$programId] = $this->coachProgramAssigned($coach, $trainee);

        Subscription::query()->where('user_id', $coach->id)->update(['status' => 'active', 'starts_at' => now()->subDay(), 'ends_at' => now()->addMinutes(30)]);
        $this->as($coach)->patchJson("/api/v1/coach/programs/{$programId}", ['name' => 'Renamed in time'])->assertOk();
        $this->travel(31)->minutes();
        $this->as($coach)->patchJson("/api/v1/coach/programs/{$programId}", ['name' => 'Too late'])->assertForbidden()->assertJsonPath('code', 'subscription_expired');
        $this->assertCoachWorkoutAccess($coach, $trainee, true);
    }

    public function test_service_entitlement_expiry_removes_coach_access_but_trainee_keeps_assigned_program(): void
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $relationshipId = $this->adminLink($coach, $trainee, []);
        $this->as($this->journeyAdmin())->postJson("/api/v1/admin/relationships/{$relationshipId}/services", [
            'service' => 'workout', 'reason' => 'Ten day trial', 'ends_at' => now()->addDays(10)->toIso8601String(),
        ])->assertCreated();
        [, $assignmentId, $exerciseId] = $this->coachProgramAssigned($coach, $trainee);
        $this->logSession($trainee, $assignmentId, $exerciseId)->assertCreated();
        $this->assertCoachWorkoutAccess($coach, $trainee, true);

        $this->travel(10)->days();
        $this->travel(1)->hours();
        $this->assertCoachWorkoutAccess($coach, $trainee, false);
        $this->as($coach)->postJson("/api/v1/coach/trainees/{$trainee->id}/schedule/generate", [
            'assignment_id' => $assignmentId, 'from' => now()->toDateString(), 'to' => now()->addDays(6)->toDateString(),
        ])->assertForbidden();

        // D-4: the trainee keeps the already-assigned program.
        $this->as($trainee);
        $this->getJson("/api/v1/trainee/assignments/{$assignmentId}")->assertOk();
        $this->assertCount(1, $this->getJson('/api/v1/trainee/sessions')->assertOk()->json('data'));
    }

    public function test_admin_revocation_of_a_service_takes_effect_immediately(): void
    {
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $relationshipId = $this->adminLink($coach, $trainee, ['workout']);
        $entitlementId = ServiceEntitlement::query()->where('relationship_id', $relationshipId)->value('id');
        $this->assertCoachWorkoutAccess($coach, $trainee, true);

        $this->as($this->journeyAdmin());
        $this->postJson("/api/v1/admin/relationship-services/{$entitlementId}/revoke", [])->assertUnprocessable();
        $this->postJson("/api/v1/admin/relationship-services/{$entitlementId}/revoke", ['reason' => 'Refund issued'])->assertOk();
        $this->assertCoachWorkoutAccess($coach, $trainee, false);
    }
}
