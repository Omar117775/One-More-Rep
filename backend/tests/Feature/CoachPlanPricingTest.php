<?php

namespace Tests\Feature;

use App\Enums\Enums\DiscountType;
use App\Models\CoachPlanPrice;
use App\Models\Payment;
use App\Services\Subscriptions\PlanPriceResolver;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesActivationData;
use Tests\Concerns\CreatesPayments;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;

/** Owner decision I: coach-specific prices for service plans. */
class CoachPlanPricingTest extends FeatureTestCase
{
    use CreatesActivationData;
    use CreatesPayments;
    use CreatesTrainingData;
    use CreatesUsers;

    protected bool $autoSubscribe = false;

    private function setPrice($admin, $plan, $coach, int $minor, bool $available = true)
    {
        Sanctum::actingAs($admin);

        return $this->postJson('/api/v1/admin/coach-plan-prices', [
            'plan_id' => $plan->id, 'coach_id' => $coach->id, 'price_minor' => $minor, 'is_available' => $available, 'reason' => 'Negotiated rate',
        ]);
    }

    public function test_resolver_uses_the_override_else_the_plan_price_and_respects_availability(): void
    {
        $admin = $this->createSuperAdmin();
        $coachA = $this->createCoach();
        $coachB = $this->createCoach();
        $plan = $this->servicePlan('workout', ['price_minor' => 50000]);
        $resolver = app(PlanPriceResolver::class);

        $this->assertSame(['price_minor' => 50000, 'is_available' => true, 'source' => 'plan', 'currency' => 'EGP'], $resolver->resolve($plan, $coachA->id));

        $this->setPrice($admin, $plan, $coachA, 30000)->assertCreated();
        $this->assertSame(30000, $resolver->resolve($plan, $coachA->id)['price_minor']);
        $this->assertSame('coach_override', $resolver->resolve($plan, $coachA->id)['source']);
        // Another coach is untouched.
        $this->assertSame(50000, $resolver->resolve($plan, $coachB->id)['price_minor']);

        $this->setPrice($admin, $plan, $coachA, 0, false)->assertCreated();
        $this->assertFalse($resolver->resolve($plan, $coachA->id)['is_available']);
        $this->assertSame(0, $resolver->resolve($plan, $coachA->id)['price_minor']);

        $plan->is_active = false;
        $plan->save();
        $this->assertFalse($resolver->resolve($plan, $coachB->id)['is_available']);
    }

    public function test_admin_prices_are_append_only(): void
    {
        $admin = $this->createSuperAdmin();
        $coach = $this->createCoach();
        $plan = $this->servicePlan();

        $first = $this->setPrice($admin, $plan, $coach, 30000)->assertCreated()->json('data.id');
        $second = $this->setPrice($admin, $plan, $coach, 35000)->assertCreated()->json('data.id');

        $this->assertSame(2, CoachPlanPrice::query()->count());
        $this->assertNotNull(CoachPlanPrice::query()->findOrFail($first)->deactivated_at);
        $this->assertNull(CoachPlanPrice::query()->findOrFail($second)->deactivated_at);
        $this->assertSame(30000, CoachPlanPrice::query()->findOrFail($first)->price_minor, 'history keeps the old price');

        $this->getJson('/api/v1/admin/coach-plan-prices?active=1')->assertOk()->assertJsonCount(1, 'data');
        $this->postJson("/api/v1/admin/coach-plan-prices/{$second}/deactivate", ['reason' => 'back to list price'])->assertOk()->assertJsonPath('data.is_active', false);
        $this->postJson("/api/v1/admin/coach-plan-prices/{$second}/deactivate", [])->assertStatus(422);
        $this->assertSame(50000, app(PlanPriceResolver::class)->resolve($plan, $coach->id)['price_minor']);

        // No update or delete endpoint exists; the model refuses edits of price fields.
        $this->putJson("/api/v1/admin/coach-plan-prices/{$second}", ['price_minor' => 1])->assertStatus(404);
        $row = CoachPlanPrice::query()->findOrFail($second);
        $this->expectException(\LogicException::class);
        $row->forceFill(['price_minor' => 1])->save();
    }

    public function test_admin_validation_and_authorization(): void
    {
        $admin = $this->createSuperAdmin();
        $coach = $this->createCoach();
        $trainee = $this->createTrainee();
        $service = $this->servicePlan();
        $platform = $this->makePlan('trainee');

        $this->setPrice($admin, $platform, $coach, 1000)->assertStatus(422);
        $this->setPrice($admin, $service, $trainee, 1000)->assertStatus(422);
        $this->setPrice($admin, $service, $coach, -1)->assertStatus(422);
        Sanctum::actingAs($admin);
        $this->postJson('/api/v1/admin/coach-plan-prices', ['plan_id' => $service->id, 'coach_id' => $coach->id, 'price_minor' => 100, 'currency' => 'USD'])->assertStatus(422);

        Sanctum::actingAs($coach);
        $this->getJson('/api/v1/admin/coach-plan-prices')->assertStatus(403);
        $this->postJson('/api/v1/admin/coach-plan-prices', ['plan_id' => $service->id, 'coach_id' => $coach->id, 'price_minor' => 1])->assertStatus(403);
    }

