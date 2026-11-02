<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class ExerciseCategory extends Model
{
    protected $fillable = ['slug', 'name', 'sort_order'];

    public function exercises(): BelongsToMany
    {
        return $this->belongsToMany(Exercise::class, 'exercise_category_exercise')->withTimestamps();
    }
}
