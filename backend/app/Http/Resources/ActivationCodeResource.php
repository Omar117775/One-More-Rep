<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Admin-only listing: prefix and state, never the hash or plaintext. */
class ActivationCodeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'prefix' => $this->prefix,
            'status' => $this->status(),
            'user_id' => $this->user_id,
            'plan_id' => $this->plan_id,
            'payment_id' => $this->payment_id,
            'expires_at' => $this->expires_at?->utc()->toIso8601String(),
            'redeemed_at' => $this->redeemed_at?->utc()->toIso8601String(),
            'redeemed_subscription_id' => $this->redeemed_subscription_id,
            'revoked_at' => $this->revoked_at?->utc()->toIso8601String(),
            'revoke_reason' => $this->revoke_reason,
            'replaced_by_id' => $this->replaced_by_id,
        ];
    }
}
