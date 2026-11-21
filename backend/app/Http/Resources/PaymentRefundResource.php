<?php

namespace App\Http\Resources;

use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** A refund or void as a separate record. The reason and requester are admin-only; provider data is never exposed. */
class PaymentRefundResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $admin = (bool) $request->user()?->isSuperAdmin();

        return [
            'id' => $this->id,
            'payment_id' => $this->payment_id,
            'kind' => $this->kind,
            'status' => $this->status,
            'amount_minor' => $this->amount_minor,
            'amount_display' => Money::format($this->amount_minor, $this->currency),
            'currency' => $this->currency,
            'requested_at' => $this->created_at?->utc()->toIso8601String(),
            'confirmed_at' => $this->confirmed_at?->utc()->toIso8601String(),
            $this->mergeWhen($admin, [
                'reason' => $this->reason,
                'requested_by' => $this->requested_by,
                'failure_reason' => $this->failure_reason,
                'gateway_refund_transaction_id' => $this->gateway_refund_transaction_id,
            ]),
        ];
    }
}
