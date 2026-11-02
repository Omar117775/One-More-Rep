<?php

namespace App\Http\Resources;

use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DiscountResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $admin = (bool) $request->user()?->isSuperAdmin();

        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'amount_minor' => $this->amount_minor,
            'amount_display' => $this->amount_minor !== null ? Money::format($this->amount_minor, $this->currency) : null,
            'currency' => $this->currency,
            'percent_bp' => $this->percent_bp,
            'plan_id' => $this->plan_id,
            'valid_from' => $this->valid_from?->utc()->toIso8601String(),
            'valid_until' => $this->valid_until?->utc()->toIso8601String(),
            $this->mergeWhen($admin, [
                'trainee_id' => $this->trainee_id,
                'consumed_at' => $this->consumed_at?->utc()->toIso8601String(),
                'revoked_at' => $this->revoked_at?->utc()->toIso8601String(),
                'revoke_reason' => $this->revoke_reason,
                'created_by' => $this->created_by,
            ]),
        ];
    }
}
