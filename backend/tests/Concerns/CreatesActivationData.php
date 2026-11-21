<?php

namespace Tests\Concerns;

use App\Enums\Enums\CoachService;
use App\Models\CoachTraineeRelationship;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

/** Helpers for the activation gate, admin-issued code and coach price tests. Requires CreatesUsers + CreatesTrainingData. */
trait CreatesActivationData
{
    /** A verified trainee that has NOT passed the activation gate (no automatic subscription). */
    protected function unactivatedTrainee(array $attributes = []): User
    {
        return $this->createTrainee($attributes + ['activated_at' => null, 'activation_source' => null]);
    }

    protected function servicePlan(string $service = 'workout', array $overrides = []): SubscriptionPlan
    {
        $plan = $this->makePlan('trainee', array_merge(['price_minor' => 50000], $overrides));
        $plan->service = CoachService::from($service);
        $plan->save();

        return $plan;
    }

    protected function liveRelationship(User $coach, User $trainee): CoachTraineeRelationship
    {
        return $this->linkCoach($coach, $trainee, 'active', 'primary', []);
    }

    /** @param list<array<string, mixed>> $items */
    protected function issueAdminCode(User $admin, User $trainee, array $items, array $extra = [])
    {
        Sanctum::actingAs($admin);

        return $this->postJson('/api/v1/admin/activation-codes', array_merge([
            'user_id' => $trainee->id,
            'items' => $items,
            'expires_in_days' => 14,
            'note' => 'Verified by the administrator',
        ], $extra));
    }

    protected function redeemCode(User $user, string $code)
    {
        Sanctum::actingAs($user);

        return $this->postJson('/api/v1/activation-codes/redeem', ['code' => $code]);
    }
}