    public function test_service_plan_listing_shows_the_effective_price_per_coach_without_leaking_other_coaches(): void
    {
        $admin = $this->createSuperAdmin();
        $trainee = $this->createTrainee();
        $coachA = $this->createCoach();
        $coachB = $this->createCoach();
        $this->liveRelationship($coachA, $trainee);
        $this->liveRelationship($coachB, $trainee);
        $plan = $this->servicePlan('workout', ['price_minor' => 50000]);
        $this->setPrice($admin, $plan, $coachA, 30000)->assertCreated();
        $this->setPrice($admin, $plan, $coachB, 90000, false)->assertCreated();

        Sanctum::actingAs($trainee);
        $a = $this->getJson("/api/v1/trainee/coaches/{$coachA->id}/service-plans")->assertOk()
            ->assertJsonPath('data.0.price_minor', 50000)
            ->assertJsonPath('data.0.effective_price_minor', 30000)
            ->assertJsonPath('data.0.is_available', true)
            ->assertJsonPath('data.0.price_source', 'coach_override');
        $b = $this->getJson("/api/v1/trainee/coaches/{$coachB->id}/service-plans")->assertOk()
            ->assertJsonPath('data.0.effective_price_minor', 90000)
            ->assertJsonPath('data.0.is_available', false);

        $this->assertStringNotContainsString('90000', $a->getContent(), 'coach B price must not leak into coach A listing');
        $this->assertStringNotContainsString('30000', $b->getContent());
    }

    public function test_payment_snapshots_the_effective_price_and_ignores_client_prices(): void
    {
        $admin = $this->createSuperAdmin();
        $trainee = $this->createTrainee();
        $coach = $this->createCoach();
        $relationship = $this->liveRelationship($coach, $trainee);
        $plan = $this->servicePlan('workout', ['price_minor' => 50000]);
        $this->setPrice($admin, $plan, $coach, 30000)->assertCreated();

        $response = $this->submitPayment($trainee, $plan, ['relationship_id' => $relationship->id, 'amount' => '300.00'])->assertCreated();
        $response->assertJsonPath('data.price_minor', 30000)->assertJsonPath('data.final_minor', 30000);

        // A later price change never rewrites the snapshot.
        $this->setPrice($admin, $plan, $coach, 99000)->assertCreated();
        $this->assertSame(30000, Payment::query()->firstOrFail()->price_minor);

        $this->submitPayment($trainee, $plan, ['relationship_id' => $relationship->id, 'price_minor' => 1])->assertStatus(422);
    }

    public function test_unavailable_override_blocks_payment_and_code_issue(): void
    {
        $admin = $this->createSuperAdmin();
        $trainee = $this->createTrainee();
        $coach = $this->createCoach();
        $relationship = $this->liveRelationship($coach, $trainee);
        $plan = $this->servicePlan('workout');
        $this->setPrice($admin, $plan, $coach, 30000, false)->assertCreated();

        $this->submitPayment($trainee, $plan, ['relationship_id' => $relationship->id])->assertStatus(422)->assertJsonValidationErrors('plan_id');
        $this->issueAdminCode($admin, $trainee, [['type' => 'service', 'plan_id' => $plan->id, 'relationship_id' => $relationship->id]])->assertStatus(422);
    }

    public function test_discount_applies_to_the_effective_price(): void
    {
        $admin = $this->createSuperAdmin();
        $coach = $this->createCoach();
        $plan = $this->servicePlan('workout', ['price_minor' => 50000]);
        $this->setPrice($admin, $plan, $coach, 30000)->assertCreated();

        $percentTrainee = $this->createTrainee();
        $rel = $this->liveRelationship($coach, $percentTrainee);
        $percent = $this->createDiscount($admin, $percentTrainee, ['type' => DiscountType::PERCENT, 'percent_bp' => 1000]);
        $this->submitPayment($percentTrainee, $plan, ['relationship_id' => $rel->id, 'discount_id' => $percent->id, 'amount' => '270.00'])->assertCreated()
            ->assertJsonPath('data.price_minor', 30000)->assertJsonPath('data.discount_minor', 3000)->assertJsonPath('data.final_minor', 27000);

        $fixedTrainee = $this->createTrainee();
        $rel2 = $this->liveRelationship($coach, $fixedTrainee);
        $fixed = $this->createDiscount($admin, $fixedTrainee, ['amount_minor' => 40000]);
        // A fixed discount larger than the effective price leaves nothing to pay (floored at zero).
        $this->submitPayment($fixedTrainee, $plan, ['relationship_id' => $rel2->id, 'discount_id' => $fixed->id])->assertCreated()
            ->assertJsonPath('data.price_minor', 30000)->assertJsonPath('data.final_minor', 0);
    }

    public function test_code_item_snapshots_the_coach_price(): void
    {
        $admin = $this->createSuperAdmin();
        $trainee = $this->unactivatedTrainee();
        $coach = $this->createCoach();
        $relationship = $this->liveRelationship($coach, $trainee);
        $plan = $this->servicePlan('workout', ['price_minor' => 50000]);
        $this->setPrice($admin, $plan, $coach, 30000)->assertCreated();

        $this->issueAdminCode($admin, $trainee, [['type' => 'service', 'plan_id' => $plan->id, 'relationship_id' => $relationship->id]])
            ->assertCreated()->assertJsonPath('data.items.0.price_minor', 30000);
    }
}
