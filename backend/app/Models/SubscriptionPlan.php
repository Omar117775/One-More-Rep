<?php

namespace App\Models;

use App\Enums\Enums\SubscriptionAccountType;
use App\Enums\Enums\SubscriptionDurationUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SubscriptionPlan extends Model
{
    /** account_type, is_active and the audit user columns are set explicitly by SubscriptionPlanService. */
    protected $fillable = [
        'name',
        'description',
        'duration_unit',
        'duration_value',
        'price_minor',
        'currency',
    ];

    protected static function booted(): void
    {
        static::saving(function (SubscriptionPlan $plan): void {
            $plan->name_normalized = mb_strtolower(trim((string) $plan->name));
        });
    }

    protected function casts(): array
    {
        return [
            'account_type' => SubscriptionAccountType::class,
            'duration_unit' => SubscriptionDurationUnit::class,
            'duration_value' => 'integer',
            'price_minor' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class, 'plan_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
