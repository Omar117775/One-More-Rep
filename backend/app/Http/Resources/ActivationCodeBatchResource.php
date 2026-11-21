<?php

namespace App\Http\Resources;

use App\Support\Iso;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Admin-only. Never carries a code. `counts` is present when the service attached it (batch detail/listing). */
class ActivationCodeBatchResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'plan_id' => $this->plan_id,
            'plan' => $this->whenLoaded('plan', fn () => ['id' => $this->plan->id, 'name' => $this->plan->name]),
            'quantity' => $this->quantity,
            'expires_at' => Iso::at($this->expires_at),
            'note' => $this->note,
            'created_by' => $this->created_by,
            'created_at' => Iso::at($this->created_at),
            'counts' => $this->when($this->resource->getAttribute('counts') !== null, fn () => $this->resource->getAttribute('counts')),
        ];
    }
}
