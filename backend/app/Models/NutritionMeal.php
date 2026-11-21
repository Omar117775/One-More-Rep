<?php

namespace App\Models;

use App\Models\Concerns\RecordsSoftDeleter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class NutritionMeal extends Model
{
    use RecordsSoftDeleter;
    use SoftDeletes;

    protected $guarded = ['*'];

    public ?array $computedTotals = null;

    public function day(): BelongsTo
    {
        return $this->belongsTo(NutritionPlanDay::class, 'nutrition_plan_day_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(NutritionItem::class, 'nutrition_meal_id')->orderBy('sort_order')->orderBy('id');
    }

    /** Meal time as HH:MM (the column is a time of day), or null. */
    public function timeLabel(): ?string
    {
        return $this->meal_time === null ? null : substr((string) $this->meal_time, 0, 5);
    }
}
