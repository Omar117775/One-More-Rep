<?php

namespace App\Services\Subscriptions;

use App\Enums\Enums\SubscriptionAccountType;
use App\Models\CoachPlanPrice;
use App\Models\SubscriptionPlan;
use Illuminate\Support\Collection;

/**
 * The single source of the price a trainee pays for a coach service plan (owner decision I).
 *
 *  1. The plan must be an active trainee service plan, otherwise it is not purchasable at all.
 *  2. An active coach override sets the price; an override with is_available = false makes the plan unbuyable
 *     for that coach.
 *  3. Otherwise the plan's own price applies.
 *
 * The client never supplies a price: payments and activation-code items snapshot the resolved value. The currency
 * is always the plan's. Platform plans (service IS NULL) have no coach price and resolve to their own price.
 */
class PlanPriceResolver
{
    /** @return array{price_minor: int, is_available: bool, source: string, currency: string} source is 'plan' or 'coach_override' */
    public function resolve(SubscriptionPlan $plan, ?int $coachId): array
    {
        $purchasable = $this->purchasable($plan);

        if ($coachId === null || ! $plan->isServicePlan()) {
            return $this->result($plan->price_minor, $purchasable, 'plan', $plan);
        }

        $override = CoachPlanPrice::query()->active()->where('plan_id', $plan->id)->where('coach_id', $coachId)->first();

        return $override === null
            ? $this->result($plan->price_minor, $purchasable, 'plan', $plan)
            : $this->result($override->price_minor, $purchasable && $override->is_available, 'coach_override', $plan);
    }

    /**
     * One query for many plans of one coach (the service-plan listing).
     *
     * @param  iterable<SubscriptionPlan>  $plans
     * @return Collection<int, array{price_minor: int, is_available: bool, source: string, currency: string}> keyed by plan id
     */
    public function resolveMany(iterable $plans, ?int $coachId): Collection
    {
        $plans = collect($plans);
        $overrides = $coachId === null
            ? collect()
            : CoachPlanPrice::query()->active()->where('coach_id', $coachId)->whereIn('plan_id', $plans->pluck('id'))->get()->keyBy('plan_id');

        return $plans->mapWithKeys(function (SubscriptionPlan $plan) use ($overrides): array {
            $purchasable = $this->purchasable($plan);
            $override = $plan->isServicePlan() ? $overrides->get($plan->id) : null;

            return [$plan->id => $override === null
                ? $this->result($plan->price_minor, $purchasable, 'plan', $plan)
                : $this->result($override->price_minor, $purchasable && $override->is_available, 'coach_override', $plan)];
        });
    }

    /** Active; a service plan is additionally always a trainee plan. */
    private function purchasable(SubscriptionPlan $plan): bool
    {
        return $plan->is_active && (! $plan->isServicePlan() || $plan->account_type === SubscriptionAccountType::TRAINEE);
    }

    /** @return array{price_minor: int, is_available: bool, source: string, currency: string} */
    private function result(int $price, bool $available, string $source, SubscriptionPlan $plan): array
    {
        return ['price_minor' => $price, 'is_available' => $available, 'source' => $source, 'currency' => $plan->currency];
    }
}
