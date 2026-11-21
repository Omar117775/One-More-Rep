<?php

namespace App\Services\Subscriptions;

use App\Exceptions\SubscriptionFeatureRequiredException;
use App\Models\User;
use App\Models\WorkoutProgram;

/**
 * Service-level `workout` feature check for writes whose requirement depends on data, not on the route
 * (docs/architecture/PLAN_CODES.md decision 7): logging on a trainee-OWNED program and standalone cardio need the
 * feature; logging on a coach-assigned program needs only an active subscription.
 */
class WorkoutFeatureGate
{
    public function __construct(private readonly SubscriptionService $subscriptions) {}

    public function assert(User $trainee): void
    {
        if (! $this->subscriptions->hasFeature($trainee, 'workout')) {
            throw new SubscriptionFeatureRequiredException('workout');
        }
    }

    public function assertForProgram(User $trainee, ?WorkoutProgram $program): void
    {
        if ($program?->owner_type === WorkoutProgram::OWNER_TRAINEE) {
            $this->assert($trainee);
        }
    }
}
