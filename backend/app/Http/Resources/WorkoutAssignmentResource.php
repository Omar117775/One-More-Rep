<?php

namespace App\Http\Resources;

use App\Support\Iso;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

class WorkoutAssignmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        // Q-H1: the program view check runs once here and is handed to the nested program resource.
        $canViewProgram = $this->relationLoaded('program') && $this->program !== null && Gate::allows('view', $this->program);

        return [
            'id' => $this->id,
            'workout_program_id' => $this->workout_program_id,
            'trainee_id' => $this->trainee_id,
            'assigned_by' => $this->assigned_by,
            'starts_on' => $this->starts_on?->toDateString(),
            'ends_on' => $this->ends_on?->toDateString(),
            'status' => $this->status?->value,
            'program' => $this->when(
                $canViewProgram,
                fn () => (new WorkoutProgramResource($this->program))->viewable(true),
            ),
            'created_at' => Iso::at($this->created_at),
            'updated_at' => Iso::at($this->updated_at),
        ];
    }
}
