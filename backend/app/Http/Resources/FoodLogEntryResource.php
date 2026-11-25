<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** A logged food. All numbers are the stored snapshot (null fiber/sodium = unknown, never zero). */
class FoodLogEntryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'logged_on' => $this->logged_on->toDateString(),
            'meal' => $this->meal->value,
            'food_id' => $this->food_id,
            'food_name' => $this->food_name_snapshot,
            // Display-only Arabic names of the referenced catalogue food / portion (the English snapshots stay the
            // record). Null when the relation was not eager-loaded (FoodLogEntry::ARABIC_NAME_RELATIONS) or has no Arabic name.
            'food_name_ar' => $this->relationLoaded('food') ? ($this->food?->name_ar ?: null) : null,
            'quantity' => $this->quantity,
            'unit' => $this->unit,
            'portion_id' => $this->portion_id,
            'portion_name' => $this->portion_name_snapshot,
            'portion_name_ar' => $this->relationLoaded('portion') ? ($this->portion?->name_ar ?: null) : null,
            'grams' => $this->grams,
            'nutrients' => $this->nutrients(),
            'data_quality' => $this->data_quality->value,
            'confidence' => $this->confidence->value,
            'source' => $this->source->value,
            'client_entry_id' => $this->client_entry_id,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
