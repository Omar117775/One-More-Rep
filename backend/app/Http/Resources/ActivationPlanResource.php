<?php

namespace App\Http\Resources;

use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Pre-activation plan card for GET /activation/plans (docs/architecture/PLAN_CODES.md decision 8). Public-safe fields
 * only; `payment_instructions` is admin-authored text that clients must display verbatim and escaped.
 */
class ActivationPlanResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'duration_unit' => $this->duration_unit->value,
            'duration_value' => $this->duration_value,
            'duration_days' => $this->durationDays(),
            'price_minor' => $this->price_minor,
            'currency' => $this->currency,
            'price_display' => Money::format($this->price_minor, $this->currency),
            'includes_workout' => (bool) $this->includes_workout,
            'includes_nutrition' => (bool) $this->includes_nutrition,
            'payment_instructions' => $this->payment_instructions,
        ];
    }
}
