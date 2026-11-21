<?php

namespace Tests\Feature\Journeys;

use App\Enums\Enums\CoachService;
use App\Models\ServiceEntitlement;
use App\Models\Subscription;

/** Journey 14: a trainee buys coaching for one specific coach (D-5); extends J10 (payment) and J11 (activation code). */
class J14ServicePurchaseJourneyTest extends JourneyTestCase
{
    protected bool $autoSubscribe = false;

    public function test_trainee_buys_workout_coaching_for_one_of_two_coaches_end_to_end(): void
    {
        $trainee = $this->createTrainee();
        $coachA = $this->createCoach();
        $coachB = $this->createCoach();
        $linkA = $this->adminLink($coachA, $trainee, []);
        $this->adminLink($coachB, $trainee, []);

        $plan = $this->makePlan('trainee', ['price_minor' => 120000, 'created_by' => $this->journeyAdmin()->id]);
        $plan->service = CoachService::WORKOUT;
        $plan->save();

        // The trainee discovers the plan for coach A only and buys it.
        $this->as($trainee)->getJson("/api/v1/trainee/coaches/{$coachA->id}/service-plans")->assertOk()->assertJsonPath('data.0.id', $plan->id);
        $paymentId = $this->submitPayment($trainee, $plan, ['relationship_id' => $linkA])->assertCreated()
            ->assertJsonPath('data.status', 'submitted')->assertJsonPath('data.coach.id', $coachA->id)->json('data.id');
        $this->assertSame(0, ServiceEntitlement::query()->count(), 'Submitting grants nothing.');

        // Admin approves with the exact amount; a receipt with the service line and a code are issued.
        $this->as($this->journeyAdmin());
        $this->postJson("/api/v1/admin/payments/{$paymentId}/approve", ['amount' => '1.00'])->assertUnprocessable();
        $approved = $this->postJson("/api/v1/admin/payments/{$paymentId}/approve", ['amount' => '1200.00'])->assertOk();
        $approved->assertJsonPath('data.receipt.lines.0.description', "Workout coaching — {$coachA->name} — 1 months");
        $code = $approved->json('data.activation_code.code');
        $this->assertNotEmpty($code);

        // Redeeming creates the entitlement for coach A only.
        $this->as($trainee)->postJson('/api/v1/activation-codes/redeem', ['code' => $code])->assertCreated()->assertJsonPath('data.service', 'workout');
        $this->assertCoachWorkoutAccess($coachA, $trainee, true);
        $this->assertCoachWorkoutAccess($coachB, $trainee, false);
        $this->assertSame(0, Subscription::query()->where('user_id', $trainee->id)->count());

        $this->as($trainee)->getJson('/api/v1/trainee/relationships')->assertOk();
        $this->getJson('/api/v1/receipts')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.coach.display_name', $coachA->name);
    }

    public function test_a_trainee_cannot_buy_for_another_trainees_relationship(): void
    {
        $trainee = $this->createTrainee();
        $victim = $this->createTrainee();
        $coach = $this->createCoach();
        $victimLink = $this->adminLink($coach, $victim, []);
        $plan = $this->makePlan('trainee', ['created_by' => $this->journeyAdmin()->id]);
        $plan->service = CoachService::NUTRITION;
        $plan->save();

        $this->submitPayment($trainee, $plan, ['relationship_id' => $victimLink])->assertUnprocessable()->assertJsonValidationErrors('relationship_id');
        $this->as($trainee)->getJson("/api/v1/trainee/coaches/{$coach->id}/service-plans")->assertNotFound();
        $this->assertDatabaseCount('payments', 0);
    }
}
