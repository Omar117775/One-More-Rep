<?php

namespace App\Models;

use App\Jobs\GenerateAiPlan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Log;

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

    /**
     * Seconds after which an open request is considered abandoned (never hangs forever without a worker).
     * Never below the job timeout + 60 s, so a live generation cannot be expired and its slot reused.
     */
    public static function staleAfterSeconds(): int
    {
        $configured = (int) config('ai.plan_jobs.stale_after', 0);
        $floor = (int) config('ai.plan_jobs.timeout', 600) + 60;

        return $configured > 0 ? max($configured, $floor) : GenerateAiPlan::slotWindowSeconds() + 60;
    }

    /** Open rows past the stale window: queued from created_at, running from started_at (created_at if missing). */
    public function scopeStale(Builder $query): Builder
    {
        $cutoff = now()->subSeconds(self::staleAfterSeconds());

        return $query->whereIn('status', self::OPEN)->where(function (Builder $q) use ($cutoff) {
            $q->where(fn (Builder $r) => $r->where('status', self::STATUS_QUEUED)->where('created_at', '<', $cutoff))
                ->orWhere(fn (Builder $r) => $r->where('status', self::STATUS_RUNNING)->whereRaw('COALESCE(started_at, created_at) < ?', [$cutoff]));
        });
    }

    /**
     * Atomically fails stale open requests as `ai_timeout` (one conditional UPDATE, never read-then-write).
     * `$userId` scopes it to one owner. Returns the number of rows changed; logs the count and code only.
     */
    public static function expireStale(?int $userId = null): int
    {
        $query = static::query()->stale();

        if ($userId !== null) {
            $query->ownedBy($userId);
        }

        $count = $query->update([
            'status' => self::STATUS_FAILED,
            'error_code' => 'ai_timeout',
            'finished_at' => now(),
            'updated_at' => now(),
        ]);

        if ($count > 0) {
            Log::warning('Stale AI plan requests failed.', ['count' => $count, 'error_code' => 'ai_timeout', 'user_id' => $userId]);
        }

        return $count;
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
