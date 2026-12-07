<?php

namespace App\Models;

use App\Enums\Enums\FoodUnit;
use App\Models\Concerns\RecordsSoftDeleter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A food item. kcal and macros are for the stated quantity. Free text, or (food_id set) a food of the food database:
 * then grams and macros are computed by the backend from the food (NutritionItemFoodResolver).
 */
class NutritionItem extends Model
{
    use RecordsSoftDeleter;
    use SoftDeletes;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'unit' => FoodUnit::class,
            'quantity' => 'float',
            'grams' => 'float',
            'kcal' => 'float',
            'protein_g' => 'float',
            'carbs_g' => 'float',
            'fat_g' => 'float',
        ];
    }

    public function meal(): BelongsTo
    {
        return $this->belongsTo(NutritionMeal::class, 'nutrition_meal_id');
    }
}
