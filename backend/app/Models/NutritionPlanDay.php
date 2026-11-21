<?php

namespace App\Models;

use App\Models\Concerns\RecordsSoftDeleter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** day_of_week 1..7 (Monday..Sunday) or NULL meaning every day. */
class NutritionPlanDay extends Model
{
    use RecordsSoftDeleter;
    use SoftDeletes;

    protected $guarded = ['*'];

    public ?array $computedTotals = null;

    protected function casts(): array
    {
        return ['day_of_week' => 'integer'];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(NutritionPlan::class, 'nutrition_plan_id');
    }

    public function meals(): HasMany
    {
        return $this->hasMany(NutritionMeal::class, 'nutrition_plan_day_id')->orderBy('sort_order')->orderBy('id');
    }
}
