<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Admin-only representation of a voucher; trainees and coaches never list vouchers. */
class DiscountVoucherResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'percent_bp' => $this->percent_bp,
            'trainee_id' => $this->trainee_id,
            'trainee' => $this->whenLoaded('trainee', fn () => $this->trainee === null ? null : ['id' => $this->trainee->id, 'name' => $this->trainee->name]),
            'plan_id' => $this->plan_id,
            'plan' => $this->whenLoaded('plan', fn () => $this->plan === null ? null : ['id' => $this->plan->id, 'name' => $this->plan->name]),
            'max_redemptions' => $this->max_redemptions,
            'redeemed_count' => $this->redeemed_count,
            'valid_from' => $this->valid_from?->utc()->toIso8601String(),
            'valid_until' => $this->valid_until?->utc()->toIso8601String(),
            'is_active' => $this->is_active,
            'created_by' => $this->created_by,
            'updated_by' => $this->updated_by,
            'deactivated_at' => $this->deactivated_at?->utc()->toIso8601String(),
            'deactivated_by' => $this->deactivated_by,
            'deactivation_reason' => $this->deactivation_reason,
            'created_at' => $this->created_at?->utc()->toIso8601String(),
            'updated_at' => $this->updated_at?->utc()->toIso8601String(),
        ];
    }
}
