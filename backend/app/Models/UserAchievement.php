<?php

namespace App\Models;

use App\Enums\Enums\AchievementKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserAchievement extends Model
{
    protected $fillable = [
        'user_id',
        'achievement_key',
        'earned_at',
        'source_type',
        'source_id',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'achievement_key' => AchievementKey::class,
            'earned_at' => 'datetime',
            'source_id' => 'integer',
            'meta' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
