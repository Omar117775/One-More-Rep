<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivationCode extends Model
{
    protected $guarded = ['*'];

    /** The hash is never serialised. */
    protected $hidden = ['code_hash'];

    protected function casts(): array
    {
        return [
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

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /** redeemed | revoked | expired | active, derived from timestamps. */
    public function status(): string
    {
        return match (true) {
            $this->redeemed_at !== null => 'redeemed',
            $this->revoked_at !== null => 'revoked',
            $this->expires_at <= now() => 'expired',
            default => 'active',
        };
    }
}
