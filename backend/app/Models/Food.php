<?php

namespace App\Models;

use App\Enums\Enums\FoodDataQuality;
use App\Enums\Enums\FoodKind;
use App\Enums\Enums\FoodRecordSource;
use App\Support\Catalog\FoodCategoryNames;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A row of the food database: per-100 g nutrients with provenance. Never mass assignable; FoodService (admin) and
 * the USDA importer are the only writers.
 */
class Food extends Model
{
    use SoftDeletes;

    protected $table = 'foods';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'kind' => FoodKind::class,
            'data_quality' => FoodDataQuality::class,
            'source' => FoodRecordSource::class,
            'kcal' => 'float',
            'protein_g' => 'float',
            'carbs_g' => 'float',
            'fat_g' => 'float',
            'fiber_g' => 'float',
            'sugars_g' => 'float',
            'sat_fat_g' => 'float',
            'sodium_mg' => 'float',
            'is_active' => 'boolean',
            'reviewed_at' => 'datetime',
        ];
    }

    /** @return array<string, float|null> per-100 g profile as the engine expects it */
    public function per100g(): array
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

    /** Name for the given locale (default: the current app locale): Arabic when requested and present, else English. */
    public function localizedName(?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $arabic = trim((string) $this->name_ar);

        return str_starts_with($locale, 'ar') && $arabic !== '' ? $arabic : (string) $this->name_en;
    }

    /** Category label for the given locale; the stored English category stays the filter key. */
    public function localizedCategory(?string $locale = null): string
    {
        return FoodCategoryNames::label($this->category, $locale);
    }

    public function aliases(): HasMany
    {
        return $this->hasMany(FoodAlias::class);
    }

    public function portions(): HasMany
    {
        return $this->hasMany(FoodPortion::class)->orderByDesc('is_default')->orderBy('grams')->orderBy('id');
    }

    public function ingredients(): HasMany
    {
        return $this->hasMany(RecipeIngredient::class, 'recipe_id')->orderBy('sort_order')->orderBy('id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
