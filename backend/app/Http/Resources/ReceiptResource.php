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
            'duration_unit' => $this->duration_unit,
            'duration_value' => $this->duration_value,
            'method' => $this->method,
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
