<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class FoodPortion extends Model
{
    use SoftDeletes;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['grams' => 'float', 'is_default' => 'boolean'];
    }

    /** Name for the given locale (default: the current app locale): Arabic when requested and present, else English. */
    public function localizedName(?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $arabic = trim((string) $this->name_ar);

        return str_starts_with($locale, 'ar') && $arabic !== '' ? $arabic : (string) $this->name_en;
    }

    public function food(): BelongsTo
    {
        return $this->belongsTo(Food::class);
    }
}
