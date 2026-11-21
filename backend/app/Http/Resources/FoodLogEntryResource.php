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
            'quantity' => $this->quantity,
            'unit' => $this->unit,
            'portion_id' => $this->portion_id,
            'portion_name' => $this->portion_name_snapshot,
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
