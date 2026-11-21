<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RecipeIngredient extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['grams' => 'float'];
    }

    public function recipe(): BelongsTo
    {
        return $this->belongsTo(Food::class, 'recipe_id');
    }

    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Food::class, 'ingredient_id');
    }
}
