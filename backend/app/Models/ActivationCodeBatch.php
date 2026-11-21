<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A generated batch of plan-based activation codes (docs/architecture/PLAN_CODES.md). Written only by ActivationCodeBatchService. */
class ActivationCodeBatch extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'duration_value' => 'integer',
            'price_minor' => 'integer',
            'includes_workout' => 'boolean',
            'includes_nutrition' => 'boolean',
            'expires_at' => 'datetime',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'plan_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function codes(): HasMany
    {
        return $this->hasMany(ActivationCode::class, 'batch_id');
    }
}
