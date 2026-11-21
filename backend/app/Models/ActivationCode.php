<?php

namespace App\Models;

use App\Enums\Enums\ActivationCodeSource;
use App\Enums\Enums\ActivationCodeState;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ActivationCode extends Model
{
    protected $guarded = ['*'];

    /** The hash is never serialised. */
    protected $hidden = ['code_hash', 'code_encrypted'];

    protected function casts(): array
    {
        return [
            'source' => ActivationCodeSource::class,
            'expires_at' => 'datetime',
            'redeemed_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'plan_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ActivationCodeItem::class)->orderBy('id');
    }

    public function activationRequest(): BelongsTo
    {
        return $this->belongsTo(ActivationRequest::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(ActivationCodeBatch::class, 'batch_id');
    }

    /** redeemed | revoked | expired | active, derived from timestamps (`active` = {@see ActivationCodeState::UNUSED}). */
    public function status(): string
    {
        $state = $this->state();

        return $state === ActivationCodeState::UNUSED ? 'active' : $state->value;
    }

    /** unused | redeemed | expired | revoked, derived from the columns. A NULL expiry never expires. */
    public function state(): ActivationCodeState
    {
        return match (true) {
            $this->redeemed_at !== null => ActivationCodeState::REDEEMED,
            $this->revoked_at !== null => ActivationCodeState::REVOKED,
            $this->expires_at !== null && $this->expires_at <= now() => ActivationCodeState::EXPIRED,
            default => ActivationCodeState::UNUSED,
        };
    }

    /** Restrict a query to one computed state. */
    public function scopeInState(Builder $query, ActivationCodeState $state, ?CarbonInterface $now = null): Builder
    {
        $now ??= now();

        return match ($state) {
            ActivationCodeState::REDEEMED => $query->whereNotNull('redeemed_at'),
            ActivationCodeState::REVOKED => $query->whereNull('redeemed_at')->whereNotNull('revoked_at'),
            ActivationCodeState::EXPIRED => $query->whereNull('redeemed_at')->whereNull('revoked_at')->whereNotNull('expires_at')->where('expires_at', '<=', $now),
            ActivationCodeState::UNUSED => $query->whereNull('redeemed_at')->whereNull('revoked_at')->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', $now)),
        };
    }
}
