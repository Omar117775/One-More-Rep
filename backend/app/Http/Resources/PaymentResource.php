<?php

namespace App\Http\Resources;

use App\Enums\Enums\PaymentStatus;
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
            'service' => $this->service?->value,
            'relationship_id' => $this->relationship_id,
            // Only the coach this payment was made for (the payer's own relationship); never other coaches.
            'coach' => $this->when($this->relationship_id !== null, fn () => [
                'id' => $this->relationship?->coach_id,
                'display_name' => $this->coachDisplayName(),
            ]),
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
            // Online checkout (historical gateway rows). The checkout URL is only given to the owner, and only while it is still payable.
            'reference' => $this->reference,
            'gateway' => $this->gateway,
            'test_mode' => $this->gateway === 'mock',
            'paid_at' => $this->paid_at?->utc()->toIso8601String(),
            'checkout_expires_at' => $this->checkout_expires_at?->utc()->toIso8601String(),
            'failure_reason' => $this->failure_reason,
            'voucher' => $this->voucher_code === null ? null : ['code' => $this->voucher_code, 'percent_bp' => $this->voucher_percent_bp],
            // Refunds are separate records; the payment itself and its receipt stay as they were.
            'refund_status' => $this->refund_status ?? 'none',
            'refunded_minor' => (int) ($this->refunded_minor ?? 0),
            'refunded_display' => Money::format((int) ($this->refunded_minor ?? 0), $this->currency),
            'refunds' => $this->whenLoaded('refunds', fn () => PaymentRefundResource::collection($this->refunds)->resolve($request)),
            'checkout_url' => $this->status === PaymentStatus::PENDING && $request->user()?->id === $this->user_id ? $this->checkout_url : null,
            $this->mergeWhen($admin, [
                // S-M1: shares its transaction reference with another live payment - verify payer before approving.
                'reference_conflict' => $this->referenceConflict,
                // Set when another payment with the same reference was already approved (re-examine that approval).
                'reference_conflict_approved_payment_id' => $this->conflictsWithApprovedId,
                'user_id' => $this->user_id,
                'reviewed_by' => $this->reviewed_by,
                'gateway_order_id' => $this->gateway_order_id,
                'gateway_transaction_id' => $this->gateway_transaction_id,
            ]),
        ];
    }
}
