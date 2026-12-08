<?php

namespace App\Http\Resources;

use App\Support\Iso;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CardioSessionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'trainee_id' => $this->trainee_id,
            'activity_type' => $this->activity_type?->value,
            'duration_seconds' => $this->duration_seconds,
            'distance_km' => $this->distance_km,
            'average_heart_rate' => $this->average_heart_rate,
            'performed_at' => $this->performed_at?->toIso8601String(),
            // Planned-item links are only exposed to the owning trainee; a coach never sees links that
            // could reveal a trainee-owned (private) program.
            'workout_day_cardio_item_id' => $this->when($request->user()?->id === $this->trainee_id, $this->workout_day_cardio_item_id),
            'schedule_entry_id' => $this->when($request->user()?->id === $this->trainee_id, $this->schedule_entry_id),
            // The idempotency key is only exposed to the owning trainee, never to a coach.
            'client_entry_id' => $this->when($request->user()?->id === $this->trainee_id, $this->client_entry_id),
            'created_at' => Iso::at($this->created_at),
            'updated_at' => Iso::at($this->updated_at),
        ];
    }
}
