<?php

namespace App\Http\Resources;

use App\Enums\Enums\ActivationCodeState;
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
            'source' => $this->source?->value ?? 'payment',
            'note' => $this->note,
            'activation_request_id' => $this->activation_request_id,
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($item) => [
                'id' => $item->id,
                'kind' => $item->kind->value,
                'plan_id' => $item->plan_id,
                'plan_name' => $item->plan_name,
                'relationship_id' => $item->relationship_id,
                'service' => $item->service?->value,
                'duration_unit' => $item->duration_unit,
                'duration_value' => $item->duration_value,
                'price_minor' => $item->price_minor,
                'currency' => $item->currency,
                'redeemed_at' => $item->redeemed_at?->utc()->toIso8601String(),
            ])->all()),
            'status' => $this->status(),
            'state' => $this->state()->value,
            'batch_id' => $this->batch_id,
            // True while an encrypted copy exists, i.e. an admin can still view/copy/export this unused code.
            'viewable' => $this->code_encrypted !== null && $this->state() === ActivationCodeState::UNUSED,
            'user_id' => $this->user_id,
            'plan_id' => $this->plan_id,
            'payment_id' => $this->payment_id,
            'service' => $this->whenLoaded('payment', fn () => $this->payment?->service?->value),
            'coach' => $this->whenLoaded('payment', fn () => $this->payment?->relationship_id === null ? null : [
                'id' => $this->payment->relationship?->coach_id,
                'display_name' => $this->payment->coachDisplayName(),
            ]),
            'expires_at' => $this->expires_at?->utc()->toIso8601String(),
            'redeemed_at' => $this->redeemed_at?->utc()->toIso8601String(),
            'redeemed_subscription_id' => $this->redeemed_subscription_id,
            'redeemed_relationship_service_id' => $this->redeemed_relationship_service_id,
            'revoked_at' => $this->revoked_at?->utc()->toIso8601String(),
            'revoke_reason' => $this->revoke_reason,
            'replaced_by_id' => $this->replaced_by_id,
        ];
    }
}
