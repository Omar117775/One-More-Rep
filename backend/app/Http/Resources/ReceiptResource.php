<?php

namespace App\Http\Resources;

use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Price line, separate negative discount line, final total. The void reason is admin-only. */
class ReceiptResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $admin = (bool) $request->user()?->isSuperAdmin();

        return [
            'id' => $this->id,
            'number' => $this->number,
            'payment_id' => $this->payment_id,
            'issued_at' => $this->issued_at?->utc()->toIso8601String(),
            'customer_name' => $this->customer_name,
            'customer_email' => $this->customer_email,
            'plan_name' => $this->plan_name,
            'service' => $this->whenLoaded('payment', fn () => $this->payment?->service?->value),
            'coach' => $this->whenLoaded('payment', fn () => $this->payment?->relationship_id === null ? null : [
                'id' => $this->payment->relationship?->coach_id,
                'display_name' => $this->payment->coachDisplayName(),
            ]),
            'duration_unit' => $this->duration_unit,
            'duration_value' => $this->duration_value,
            // card | wallet | fully_discounted for online receipts; vodafone_cash | bank_transfer for legacy manual ones.
            'method' => $this->payment_method ?? $this->method,
            'gateway_reference' => $this->gateway_reference,
            'payment_status' => $this->whenLoaded('payment', fn () => $this->payment?->status?->value),
            'paid_at' => $this->paid_at?->utc()->toIso8601String(),
            // The receipt is immutable; refunds are shown beside it as separate records (never edited into it).
            'refund_status' => $this->whenLoaded('payment', fn () => $this->payment?->refund_status ?? 'none'),
            'refunded_minor' => $this->whenLoaded('payment', fn () => (int) ($this->payment?->refunded_minor ?? 0)),
            'refunds' => $this->whenLoaded('payment', fn () => $this->payment !== null && $this->payment->relationLoaded('refunds')
                ? PaymentRefundResource::collection($this->payment->refunds)->resolve($request)
                : []),
            'currency' => $this->currency,
            'lines' => $this->whenLoaded('lines', fn () => $this->lines->map(fn ($line) => [
                'kind' => $line->kind->value,
                'description' => $line->description,
                'amount_minor' => $line->amount_minor,
                'amount_display' => Money::format($line->amount_minor, $this->currency),
            ])->values()),
            'total_minor' => $this->total_minor,
            'total_display' => Money::format($this->total_minor, $this->currency),
            'is_void' => $this->whenLoaded('void', fn () => $this->void !== null),
            'voided_at' => $this->whenLoaded('void', fn () => $this->void?->voided_at?->utc()->toIso8601String()),
            $this->mergeWhen($admin, [
                'user_id' => $this->user_id,
                'issued_by' => $this->issued_by,
                'void_reason' => $this->whenLoaded('void', fn () => $this->void?->reason),
            ]),
        ];
    }
}
