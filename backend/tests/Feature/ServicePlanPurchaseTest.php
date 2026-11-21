<?php

namespace Tests\Feature;

use App\Enums\Enums\CoachService;
use App\Http\Resources\ServiceEntitlementResource;
use App\Models\ActivationCode;
use App\Models\Payment;
use App\Models\ServiceEntitlement;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Payments\ActivationCodeService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Journeys\JourneyTestCase;

/** Paid per-coach service plans (D-5): purchase, approval, code redemption into an entitlement. */
class ServicePlanPurchaseTest extends JourneyTestCase
{
    protected bool $autoSubscribe = false;

    private function servicePlan(string $service = 'workout', array $overrides = []): SubscriptionPlan
    {
        $plan = $this->makePlan('trainee', array_merge(['created_by' => $this->journeyAdmin()->id, 'price_minor' => 50000], $overrides));
        $plan->service = CoachService::from($service);
        $plan->save();

        return $plan;
    }

    private function buy(User $trainee, SubscriptionPlan $plan, ?int $relationshipId, array $extra = [])
    {
        return $this->submitPayment($trainee, $plan, $relationshipId === null ? $extra : $extra + ['relationship_id' => $relationshipId]);
    }

    /** Submit, approve and return [paymentId, code]. */
    private function buyAndApprove(User $trainee, SubscriptionPlan $plan, int $relationshipId): array
    {
        $response = $this->submitAndApprove($this->journeyAdmin(), $trainee, $plan, ['relationship_id' => $relationshipId])->assertOk();

        return [$response->json('data.payment.id'), $response->json('data.activation_code.code'), $response];
    }

    private function redeem(User $user, string $code)
    {
        return $this->as($user)->postJson('/api/v1/activation-codes/redeem', ['code' => $code]);
    }

    public function test_platform_plan_lists_exclude_service_plans_and_service_plans_list_per_live_coach(): void
    {
        $trainee = $this->createTrainee();
        $coach = $this->createCoach();
        $platform = $this->makePlan('trainee', ['created_by' => $this->journeyAdmin()->id]);
        $service = $this->servicePlan('nutrition');
        $relationship = $this->adminLink($coach, $trainee, []);

        $ids = $this->as($trainee)->getJson('/api/v1/subscription-plans')->assertOk()->json('data.*.id');
        $this->assertSame([$platform->id], $ids);
        $this->assertSame([$platform->id], array_column($this->getJson('/api/v1/subscription')->json('data.available_plans'), 'id'));

        $this->getJson("/api/v1/trainee/coaches/{$coach->id}/service-plans")->assertOk()
            ->assertJsonPath('data.0.id', $service->id)
            ->assertJsonPath('data.0.service', 'nutrition')
            ->assertJsonPath('meta.relationship_id', $relationship)
            ->assertJsonCount(1, 'data');

        $this->as($this->createTrainee())->getJson("/api/v1/trainee/coaches/{$coach->id}/service-plans")->assertNotFound();
        $this->as($trainee)->getJson('/api/v1/trainee/coaches/999999/service-plans')->assertNotFound();

        $this->postJson("/api/v1/admin/relationships/{$relationship}/end")->assertStatus(403);
        $this->as($this->journeyAdmin())->postJson("/api/v1/admin/relationships/{$relationship}/end")->assertOk();
        $this->as($trainee)->getJson("/api/v1/trainee/coaches/{$coach->id}/service-plans")->assertNotFound();
    }

