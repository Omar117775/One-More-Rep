<?php

namespace App\Models;

use App\Enums\Enums\EntryConfidence;
use App\Enums\Enums\EntrySource;
use App\Enums\Enums\FoodDataQuality;
use App\Enums\Enums\MealType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** What a trainee ate, with an immutable nutrient snapshot (see the migration). Written only by FoodLogService. */
class FoodLogEntry extends Model
{
    use SoftDeletes;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'logged_on' => 'date',
            'meal' => MealType::class,
            'data_quality' => FoodDataQuality::class,
            'confidence' => EntryConfidence::class,
            'source' => EntrySource::class,
            'quantity' => 'float',
            'grams' => 'float',
            'kcal' => 'integer',
            'protein_g' => 'float',
            'carbs_g' => 'float',
            'fat_g' => 'float',
            'fiber_g' => 'float',
            'sodium_mg' => 'integer',
            'per100_snapshot' => 'array',
        ];
    }

    public function food(): BelongsTo
    {
        return $this->belongsTo(Food::class)->withTrashed();
    }

    public function mealLog(): BelongsTo
    {
        return $this->belongsTo(NutritionMealLog::class, 'nutrition_meal_log_id')->withTrashed();
    }

    public function portion(): BelongsTo
    {
        return $this->belongsTo(FoodPortion::class, 'portion_id')->withTrashed();
    }

    /** Relations FoodLogEntryResource reads for the display-only Arabic names (eager-load them; lazy loading is off). */
    public const ARABIC_NAME_RELATIONS = ['food:id,name_ar', 'portion:id,name_ar'];

    /** @return array<string, int|float|null> the snapshot nutrients as the engine sums them */
    public function nutrients(): array
    {
        return [
            'kcal' => $this->kcal,
            'protein_g' => $this->protein_g,
            'carbs_g' => $this->carbs_g,
            'fat_g' => $this->fat_g,
            'fiber_g' => $this->fiber_g,
            'sodium_mg' => $this->sodium_mg,
        ];
    }
}
