<?php

namespace App\Http\Resources;

use App\Support\Iso;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ExerciseRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $viewer = $request->user();
        $isAdmin = (bool) $viewer?->isSuperAdmin();

        return [
            'id' => $this->id,
            'requested_by' => $this->requested_by,
            'name' => $this->name,
            'muscle_group' => $this->muscle_group,
            'equipment' => $this->equipment,
            'instructions' => $this->instructions,
            'justification' => $this->justification,
            'status' => $this->status->value,
            'reviewed_by' => $this->when($isAdmin, $this->reviewed_by),
            'reviewed_at' => Iso::at($this->reviewed_at),
            'rejection_reason' => $this->rejection_reason,
            'approved_exercise_id' => $this->approved_exercise_id,
            'requester' => $this->when(
                $isAdmin && $this->relationLoaded('requester') && $this->requester !== null,
                fn () => [
                    'id' => $this->requester->id,
                    'name' => $this->requester->name,
                    'email' => $this->requester->email,
                ]
            ),
            'created_at' => Iso::at($this->created_at),
            'updated_at' => Iso::at($this->updated_at),
        ];
    }
}
