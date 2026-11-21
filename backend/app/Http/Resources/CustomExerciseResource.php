<?php

namespace App\Http\Resources;

use App\Support\Iso;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CustomExerciseResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'metric_type' => $this->metric_type?->value ?? $this->metric_type,
            'equipment' => $this->equipment,
            'muscle_group' => $this->muscle_group,
            'notes' => $this->instructions,
            'is_custom' => true,
            'created_at' => Iso::at($this->created_at),
            'updated_at' => Iso::at($this->updated_at),
        ];
    }
}
