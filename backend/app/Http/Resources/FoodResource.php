<?php

namespace App\Http\Resources;

use App\Services\Nutrition\Food\FoodHealthRating;
use App\Support\Catalog\FoodCategoryNames;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** A food with per-100 g values, provenance and quality. Aliases, ingredients and admin fields only when relevant. */
class FoodResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $admin = (bool) $request->user()?->isSuperAdmin();

        return [
            'id' => $this->id,
            'name_en' => $this->name_en,
            'name_ar' => $this->name_ar,
            'kind' => $this->kind->value,
            'category' => $this->category,
            // Arabic label of the stored (English) category; null when the category has no curated translation.
            'category_ar' => FoodCategoryNames::arabic($this->category),
            'brand' => $this->brand,
            'barcode' => $this->barcode,
            'per_100g' => [
                'kcal' => $this->kcal,
                'protein_g' => $this->protein_g,
                'carbs_g' => $this->carbs_g,
                'fat_g' => $this->fat_g,
                'fiber_g' => $this->fiber_g,
                'sodium_mg' => $this->sodium_mg,
                // Reported when the source has them; null = not reported (never 0). Not part of food-log totals.
                'sugars_g' => $this->sugars_g,
                'sat_fat_g' => $this->sat_fat_g,
            ],
            // Additive (2026-12-03): documented nutrient-profile tag from the stored values (FoodHealthRating); not advice.
            'health_rating' => FoodHealthRating::rate([
                'fat_g' => $this->fat_g, 'sat_fat_g' => $this->sat_fat_g, 'sugars_g' => $this->sugars_g, 'sodium_mg' => $this->sodium_mg,
            ], FoodHealthRating::isDrinkCategory($this->category)),
            'data_quality' => $this->data_quality->value,
            'source' => [
                'type' => $this->source->value,
                'ref' => $this->source_ref,
                'license' => $this->source_license,
                'release' => $this->source_release,
                'note' => $this->source_note,
            ],
            'reviewed' => $this->reviewed_at !== null,
            'portions' => $this->whenLoaded('portions', fn () => $this->portions->map(fn ($p) => [
                'id' => $p->id,
                'name_en' => $p->name_en,
                'name_ar' => $p->name_ar,
                'grams' => $p->grams,
                'is_default' => $p->is_default,
                'source' => $p->source,
                'source_ref' => $p->source_ref,
                'source_note' => $p->source_note,
            ])->values()),
            'ingredients' => $this->when($this->kind->value === 'recipe' && $this->relationLoaded('ingredients'), fn () => $this->ingredients->map(function ($i) use ($admin) {
                // Non-admins never learn the id or name of a deactivated or deleted catalog food.
                $visible = $admin || ($i->relationLoaded('ingredient') && $i->ingredient !== null && $i->ingredient->is_active);

                return [
                    'food_id' => $visible ? $i->ingredient_id : null,
                    'name_en' => $visible && $i->relationLoaded('ingredient') ? $i->ingredient?->name_en : null,
                    'grams' => $i->grams,
                ];
            })->values()),
            'aliases' => $this->when($admin && $this->relationLoaded('aliases'), fn () => $this->aliases->map(fn ($a) => [
                'id' => $a->id,
                'alias' => $a->alias,
                'locale' => $a->locale->value,
                'status' => $a->status->value,
                'source' => $a->source->value,
                'source_note' => $a->source_note,
            ])->values()),
            // Picker only: true when the caller already used this food in their own plans.
            'recently_used' => $this->when(array_key_exists('recently_used', $this->resource->getAttributes()), fn () => (bool) $this->resource->getAttribute('recently_used')),
            'is_active' => $this->when($admin, $this->is_active),
            'reviewed_at' => $this->when($admin, fn () => $this->reviewed_at?->toIso8601String()),
            'reviewed_by' => $this->when($admin, $this->reviewed_by),
            'created_at' => $this->when($admin, fn () => $this->created_at?->toIso8601String()),
            'updated_at' => $this->when($admin, fn () => $this->updated_at?->toIso8601String()),
        ];
    }
}
