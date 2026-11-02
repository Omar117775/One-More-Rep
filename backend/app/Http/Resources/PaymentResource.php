<?php

namespace App\Http\Resources;

use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The storage path of the evidence file is never exposed. `evidence_url` is an authenticated API
 * route that streams the file for the owner or a super admin; it is not a public file URL.
 */
class PaymentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $admin = (bool) $request->user()?->isSuperAdmin();

        return [
            'id' => $this->id,
            'account_type' => $this->account_type->value,
            'status' => $this->status->value,
            'plan_id' => $this->plan_id,
            'plan_name' => $this->plan_name,
            'duration_unit' => $this->duration_unit,
            'duration_value' => $this->duration_value,
            'currency' => $this->currency,
            'price_minor' => $this->price_minor,
            'discount_id' => $this->discount_id,
            'discount_minor' => $this->discount_minor,
            'final_minor' => $this->final_minor,
            'price_display' => Money::format($this->price_minor, $this->currency),
            'discount_display' => Money::format($this->discount_minor, $this->currency),
            'final_display' => Money::format($this->final_minor, $this->currency),
            'method' => $this->method?->value,
            'payer_identifier' => $this->payer_identifier,
            'transaction_reference' => $this->transaction_reference,
            'reported_amount_minor' => $this->reported_amount_minor,
            'transaction_date' => $this->transaction_date?->toDateString(),
            'has_evidence' => $this->hasEvidence(),
            'evidence_url' => $this->hasEvidence()
                ? url($admin ? "/api/v1/admin/payments/{$this->id}/evidence" : "/api/v1/payments/{$this->id}/evidence")
                : null,
            'submitted_at' => $this->submitted_at?->utc()->toIso8601String(),
            'reviewed_at' => $this->reviewed_at?->utc()->toIso8601String(),
            'rejection_reason' => $this->rejection_reason,
            'receipt_number' => $this->whenLoaded('receipt', fn () => $this->receipt?->number),
            $this->mergeWhen($admin, [
                'user_id' => $this->user_id,
                'reviewed_by' => $this->reviewed_by,
            ]),
        ];
    }
}
