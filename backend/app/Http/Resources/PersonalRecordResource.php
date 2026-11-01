<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PersonalRecordResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'trainee_id' => $this->trainee_id,
            'exercise_id' => $this->exercise_id,
            'exercise_name' => $this->whenLoaded('exercise', fn () => $this->exercise->name),
            'record_type' => $this->record_type?->value,
            'value' => $this->value,
            'reps' => $this->reps,
            'workout_session_id' => $this->workout_session_id,
            'workout_set_id' => $this->workout_set_id,
            'achieved_at' => $this->achieved_at?->toIso8601String(),
        ];
    }
}
