<?php

namespace App\Models;

use App\Enums\Enums\CoachService;
use App\Enums\Enums\SubscriptionAccountType;
use App\Enums\Enums\SubscriptionDurationUnit;
use Illuminate\Database\Eloquent\Model;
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
        'includes_workout',
        'includes_nutrition',
        'payment_instructions',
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
            'service' => CoachService::class,
            'duration_unit' => SubscriptionDurationUnit::class,
            'duration_value' => 'integer',
            'price_minor' => 'integer',
            'is_active' => 'boolean',
            'includes_workout' => 'boolean',
            'includes_nutrition' => 'boolean',
        ];
    }

    /** A service plan (workout / nutrition coaching) never creates a platform subscription. */
    public function isServicePlan(): bool
    {
        return $this->service !== null;
    }

    /** A platform trainee plan (no coaching service): the only kind that has plan codes and feature flags. */
    public function isPlatformTraineePlan(): bool
    {
        return $this->service === null && $this->account_type === SubscriptionAccountType::TRAINEE;
    }

    /** Whole days for a days-based plan; null for months/years (whose length is calendar-dependent). */
    public function durationDays(): ?int
    {
        return $this->duration_unit === SubscriptionDurationUnit::DAYS ? $this->duration_value : null;
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class, 'plan_id');
    }
}
