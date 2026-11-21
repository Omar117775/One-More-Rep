<?php

namespace App\Http\Resources;

use App\Support\Iso;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SubscriptionPlanResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $admin = (bool) $request->user()?->isSuperAdmin();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'account_type' => $this->account_type->value,
            'service' => $this->service?->value,
            'duration_unit' => $this->duration_unit->value,
            'duration_value' => $this->duration_value,
            'price_minor' => $this->price_minor,
            'price_display' => Money::format($this->price_minor, $this->currency),
            'currency' => $this->currency,
            'is_active' => $this->is_active,
            'duration_days' => $this->durationDays(),
            'includes_workout' => (bool) $this->includes_workout,
            'includes_nutrition' => (bool) $this->includes_nutrition,
            'payment_instructions' => $this->payment_instructions,
            // Set by the coach service-plan listing: what THIS trainee pays for THIS coach (coach override or plan price).
            $this->mergeWhen($this->resource->getAttribute('effective_price') !== null, fn () => [
                'effective_price_minor' => $this->resource->getAttribute('effective_price')['price_minor'],
                'effective_price_display' => Money::format($this->resource->getAttribute('effective_price')['price_minor'], $this->currency),
                'is_available' => $this->resource->getAttribute('effective_price')['is_available'],
                'price_source' => $this->resource->getAttribute('effective_price')['source'],
            ]),
            $this->mergeWhen($admin, [
                'created_by' => $this->created_by,
                'updated_by' => $this->updated_by,
                'created_at' => Iso::at($this->created_at),
                'updated_at' => Iso::at($this->updated_at),
            ]),
        ];
    }
}
