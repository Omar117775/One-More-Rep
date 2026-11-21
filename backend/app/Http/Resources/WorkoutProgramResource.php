<?php

namespace App\Http\Resources;

use App\Support\Iso;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

class WorkoutProgramResource extends JsonResource
{
    /** Pre-computed `view` result handed down by a parent resource (skips a second policy check). */
    private ?bool $viewable = null;

    public function viewable(bool $viewable): static
    {
        $this->viewable = $viewable;

        return $this;
    }

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'owner_type' => $this->owner_type,
            'origin' => $this->origin,
            'coach_id' => $this->coach_id,
            'trainee_owner_id' => $this->trainee_owner_id,
            'name' => $this->name,
            'description' => $this->description,
            'is_active' => $this->is_active,
            'days' => $this->when(
                $this->relationLoaded('days') && ($this->viewable ?? Gate::allows('view', $this->resource)),
                fn () => WorkoutProgramDayResource::collection($this->days),
            ),
            'created_at' => Iso::at($this->created_at),
            'updated_at' => Iso::at($this->updated_at),
        ];
    }
}
