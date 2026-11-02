<?php

namespace App\Models;

use App\Enums\Enums\DiscountType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Discount extends Model
{
    /** Set explicitly by DiscountService. */
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'type' => DiscountType::class,
            'amount_minor' => 'integer',
            'percent_bp' => 'integer',
            'valid_from' => 'datetime',
            'valid_until' => 'datetime',
            'consumed_at' => 'datetime',
            'revoked_at' => 'datetime',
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

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}
