<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ScheduleEntryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'trainee_id' => $this->trainee_id,
            'workout_assignment_id' => $this->workout_assignment_id,
            'workout_program_day_id' => $this->workout_program_day_id,
            'scheduled_date' => substr((string) $this->getRawOriginal('scheduled_date'), 0, 10),
            'status' => $this->status?->value,
            'workout_session_id' => $this->workout_session_id,
            'status_changed_at' => $this->status_changed_at?->toIso8601String(),
            'day' => $this->when($this->relationLoaded('day') && $this->day !== null, fn () => [
                'id' => $this->day->id,
                'day_number' => $this->day->day_number,
                'name' => $this->day->name,
                'cardio_items' => $this->day->relationLoaded('cardioItems')
                    ? WorkoutDayCardioItemResource::collection($this->day->cardioItems)
                    : [],
            ]),
        ];
    }
}
