<?php

namespace App\Http\Resources;

use App\Support\Iso;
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
            'description' => $this->description,
            'primary_muscles' => $this->primary_muscles ?? [],
            'secondary_muscles' => $this->secondary_muscles ?? [],
            'difficulty' => $this->difficulty?->value,
            'common_mistakes' => $this->common_mistakes ?? [],
            'safety_notes' => $this->safety_notes ?? [],
            'image_url' => $this->imageUrl(),
            'image_credit' => $this->image_credit,
            'video_url' => $this->video_url,
            'content_status' => $this->content_status?->value ?? 'draft',
            'content_reviewed_at' => Iso::at($this->content_reviewed_at),
            // Arabic content (additive; null until written). It has its own review state: an English review never
            // marks Arabic as reviewed, so clients show `content_ar_status` next to the Arabic text.
            'name_ar' => $this->name_ar,
            'description_ar' => $this->description_ar,
            'instructions_ar' => $this->instructions_ar,
            'common_mistakes_ar' => $this->common_mistakes_ar ?? [],
            'safety_notes_ar' => $this->safety_notes_ar ?? [],
            'content_ar_status' => $this->content_ar_status,
            // Read-only search aliases; the derived search text is never exposed.
            'aliases' => $this->aliases ?? [],
            'aliases_ar' => $this->aliases_ar ?? [],
            'is_public' => $this->is_public,
            // Private exercise created by the requesting trainee (the policy keeps everyone else out).
            'is_custom' => ! $this->is_public
                && $this->created_by !== null
                && $request->user()?->isTrainee() === true
                && $request->user()->id === $this->created_by,
            'is_retired' => $this->archived_at !== null,
            'categories' => $this->whenLoaded('categories', fn () => $this->categories
                ->map(fn ($category) => ['slug' => $category->slug, 'name' => $category->name, 'name_ar' => $category->name_ar])
                ->values()),
            'created_at' => Iso::at($this->created_at),
            'updated_at' => Iso::at($this->updated_at),
        ];
    }
}
