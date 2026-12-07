<?php

namespace App\Http\Resources;

use App\Support\Iso;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Soft-deleted rows are never loaded; totals are computed values attached by NutritionTotals. */
class NutritionPlanResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'source' => $this->source->value,
            'trainee_id' => $this->trainee_id,
            'coach_id' => $this->coach_id,
            'title' => $this->title,
            'notes' => $this->notes,
            'is_active' => $this->is_active,
            'starts_on' => $this->starts_on?->toDateString(),
            'ends_on' => $this->ends_on?->toDateString(),
            // Spartan AI plans only: true once the trainee changed the plan after adopting it (updated_at is touched by header and tree edits).
            'edited_after_adoption' => $this->when(
                $this->source->value === 'ai' && $this->relationLoaded('adoption'),
                fn () => $this->adoption !== null && $this->updated_at->gt($this->adoption->created_at),
            ),
            'totals' => $this->computedTotals,
            'day_count' => $this->when($this->resource->computedSummary !== null, fn () => $this->resource->computedSummary['day_count']),
            'every_day' => $this->when($this->resource->computedSummary !== null, fn () => $this->resource->computedSummary['every_day']),
            'per_day_totals' => $this->when($this->resource->computedSummary !== null, fn () => $this->resource->computedSummary['per_day_totals']),
            'days' => $this->when($this->relationLoaded('days'), fn () => $this->days->map(fn ($day) => [
                'id' => $day->id,
                'day_of_week' => $day->day_of_week,
                'totals' => $day->computedTotals,
                'meals' => $day->meals->map(fn ($meal) => [
                    'id' => $meal->id,
                    'name' => $meal->name,
                    'meal_time' => $meal->timeLabel(),
                    'sort_order' => $meal->sort_order,
                    'notes' => $meal->notes,
                    'totals' => $meal->computedTotals,
                    'items' => $meal->items->map(fn ($item) => [
                        'id' => $item->id,
                        // Additive: set when the item is a food-database food (grams and macros then computed by the backend); null for free text.
                        'food_id' => $item->food_id,
                        'food_portion_id' => $item->food_portion_id,
                        'grams' => $item->grams,
                        'food_name' => $item->food_name,
                        'quantity' => $item->quantity,
                        'unit' => $item->unit->value,
                        'kcal' => $item->kcal,
                        'protein_g' => $item->protein_g,
                        'carbs_g' => $item->carbs_g,
                        'fat_g' => $item->fat_g,
                        'sort_order' => $item->sort_order,
                    ])->values(),
                ])->values(),
            ])->values()),
            'created_at' => Iso::at($this->created_at),
            'updated_at' => Iso::at($this->updated_at),
        ];
    }
}
