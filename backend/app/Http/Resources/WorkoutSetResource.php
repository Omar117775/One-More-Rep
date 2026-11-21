<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

class WorkoutSetResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'exercise_id' => $this->exercise_id,
            'set_number' => $this->set_number,
            'metric_type' => $this->metric_type?->value ?? $this->metric_type,
            'weight_kg' => $this->weight_kg,
            'added_load_kg' => $this->added_load_kg,
            'reps' => $this->reps,
            'duration_seconds' => $this->duration_seconds,
            'distance_km' => $this->distance_km,
            'is_completed' => $this->is_completed,
            // Performance snapshots (owner decision J): the name as logged, when it was performed, corrections made.
            'exercise_name' => $this->exercise_name_snapshot,
            'performed_at' => $this->performed_at?->toIso8601String(),
            'notes' => $this->notes,
            'revision_count' => (int) $this->revision_count,
            'exercise' => $this->when(
                $this->relationLoaded('exercise')
                    && $this->exercise !== null
                    && Gate::allows('view', $this->exercise),
                fn () => new ExerciseResource($this->exercise),
            ),
        ];
    }
}
