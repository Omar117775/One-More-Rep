<?php

namespace App\Http\Resources;

use App\Support\Iso;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Admin-only. */
class CoachPlanPriceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'plan_id' => $this->plan_id,
            'plan_name' => $this->whenLoaded('plan', fn () => $this->plan->name),
            'service' => $this->whenLoaded('plan', fn () => $this->plan->service?->value),
            'plan_price_minor' => $this->whenLoaded('plan', fn () => $this->plan->price_minor),
            'coach_id' => $this->coach_id,
            'coach_name' => $this->whenLoaded('coach', fn () => $this->coach->name),
            'price_minor' => $this->price_minor,
            'price_display' => $this->whenLoaded('plan', fn () => Money::format($this->price_minor, $this->plan->currency)),
            'is_available' => $this->is_available,
            'is_active' => $this->deactivated_at === null,
            'reason' => $this->reason,
            'created_by' => $this->created_by,
            'created_at' => Iso::at($this->created_at),
            'deactivated_at' => Iso::at($this->deactivated_at),
            'deactivated_by' => $this->deactivated_by,
        ];
    }
}