    public function test_admin_can_create_and_filter_service_plans_but_only_for_trainees(): void
    {
        $this->as($this->journeyAdmin());
        $base = ['name' => 'Workout coaching 1m', 'duration_unit' => 'months', 'duration_value' => 1, 'price_minor' => 90000];

        $this->postJson('/api/v1/admin/subscription-plans', $base + ['account_type' => 'trainee', 'service' => 'workout'])
            ->assertCreated()->assertJsonPath('data.service', 'workout');
        $this->postJson('/api/v1/admin/subscription-plans', ['name' => 'Coach pro'] + $base + ['account_type' => 'coach', 'service' => 'workout'])
            ->assertUnprocessable()->assertJsonValidationErrors('service');
        $this->postJson('/api/v1/admin/subscription-plans', ['name' => 'Odd'] + $base + ['account_type' => 'trainee', 'service' => 'yoga'])
            ->assertUnprocessable();
        $this->postJson('/api/v1/admin/subscription-plans', ['name' => 'Platform one'] + $base + ['account_type' => 'trainee'])
            ->assertCreated()->assertJsonPath('data.service', null);

        $this->getJson('/api/v1/admin/subscription-plans?service=platform')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/admin/subscription-plans?service=workout')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_service_of_a_plan_cannot_change_once_payments_exist(): void
    {
        $trainee = $this->createTrainee();
        $coach = $this->createCoach();
        $relationship = $this->adminLink($coach, $trainee, []);
        $plan = $this->servicePlan();
        $free = $this->servicePlan('nutrition');

        $this->as($this->journeyAdmin())->patchJson("/api/v1/admin/subscription-plans/{$free->id}", ['service' => 'workout'])->assertOk()->assertJsonPath('data.service', 'workout');
        $this->buy($trainee, $plan, $relationship)->assertCreated();
        $this->as($this->journeyAdmin())->patchJson("/api/v1/admin/subscription-plans/{$plan->id}", ['service' => null])->assertUnprocessable()->assertJsonValidationErrors('service');
        $this->assertSame(CoachService::WORKOUT, $plan->fresh()->service);
    }

    public function test_submit_rules_for_relationship_and_plan_kind(): void
    {
        $trainee = $this->createTrainee();
        $other = $this->createTrainee();
        $coach = $this->createCoach();
        $unlinkedCoach = $this->createCoach();
        $mine = $this->adminLink($coach, $trainee, []);
        $theirs = $this->adminLink($unlinkedCoach, $other, []);
        $platform = $this->makePlan('trainee', ['created_by' => $this->journeyAdmin()->id]);
        $service = $this->servicePlan();

        $this->buy($trainee, $platform, $mine)->assertUnprocessable()->assertJsonValidationErrors('relationship_id');
        $this->buy($trainee, $service, null)->assertUnprocessable()->assertJsonValidationErrors('relationship_id');

        // Another trainee's relationship, a missing one and a coach I am not linked to are indistinguishable.
        $a = $this->buy($trainee, $service, $theirs, ['transaction_reference' => 'REF-A-0001']);
        $b = $this->buy($trainee, $service, 987654, ['transaction_reference' => 'REF-A-0001']);
        $a->assertUnprocessable();
        $this->assertSame($a->getContent(), $b->getContent());
        $this->assertSame(0, Payment::query()->count());

        $this->buy($trainee, $service, $mine)->assertCreated()
            ->assertJsonPath('data.service', 'workout')
            ->assertJsonPath('data.relationship_id', $mine)
            ->assertJsonPath('data.coach.id', $coach->id)
            ->assertJsonPath('data.coach.display_name', $coach->name)
            ->assertJsonPath('data.final_minor', 50000);

        // The payment holds server-side snapshots; the client cannot override the service.
        $this->assertSame('workout', Payment::query()->firstOrFail()->service->value);
        $this->buy($trainee, $service, $mine, ['service' => 'nutrition'])->assertUnprocessable();
    }

    public function test_a_coach_account_cannot_buy_a_service_plan_and_an_ended_relationship_is_rejected(): void
    {
        $trainee = $this->createTrainee();
        $coach = $this->createCoach();
        $relationship = $this->adminLink($coach, $trainee, []);
        $service = $this->servicePlan();

        $this->buy($coach, $service, $relationship)->assertUnprocessable()->assertJsonValidationErrors('plan_id');

        $this->as($this->journeyAdmin())->postJson("/api/v1/admin/relationships/{$relationship}/end")->assertOk();
        $this->buy($trainee, $service, $relationship)->assertUnprocessable()->assertJsonValidationErrors('relationship_id');
    }

    public function test_duplicate_open_payments_are_blocked_per_relationship_only(): void
    {
        $trainee = $this->createTrainee();
        $coachA = $this->createCoach();
        $coachB = $this->createCoach();
        $a = $this->adminLink($coachA, $trainee, []);
        $b = $this->adminLink($coachB, $trainee, []);
        $service = $this->servicePlan();
        $platform = $this->makePlan('trainee', ['created_by' => $this->journeyAdmin()->id]);

        $this->buy($trainee, $service, $a)->assertCreated();
        $this->buy($trainee, $service, $a)->assertUnprocessable();
        $this->buy($trainee, $service, $b)->assertCreated();
        $this->buy($trainee, $platform, null)->assertCreated();
        $this->buy($trainee, $platform, null)->assertUnprocessable();
        $this->assertSame(3, Payment::query()->count());
    }

    public function test_full_purchase_approve_redeem_grants_coach_access_and_never_a_subscription(): void
    {
        $trainee = $this->createTrainee();
        $coach = $this->createCoach();
        $otherCoach = $this->createCoach();
        $relationship = $this->adminLink($coach, $trainee, []);
        $this->adminLink($otherCoach, $trainee, []);
        $plan = $this->servicePlan('workout');

        $this->assertCoachWorkoutAccess($coach, $trainee, false);

        [$paymentId, $code, $approved] = $this->buyAndApprove($trainee, $plan, $relationship);
        $approved->assertJsonPath('data.subscription', null)
            ->assertJsonPath('data.payment.service', 'workout')
            ->assertJsonPath('data.receipt.service', 'workout')
            ->assertJsonPath('data.receipt.coach.display_name', $coach->name)
            ->assertJsonPath('data.receipt.lines.0.description', "Workout coaching — {$coach->name} — 1 months");
        $this->assertSame(0, ServiceEntitlement::query()->count(), 'Approval alone grants nothing; the trainee redeems the code.');
        $this->assertCoachWorkoutAccess($coach, $trainee, false);

        $this->redeem($trainee, $code)->assertCreated()
            ->assertJsonPath('data.service', 'workout')
            ->assertJsonPath('data.relationship_id', $relationship)
            ->assertJsonPath('data.source', 'activation_code')
            ->assertJsonPath('data.payment_id', $paymentId);

        $entitlement = ServiceEntitlement::query()->firstOrFail();
        $this->assertSame($paymentId, $entitlement->payment_id);
        $this->assertSame($plan->id, $entitlement->plan_id);
        $this->assertNull($entitlement->granted_by);
        $this->assertSame($entitlement->id, ActivationCode::query()->firstOrFail()->redeemed_relationship_service_id);
        $this->assertSame(0, Subscription::query()->where('user_id', $trainee->id)->count(), 'A service plan never creates a platform subscription.');

        $this->assertCoachWorkoutAccess($coach, $trainee, true);
        $this->assertCoachWorkoutAccess($otherCoach, $trainee, false);
        $this->assertTrue($entitlement->ends_at->equalTo($entitlement->starts_at->addMonthNoOverflow()));

        // The trainee sees source and payment on their own relationship; the coach does not see the payment.
        $this->as($trainee)->getJson("/api/v1/trainee/relationships/{$relationship}")->assertOk()
            ->assertJsonPath('data.services.0.source', 'activation_code')
            ->assertJsonPath('data.services.0.payment_id', $paymentId);
        $this->as($coach)->getJson("/api/v1/coach/trainees/{$trainee->id}")->assertOk();
        $this->as($trainee)->getJson("/api/v1/trainee/relationships/{$relationship}")->assertJsonMissingPath('data.services.0.grant_reason');
        $this->as($trainee)->getJson('/api/v1/receipts')->assertOk()->assertJsonPath('data.0.service', 'workout');
    }

    public function test_receipt_and_payment_views_show_service_and_coach_to_the_owner_and_admin(): void
    {
        $trainee = $this->createTrainee();
        $coach = $this->createCoach();
        $relationship = $this->adminLink($coach, $trainee, []);
        $plan = $this->servicePlan('nutrition');
        [$paymentId] = $this->buyAndApprove($trainee, $plan, $relationship);

        $this->as($trainee)->getJson("/api/v1/payments/{$paymentId}")->assertOk()
            ->assertJsonPath('data.service', 'nutrition')->assertJsonPath('data.coach.display_name', $coach->name);
        $receiptId = $this->getJson('/api/v1/receipts')->assertOk()->json('data.0.id');
        $this->getJson("/api/v1/receipts/{$receiptId}")->assertOk()
            ->assertJsonPath('data.service', 'nutrition')
            ->assertJsonPath('data.coach.display_name', $coach->name)
            ->assertJsonPath('data.lines.0.description', "Nutrition coaching — {$coach->name} — 1 months");
        $this->as($this->journeyAdmin())->getJson('/api/v1/admin/activation-codes')->assertOk()
            ->assertJsonPath('data.0.service', 'nutrition')->assertJsonPath('data.0.coach.id', $coach->id);
        $this->getJson('/api/v1/admin/payments?service=nutrition')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/admin/payments?service=workout')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_discount_applies_to_service_plans(): void
    {
        $trainee = $this->createTrainee();
        $coach = $this->createCoach();
        $relationship = $this->adminLink($coach, $trainee, []);
        $plan = $this->servicePlan();
        $discount = $this->createDiscount($this->journeyAdmin(), $trainee, ['amount_minor' => 10000]);

        $this->buy($trainee, $plan, $relationship, ['discount_id' => $discount->id, 'amount' => '400.00'])->assertCreated()
            ->assertJsonPath('data.discount_minor', 10000)->assertJsonPath('data.final_minor', 40000);
        $payment = Payment::query()->firstOrFail();
        $response = $this->as($this->journeyAdmin())->postJson("/api/v1/admin/payments/{$payment->id}/approve", ['amount' => '400.00'])->assertOk();

        $lines = $response->json('data.receipt.lines');
        $this->assertSame([50000, -10000], array_column($lines, 'amount_minor'));
        $this->assertNotNull($discount->fresh()->consumed_at);
    }

    public function test_stacking_starts_after_the_latest_entitlement_end(): void
    {
        $trainee = $this->createTrainee();
        $coach = $this->createCoach();
        $relationship = $this->adminLink($coach, $trainee, []);
        $plan = $this->servicePlan();

        [, $first] = $this->buyAndApprove($trainee, $plan, $relationship);
        $this->redeem($trainee, $first)->assertCreated();
        [, $second] = $this->buyAndApprove($trainee, $plan, $relationship);
        $this->redeem($trainee, $second)->assertCreated();

        $rows = ServiceEntitlement::query()->orderBy('id')->get();
        $this->assertCount(2, $rows);
        $this->assertTrue($rows[1]->starts_at->equalTo($rows[0]->ends_at), 'The second period starts when the first ends.');
        $this->assertTrue($rows[1]->ends_at->greaterThan($rows[0]->ends_at));
    }

    public function test_stacking_ignores_a_revoked_entitlement_and_other_services(): void
    {
        $trainee = $this->createTrainee();
        $coach = $this->createCoach();
        $relationship = $this->adminLink($coach, $trainee, []);
        $workout = $this->servicePlan('workout');
        $nutrition = $this->servicePlan('nutrition');

        [, $first] = $this->buyAndApprove($trainee, $workout, $relationship);
        $this->redeem($trainee, $first)->assertCreated();
        [, $other] = $this->buyAndApprove($trainee, $nutrition, $relationship);
        $this->redeem($trainee, $other)->assertCreated();

        $nutritionRow = ServiceEntitlement::query()->where('service', 'nutrition')->firstOrFail();
        $this->assertTrue($nutritionRow->starts_at->lessThanOrEqualTo(now()->addSecond()), 'A nutrition purchase does not stack on workout.');

        $firstRow = ServiceEntitlement::query()->where('service', 'workout')->firstOrFail();
        $this->as($this->journeyAdmin())->postJson("/api/v1/admin/relationship-services/{$firstRow->id}/revoke", ['reason' => 'Test revoke'])->assertOk();
        [, $second] = $this->buyAndApprove($trainee, $workout, $relationship);
        $this->redeem($trainee, $second)->assertCreated();

        $latest = ServiceEntitlement::query()->where('service', 'workout')->orderByDesc('id')->firstOrFail();
        $this->assertTrue($latest->starts_at->lessThanOrEqualTo(now()->addSecond()), 'A revoked period is not a stack target.');
    }

    public function test_approval_is_refused_when_the_stack_target_is_open_ended(): void
    {
        $trainee = $this->createTrainee();
        $coach = $this->createCoach();
        $relationship = $this->adminLink($coach, $trainee, []);
        $plan = $this->servicePlan();

        $paymentId = $this->buy($trainee, $plan, $relationship)->assertCreated()->json('data.id');
        $this->as($this->journeyAdmin())->postJson("/api/v1/admin/relationships/{$relationship}/services", ['service' => 'workout', 'reason' => 'Goodwill'])->assertCreated();
        $this->as($this->journeyAdmin())->postJson("/api/v1/admin/payments/{$paymentId}/approve", ['amount' => '500.00'])
            ->assertStatus(409);

        $payment = Payment::query()->findOrFail($paymentId);
        $this->assertSame('submitted', $payment->status->value);
        $this->assertSame(0, ActivationCode::query()->count());
        $this->assertNull($payment->receipt);
        $this->assertDatabaseCount('receipts', 0);
    }

    public function test_approval_succeeds_after_the_open_ended_grant_is_revoked(): void
    {
        $trainee = $this->createTrainee();
        $coach = $this->createCoach();
        $relationship = $this->adminLink($coach, $trainee, []);
        $plan = $this->servicePlan();

        $paymentId = $this->buy($trainee, $plan, $relationship)->assertCreated()->json('data.id');
        $this->as($this->journeyAdmin())->postJson("/api/v1/admin/relationships/{$relationship}/services", ['service' => 'workout', 'reason' => 'Goodwill'])->assertCreated();
        $grant = ServiceEntitlement::query()->firstOrFail();
        $this->as($this->journeyAdmin())->postJson("/api/v1/admin/relationship-services/{$grant->id}/revoke", ['reason' => 'Replace with paid'])->assertOk();
        $this->postJson("/api/v1/admin/payments/{$paymentId}/approve", ['amount' => '500.00'])->assertOk();
    }

    public function test_relationship_ended_before_approval_blocks_approval_and_the_payment_stays_submitted(): void
    {
        $trainee = $this->createTrainee();
        $coach = $this->createCoach();
        $relationship = $this->adminLink($coach, $trainee, []);
        $plan = $this->servicePlan();

        $paymentId = $this->buy($trainee, $plan, $relationship)->assertCreated()->json('data.id');
        $this->as($this->journeyAdmin())->postJson("/api/v1/admin/relationships/{$relationship}/end")->assertOk();

        $this->postJson("/api/v1/admin/payments/{$paymentId}/approve", ['amount' => '500.00'])->assertStatus(409);
        $this->assertSame('submitted', Payment::query()->findOrFail($paymentId)->status->value);
        $this->assertDatabaseCount('receipts', 0);
        $this->assertDatabaseCount('activation_codes', 0);
        $this->assertDatabaseCount('receipt_counters', 0);
        // Rejecting still works and frees the slot.
        $this->postJson("/api/v1/admin/payments/{$paymentId}/reject", ['reason' => 'Relationship ended'])->assertOk();
    }

    public function test_redeem_fails_generically_when_the_relationship_ended_and_the_code_stays_unredeemed(): void
    {
        $trainee = $this->createTrainee();
        $coach = $this->createCoach();
        $relationship = $this->adminLink($coach, $trainee, []);
        $plan = $this->servicePlan();

        [, $code] = $this->buyAndApprove($trainee, $plan, $relationship);
        $this->as($this->journeyAdmin())->postJson("/api/v1/admin/relationships/{$relationship}/end")->assertOk();

        $response = $this->redeem($trainee, $code)->assertStatus(422);
        $this->assertSame(ActivationCodeService::INVALID_MESSAGE, $response->json('errors.code.0'));
        $this->assertNull(ActivationCode::query()->firstOrFail()->redeemed_at);
        $this->assertSame(0, ServiceEntitlement::query()->count());
        $this->assertSame(0, Subscription::query()->count());

        $unknown = $this->redeem($trainee, 'OMR-0000-0000-0000-0000-0000-0000-00');
        $this->assertSame($unknown->getContent(), $response->getContent());
    }

    public function test_redeem_race_one_entitlement_and_generic_errors_for_everyone_else(): void
    {
        $trainee = $this->createTrainee();
        $other = $this->createTrainee();
        $coach = $this->createCoach();
        $relationship = $this->adminLink($coach, $trainee, []);
        $plan = $this->servicePlan();

        [, $code] = $this->buyAndApprove($trainee, $plan, $relationship);

        $failures = [
            $this->redeem($other, $code),
            $this->redeem($coach, $code),
        ];
        $this->redeem($trainee, $code)->assertCreated();
        $failures[] = $this->redeem($trainee, $code);
        $failures[] = $this->redeem($other, $code);

        foreach ($failures as $response) {
            $response->assertStatus(422);
            $this->assertSame(ActivationCodeService::INVALID_MESSAGE, $response->json('errors.code.0'));
        }
        $this->assertCount(1, array_unique(array_map(fn ($r) => $r->getContent(), $failures)));
        $this->assertSame(1, ServiceEntitlement::query()->count());
    }

    public function test_redeem_fails_generically_when_an_open_ended_grant_appeared_after_approval(): void
    {
        $trainee = $this->createTrainee();
        $coach = $this->createCoach();
        $relationship = $this->adminLink($coach, $trainee, []);
        $plan = $this->servicePlan();

        [, $code] = $this->buyAndApprove($trainee, $plan, $relationship);
        $this->as($this->journeyAdmin())->postJson("/api/v1/admin/relationships/{$relationship}/services", ['service' => 'workout', 'reason' => 'Goodwill'])->assertCreated();

        $this->redeem($trainee, $code)->assertStatus(422);
        $this->assertNull(ActivationCode::query()->firstOrFail()->redeemed_at);
    }

    public function test_a_service_plan_cannot_become_a_platform_subscription_and_a_platform_plan_never_an_entitlement(): void
    {
        $trainee = $this->createTrainee();
        $coach = $this->createCoach();
        $relationship = $this->adminLink($coach, $trainee, []);
        $service = $this->servicePlan();
        $platform = $this->makePlan('trainee', ['created_by' => $this->journeyAdmin()->id]);

        // Admin grant of a service plan as a subscription is refused.
        $this->as($this->journeyAdmin())->postJson("/api/v1/admin/users/{$trainee->id}/subscriptions", ['plan_id' => $service->id, 'reason' => 'Trying it'])
            ->assertUnprocessable()->assertJsonValidationErrors('plan_id');
        $this->assertSame(0, Subscription::query()->count());

        // A platform purchase redeems into a subscription and never an entitlement.
        $code = $this->submitAndApprove($this->journeyAdmin(), $trainee, $platform)->assertOk()->json('data.activation_code.code');
        $this->redeem($trainee, $code)->assertCreated();
        $this->assertSame(1, Subscription::query()->where('user_id', $trainee->id)->count());
        $this->assertSame(0, ServiceEntitlement::query()->count());
        $this->assertNull(ActivationCode::query()->firstOrFail()->redeemed_relationship_service_id);

        // A service redemption never adds a subscription.
        [, $serviceCode] = $this->buyAndApprove($trainee, $service, $relationship);
        $this->redeem($trainee, $serviceCode)->assertCreated();
        $this->assertSame(1, Subscription::query()->where('user_id', $trainee->id)->count());
        $this->assertSame(1, ServiceEntitlement::query()->count());
    }

    public function test_voiding_the_receipt_does_not_revoke_the_entitlement_and_admin_revoke_is_separate(): void
    {
        $trainee = $this->createTrainee();
        $coach = $this->createCoach();
        $relationship = $this->adminLink($coach, $trainee, []);
        $plan = $this->servicePlan();

        [, $code, $approved] = $this->buyAndApprove($trainee, $plan, $relationship);
        $this->redeem($trainee, $code)->assertCreated();
        $receiptId = $approved->json('data.receipt.id');

        $this->as($this->journeyAdmin())->postJson("/api/v1/admin/receipts/{$receiptId}/void", ['reason' => 'Issued in error'])->assertOk();
        $entitlement = ServiceEntitlement::query()->firstOrFail();
        $this->assertNull($entitlement->revoked_at);
        $this->assertCoachWorkoutAccess($coach, $trainee, true);

        $this->as($this->journeyAdmin())->postJson("/api/v1/admin/relationship-services/{$entitlement->id}/revoke", ['reason' => 'Refunded off-platform'])->assertOk();
        $this->assertNotNull($entitlement->fresh()->revoked_at);
        $this->assertCoachWorkoutAccess($coach, $trainee, false);
    }

    public function test_expired_period_stops_access_and_a_new_purchase_starts_now(): void
    {
        $trainee = $this->createTrainee();
        $coach = $this->createCoach();
        $relationship = $this->adminLink($coach, $trainee, []);
        $plan = $this->servicePlan();

        [, $first] = $this->buyAndApprove($trainee, $plan, $relationship);
        $this->redeem($trainee, $first)->assertCreated();
        $this->travelTo(CarbonImmutable::now()->addMonths(2));
        $this->assertCoachWorkoutAccess($coach, $trainee, false);

        $now = CarbonImmutable::now();
        [, $second] = $this->buyAndApprove($trainee, $plan, $relationship);
        $this->redeem($trainee, $second)->assertCreated();
        $latest = ServiceEntitlement::query()->orderByDesc('id')->firstOrFail();
        $this->assertTrue($latest->starts_at->betweenIncluded($now->subSeconds(5), $now->addSeconds(5)));
    }

    public function test_web_admin_pages_show_service_and_coach(): void
    {
        $trainee = $this->createTrainee();
        $coach = $this->createCoach(['name' => "Johnpaul O'Keefe"]); // an apostrophe: output is HTML-escaped (was a flaky random-name failure)
        $relationship = $this->adminLink($coach, $trainee, []);
        $plan = $this->servicePlan();
        [$paymentId] = $this->buyAndApprove($trainee, $plan, $relationship);

        $admin = $this->journeyAdmin();
        $this->actingAs($admin)->get('/admin/payments')->assertOk()->assertSee('Workout — '.e($coach->name), false);
        $this->actingAs($admin)->get("/admin/payments/{$paymentId}")->assertOk()->assertSee('Workout coaching — '.e($coach->name), false);
        $this->actingAs($admin)->get('/admin/receipts')->assertOk()->assertSee('Workout — '.e($coach->name), false);
        $this->actingAs($admin)->get('/admin/activation-codes')->assertOk()->assertSee('Workout — '.e($coach->name), false);
        $this->actingAs($admin)->get('/admin/subscription-plans/create')->assertOk()->assertSee('name="service"', false);
        $this->actingAs($admin)->get('/admin/subscription-plans')->assertOk()->assertSee('Workout coaching', false);
    }

    public function test_coach_deactivated_or_demoted_before_approval_blocks_approval(): void
    {
        $trainee = $this->createTrainee();
        $coach = $this->createCoach();
        $demoted = $this->createCoach();
        $relationship = $this->adminLink($coach, $trainee, []);
        $demotedLink = $this->adminLink($demoted, $trainee, []);
        $plan = $this->servicePlan();

        $first = $this->buy($trainee, $plan, $relationship)->assertCreated()->json('data.id');
        $second = $this->buy($trainee, $plan, $demotedLink)->assertCreated()->json('data.id');
        $coach->forceFill(['is_active' => false])->save();
        $demoted->roles()->detach();

        $this->as($this->journeyAdmin())->postJson("/api/v1/admin/payments/{$first}/approve", ['amount' => '500.00'])->assertStatus(409);
        $this->postJson("/api/v1/admin/payments/{$second}/approve", ['amount' => '500.00'])->assertStatus(409);
        $this->assertSame(2, Payment::query()->where('status', 'submitted')->count());
        $this->assertDatabaseCount('activation_codes', 0);
    }

    public function test_coach_deactivated_or_demoted_after_approval_gives_the_generic_redeem_error(): void
    {
        $trainee = $this->createTrainee();
        $coach = $this->createCoach();
        $demoted = $this->createCoach();
        $a = $this->adminLink($coach, $trainee, []);
        $b = $this->adminLink($demoted, $trainee, []);
        $plan = $this->servicePlan();
        $other = $this->servicePlan('nutrition');

        [, $codeA] = $this->buyAndApprove($trainee, $plan, $a);
        [, $codeB] = $this->buyAndApprove($trainee, $other, $b);
        $coach->forceFill(['is_active' => false])->save();
        $demoted->roles()->detach();

        $unknown = $this->redeem($trainee, 'OMR-0000-0000-0000-0000-0000-0000-00')->assertStatus(422);
        foreach ([$codeA, $codeB] as $code) {
            $this->assertSame($unknown->getContent(), $this->redeem($trainee, $code)->assertStatus(422)->getContent());
        }
        $this->assertSame(0, ActivationCode::query()->whereNotNull('redeemed_at')->count());
        $this->assertSame(0, ServiceEntitlement::query()->count());
    }

    public function test_submit_is_refused_when_an_open_ended_entitlement_already_exists(): void
    {
        $trainee = $this->createTrainee();
        $coach = $this->createCoach();
        $relationship = $this->adminLink($coach, $trainee, ['workout']);

        $this->buy($trainee, $this->servicePlan('workout'), $relationship)->assertUnprocessable()->assertJsonValidationErrors('plan_id');
        $this->buy($trainee, $this->servicePlan('nutrition'), $relationship)->assertCreated();
        $this->assertSame(1, Payment::query()->count());
    }

    public function test_an_inconsistent_service_payment_redeems_to_the_generic_422_not_a_500(): void
    {
        $trainee = $this->createTrainee();
        $coach = $this->createCoach();
        $relationship = $this->adminLink($coach, $trainee, []);
        [$paymentId, $code] = $this->buyAndApprove($trainee, $this->servicePlan(), $relationship);

        DB::table('payments')->where('id', $paymentId)->update(['service' => null]);

        $response = $this->redeem($trainee, $code)->assertStatus(422);
        $this->assertSame(ActivationCodeService::INVALID_MESSAGE, $response->json('errors.code.0'));
        $this->assertNull(ActivationCode::query()->firstOrFail()->redeemed_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'activation_code.redeem_failed']);
    }

    public function test_unredeemable_service_codes_are_reported_read_only(): void
    {
        $trainee = $this->createTrainee();
        $coach = $this->createCoach();
        $relationship = $this->adminLink($coach, $trainee, []);
        [$paymentId] = $this->buyAndApprove($trainee, $this->servicePlan(), $relationship);

        $this->artisan('payments:unredeemable-service-codes')->expectsOutputToContain('No unredeemable service codes.')->assertSuccessful();
        $this->actingAs($this->journeyAdmin())->get('/admin/payments?unredeemable=1')->assertOk()->assertDontSee("/admin/payments/{$paymentId}", false);

        $this->as($this->journeyAdmin())->postJson("/api/v1/admin/relationships/{$relationship}/end")->assertOk();

        $this->artisan('payments:unredeemable-service-codes')->expectsOutputToContain('need manual remediation')->assertSuccessful();
        $this->actingAs($this->journeyAdmin())->get('/admin/payments?unredeemable=1')->assertOk()->assertSee("/admin/payments/{$paymentId}", false);
        $this->assertNull(ActivationCode::query()->firstOrFail()->revoked_at, 'The report changes nothing.');
        $this->assertSame('approved', Payment::query()->findOrFail($paymentId)->status->value);
    }

    public function test_receipt_line_strips_control_characters_from_the_coach_name(): void
    {
        $trainee = $this->createTrainee();
        $coach = $this->createCoach();
        $coach->coachProfile->forceFill(['display_name' => "Coach\n\tNew\x00   Name"])->save();
        $relationship = $this->adminLink($coach, $trainee, []);

        [, , $approved] = $this->buyAndApprove($trainee, $this->servicePlan(), $relationship);
        $approved->assertJsonPath('data.receipt.lines.0.description', 'Workout coaching — Coach New Name — 1 months');
    }

    public function test_a_replaced_service_code_fails_generically_and_the_reissued_one_redeems_exactly_once(): void
    {
        $trainee = $this->createTrainee();
        $coach = $this->createCoach();
        $relationship = $this->adminLink($coach, $trainee, []);
        [, $old] = $this->buyAndApprove($trainee, $this->servicePlan(), $relationship);
        $codeId = ActivationCode::query()->firstOrFail()->id;

        $reissued = $this->as($this->journeyAdmin())->postJson("/api/v1/admin/activation-codes/{$codeId}/reissue", ['reason' => 'Lost'])->assertSuccessful();
        $new = $reissued->json('data.code') ?? $reissued->json('data.activation_code.code');
        $this->assertNotEmpty($new);

        $stale = $this->redeem($trainee, $old)->assertStatus(422);
        $this->assertSame(ActivationCodeService::INVALID_MESSAGE, $stale->json('errors.code.0'));
        $this->redeem($trainee, $new)->assertCreated();
        $this->redeem($trainee, $new)->assertStatus(422);
        $this->redeem($trainee, $old)->assertStatus(422);
        $this->assertSame(1, ServiceEntitlement::query()->count());
    }

    public function test_double_approve_is_a_409_and_issues_no_second_code(): void
    {
        $trainee = $this->createTrainee();
        $coach = $this->createCoach();
        $relationship = $this->adminLink($coach, $trainee, []);
        [$paymentId] = $this->buyAndApprove($trainee, $this->servicePlan(), $relationship);

        $this->as($this->journeyAdmin())->postJson("/api/v1/admin/payments/{$paymentId}/approve", ['amount' => '500.00'])->assertStatus(409);
        $this->assertSame(1, ActivationCode::query()->count());
        $this->assertDatabaseCount('receipts', 1);
    }

    public function test_entitlement_resource_hides_payment_and_reasons_from_coaches_and_other_trainees(): void
    {
        $trainee = $this->createTrainee();
        $coach = $this->createCoach();
        $stranger = $this->createTrainee();
        $relationship = $this->adminLink($coach, $trainee, []);
        [$paymentId, $code] = $this->buyAndApprove($trainee, $this->servicePlan(), $relationship);
        $this->redeem($trainee, $code)->assertCreated();
        $entitlement = ServiceEntitlement::query()->firstOrFail();
        $entitlement->forceFill(['revoked_at' => now(), 'revoked_by' => $this->journeyAdmin()->id, 'revoke_reason' => 'Secret reason', 'grant_reason' => 'Secret grant'])->save();

        $resolve = function (User $viewer) use ($entitlement) {
            $request = Request::create('/');
            $request->setUserResolver(fn () => $viewer);

            return (new ServiceEntitlementResource(ServiceEntitlement::query()->with('payment:id,user_id')->findOrFail($entitlement->id)))->resolve($request);
        };

        foreach ([$coach, $stranger] as $viewer) {
            $data = $resolve($viewer);
            foreach (['payment_id', 'grant_reason', 'revoke_reason', 'revoked_by', 'granted_by'] as $key) {
                $this->assertArrayNotHasKey($key, $data);
            }
        }
        $this->assertSame($paymentId, $resolve($trainee)['payment_id']);
        $this->assertArrayNotHasKey('revoke_reason', $resolve($trainee));
        $this->assertSame('Secret reason', $resolve($this->journeyAdmin())['revoke_reason']);
    }

    public function test_service_plans_404_is_identical_for_ended_unlinked_and_unknown_coaches(): void
    {
        $trainee = $this->createTrainee();
        $ended = $this->createCoach();
        $unlinked = $this->createCoach();
        $link = $this->adminLink($ended, $trainee, []);
        $this->as($this->journeyAdmin())->postJson("/api/v1/admin/relationships/{$link}/end")->assertOk();

        $this->as($trainee);
        $a = $this->getJson("/api/v1/trainee/coaches/{$ended->id}/service-plans")->assertNotFound();
        $b = $this->getJson("/api/v1/trainee/coaches/{$unlinked->id}/service-plans")->assertNotFound();
        $c = $this->getJson('/api/v1/trainee/coaches/987654/service-plans')->assertNotFound();
        $this->assertSame($a->getContent(), $b->getContent());
        $this->assertSame($a->getContent(), $c->getContent());
    }

    public function test_a_plan_scoped_discount_for_plan_a_is_rejected_on_service_plan_b(): void
    {
        $trainee = $this->createTrainee();
        $coach = $this->createCoach();
        $relationship = $this->adminLink($coach, $trainee, []);
        $planA = $this->servicePlan('workout');
        $planB = $this->servicePlan('nutrition');
        $discount = $this->createDiscount($this->journeyAdmin(), $trainee, ['plan_id' => $planA->id]);

        $this->buy($trainee, $planB, $relationship, ['discount_id' => $discount->id])->assertUnprocessable();
        $this->assertSame(0, Payment::query()->count());
        $this->buy($trainee, $planA, $relationship, ['discount_id' => $discount->id, 'amount' => '400.00'])->assertCreated();
    }
}
