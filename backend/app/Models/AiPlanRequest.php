<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One asynchronous plan generation (docs/architecture/AI_PLAN_ASYNC_PROPOSAL.md). Written by the service/job only. */
class AiPlanRequest extends Model
{
    use HasUuids;

    public const STATUS_QUEUED = 'queued';

    public const STATUS_RUNNING = 'running';

    public const STATUS_SUCCEEDED = 'succeeded';

    public const STATUS_FAILED = 'failed';

    public const STATUS_CANCELED = 'canceled';

    public const OPEN = [self::STATUS_QUEUED, self::STATUS_RUNNING];

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'context' => 'array',
            'attempts' => 'integer',
            'tokens' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function scopeOwnedBy(Builder $query, int $userId): Builder
    {
        return $query->where('ai_plan_requests.user_id', $userId);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AiConversation::class, 'conversation_id');
    }

    public function resultMessage(): BelongsTo
    {
        return $this->belongsTo(AiMessage::class, 'result_message_id');
    }
}
