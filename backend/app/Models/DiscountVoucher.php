<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Code-based percentage voucher (docs/architecture/PAYMENTS.md). Written only by DiscountVoucherService. */
class DiscountVoucher extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'percent_bp' => 'integer',
            'max_redemptions' => 'integer',
            'redeemed_count' => 'integer',
            'is_active' => 'boolean',
            'valid_from' => 'datetime',
            'valid_until' => 'datetime',
            'deactivated_at' => 'datetime',
        ];
    }

    public function trainee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'trainee_id');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'plan_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function deactivator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deactivated_by');
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(DiscountVoucherRedemption::class, 'voucher_id');
    }
}
