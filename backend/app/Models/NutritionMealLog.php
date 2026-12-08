<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A meal checklist row: eaten or skipped on a day, with name/time snapshots. Written only by NutritionDayService. */
class NutritionMealLog extends Model
{
    use SoftDeletes;

    public const STATUS_EATEN = 'eaten';

    public const STATUS_SKIPPED = 'skipped';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['logged_on' => 'date'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function meal(): BelongsTo
    {
        return $this->belongsTo(NutritionMeal::class, 'nutrition_meal_id')->withTrashed();
    }

    public function entries(): HasMany
    {
        return $this->hasMany(FoodLogEntry::class, 'nutrition_meal_log_id');
    }
}
