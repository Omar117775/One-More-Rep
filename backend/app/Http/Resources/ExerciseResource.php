<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ExerciseResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'created_by' => $this->created_by,
            'name' => $this->name,
            'muscle_group' => $this->muscle_group,
            'equipment' => $this->equipment,
            'metric_type' => $this->metric_type?->value ?? $this->metric_type,
            'instructions' => $this->instructions,
            'is_public' => $this->is_public,
            'categories' => $this->whenLoaded('categories', fn () => $this->categories
                ->map(fn ($category) => ['slug' => $category->slug, 'name' => $category->name])
                ->values()),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
