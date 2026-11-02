<?php

namespace App\Models;

use App\Enums\Enums\PaymentMethod;
use App\Enums\Enums\PaymentStatus;
use App\Enums\Enums\SubscriptionAccountType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Payment extends Model
{
    /** Set explicitly by PaymentService; amounts are never mass-assigned from requests. */
    protected $guarded = ['*'];

    protected $hidden = ['evidence_path'];

    protected function casts(): array
    {
        return [
            'account_type' => SubscriptionAccountType::class,
            'status' => PaymentStatus::class,
            'method' => PaymentMethod::class,
            'duration_value' => 'integer',
            'price_minor' => 'integer',
            'discount_amount_minor' => 'integer',
            'discount_percent_bp' => 'integer',
            'discount_minor' => 'integer',
            'final_minor' => 'integer',
            'reported_amount_minor' => 'integer',
            'evidence_size' => 'integer',
            'transaction_date' => 'date',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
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

    public function discount(): BelongsTo
    {
        return $this->belongsTo(Discount::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function receipt(): HasOne
    {
        return $this->hasOne(Receipt::class);
    }

    public function hasEvidence(): bool
    {
        return $this->evidence_path !== null;
    }
}
