<?php

namespace App\Http\Resources;

use App\Support\Iso;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ServiceEntitlementResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $admin = (bool) $request->user()?->isSuperAdmin();

        return [
            'id' => $this->id,
            'relationship_id' => $this->relationship_id,
            'service' => $this->service?->value,
            'starts_at' => Iso::at($this->starts_at),
            'ends_at' => Iso::at($this->ends_at),
            'source' => $this->source?->value,
            'revoked_at' => Iso::at($this->revoked_at),
            'is_active' => $this->isLive(),
            // The paying trainee sees which of their own payments bought this period (payment must be eager loaded).
            $this->mergeWhen(! $admin && $this->payment_id !== null && $this->relationLoaded('payment') && $this->payment?->user_id === $request->user()?->id, fn () => [
                'payment_id' => $this->payment_id,
            ]),
            // Reasons and actors are admin-only; coaches and trainees see the period only.
            $this->mergeWhen($admin, fn () => [
                'granted_by' => $this->granted_by,
                'grant_reason' => $this->grant_reason,
                'revoked_by' => $this->revoked_by,
                'revoke_reason' => $this->revoke_reason,
                'payment_id' => $this->payment_id,
            ]),
        ];
    }
}
