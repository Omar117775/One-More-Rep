<?php

namespace App\Services\Subscriptions;

use App\Enums\Enums\CoachService;
use App\Enums\Enums\SubscriptionAccountType;
use App\Models\CoachTraineeRelationship;
use App\Models\SubscriptionPlan;

/**
 * Which coach services a trainee can currently buy: those with at least one active trainee service plan.
 * One query per request; prices are deliberately not exposed here.
 */
class PurchasableServices
{
    /** @return list<string> */
    public function available(): array
    {
        $present = SubscriptionPlan::query()
            ->where('account_type', SubscriptionAccountType::TRAINEE->value)
            ->where('is_active', true)
            ->whereNotNull('service')
            ->distinct()
            ->pluck('service')
            ->map(fn ($service) => $service instanceof CoachService ? $service->value : (string) $service)
            ->all();

        return array_values(array_filter(
            array_map(fn (CoachService $service) => $service->value, CoachService::cases()),
            fn (string $value) => in_array($value, $present, true),
        ));
    }

    /**
     * Attach the list to active relationships only; others get an empty list.
     *
     * @param  iterable<CoachTraineeRelationship>  $relationships
     */
    public function attach(iterable $relationships): void
    {
        $list = null;

        foreach ($relationships as $relationship) {
            if ($relationship->isActiveLink()) {
                $list ??= $this->available();
            }

            $relationship->purchasableServices = $relationship->isActiveLink() ? $list : [];
        }
    }
}
