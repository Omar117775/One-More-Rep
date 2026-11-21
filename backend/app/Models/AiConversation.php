<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A Spartan AI chat owned by one user. Every lookup must use ownedBy(). */
class AiConversation extends Model
{
    use SoftDeletes;

    protected $fillable = ['title'];

    public function scopeOwnedBy(Builder $query, int $userId): Builder
    {
        return $query->where('ai_conversations.user_id', $userId);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(AiMessage::class, 'ai_conversation_id')->orderBy('id');
    }
}
