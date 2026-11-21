<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One turn of a conversation. Created by the assistant service only (no mass assignment). */
class AiMessage extends Model
{
    public const UPDATED_AT = null;

    public const ROLE_USER = 'user';

    public const ROLE_ASSISTANT = 'assistant';

    public const KIND_TEXT = 'text';

    public const KIND_WORKOUT_PLAN = 'workout_plan';

    public const KIND_NUTRITION_PLAN = 'nutrition_plan';

    public const KIND_REFUSAL = 'refusal';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['structured' => 'array', 'knowledge' => 'array'];
    }

    /** Messages of conversations that belong to this user and are not deleted. */
    public function scopeOwnedBy(Builder $query, int $userId): Builder
    {
        return $query->whereHas('conversation', fn (Builder $q) => $q->where('user_id', $userId));
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AiConversation::class, 'ai_conversation_id');
    }
}
