<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class WaterEntryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'logged_on' => $this->logged_on->toDateString(),
            'amount_ml' => $this->amount_ml,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
