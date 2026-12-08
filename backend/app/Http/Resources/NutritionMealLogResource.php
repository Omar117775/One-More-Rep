<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** A meal checklist row (eaten or skipped). The name and time are the snapshots taken when it was logged. */
class NutritionMealLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'meal_id' => $this->nutrition_meal_id,
            'plan_id' => $this->nutrition_plan_id,
            'date' => $this->logged_on->toDateString(),
            'status' => $this->status,
            'meal_name' => $this->meal_name_snapshot,
            'meal_time' => $this->meal_time_snapshot === null ? null : substr((string) $this->meal_time_snapshot, 0, 5),
            'logged_entry_count' => $this->entries()->count(),
        ];
    }
}
