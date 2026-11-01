<?php

namespace App\Http\Resources;

use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SubscriptionPlanResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $admin = (bool) $request->user()?->isSuperAdmin();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'account_type' => $this->account_type->value,
            'duration_unit' => $this->duration_unit->value,
            'duration_value' => $this->duration_value,
            'price_minor' => $this->price_minor,
            'price_display' => Money::format($this->price_minor, $this->currency),
            'currency' => $this->currency,
            'is_active' => $this->is_active,
            $this->mergeWhen($admin, [
                'created_by' => $this->created_by,
                'updated_by' => $this->updated_by,
                'created_at' => $this->created_at,
                'updated_at' => $this->updated_at,
            ]),
        ];
    }
}
