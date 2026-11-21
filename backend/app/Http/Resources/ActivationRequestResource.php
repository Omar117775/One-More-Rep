<?php

namespace App\Http\Resources;

use App\Support\Iso;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Admin-only view of an activation request. */
class ActivationRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'status' => $this->status->value,
            'user_id' => $this->user_id,
            'user' => $this->whenLoaded('user', fn () => ['id' => $this->user->id, 'name' => $this->user->name, 'email' => $this->user->email]),
            'requested_plan_id' => $this->requested_plan_id,
            'note' => $this->note,
            'handled_by' => $this->handled_by,
            'handled_at' => Iso::at($this->handled_at),
            'resolution_note' => $this->resolution_note,
            'fulfilled_code_id' => $this->fulfilled_code_id,
            'created_at' => Iso::at($this->created_at),
        ];
    }
}
