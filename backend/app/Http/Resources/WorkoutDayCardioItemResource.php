<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class WorkoutDayCardioItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'sort_order' => $this->sort_order,
            'activity_type' => $this->activity_type?->value,
            'target_duration_seconds' => $this->target_duration_seconds,
            'target_distance_km' => $this->target_distance_km,
            'notes' => $this->notes,
        ];
    }
}
