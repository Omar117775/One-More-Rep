<?php

namespace App\Http\Resources;

use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * `status` is the effective status computed from the timestamps. Internal admin fields (grant and
 * cancel reasons, acting admins) are only exposed to super admins.
 */
class SubscriptionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $admin = (bool) $request->user()?->isSuperAdmin();

        return [
            'id' => $this->id,
            'account_type' => $this->account_type->value,
            'plan_id' => $this->plan_id,
            'plan_name' => $this->plan_name,
            'duration_unit' => $this->duration_unit->value,
            'duration_value' => $this->duration_value,
            'price_minor' => $this->price_minor,
            'price_display' => Money::format($this->price_minor, $this->currency),
            'currency' => $this->currency,
            'status' => $this->effectiveStatus()->value,
            'starts_at' => $this->starts_at?->utc()->toIso8601String(),
            'ends_at' => $this->ends_at?->utc()->toIso8601String(),
            'features' => ['workout' => (bool) $this->features_workout, 'nutrition' => (bool) $this->features_nutrition],
            'source' => $this->source->value,
            'canceled_at' => $this->canceled_at?->utc()->toIso8601String(),
            $this->mergeWhen($admin, [
                'user_id' => $this->user_id,
                'granted_by' => $this->granted_by,
                'grant_reason' => $this->grant_reason,
                'canceled_by' => $this->canceled_by,
                'cancel_reason' => $this->cancel_reason,
            ]),
        ];
    }
}
