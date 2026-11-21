<?php

namespace App\Models;

use App\Enums\Enums\SubscriptionAccountType;
use App\Enums\Enums\SubscriptionDurationUnit;
use App\Enums\Enums\SubscriptionSource;
use App\Enums\Enums\SubscriptionStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class Subscription extends Model
{
    /** Nothing is mass assignable: SubscriptionService sets every column explicitly. */
    protected $guarded = ['*'];

    /** Identity and snapshot columns are immutable; only status and cancel fields may change. */
    private const IMMUTABLE = [
        'plan_name', 'plan_account_type', 'duration_unit', 'duration_value', 'price_minor', 'currency',
        'user_id', 'account_type', 'starts_at', 'ends_at', 'source', 'granted_by', 'plan_id',
        'features_workout', 'features_nutrition',
    ];

    protected static function booted(): void
    {
        static::updating(function (Subscription $subscription): void {
            $changed = array_values(array_filter(
                self::IMMUTABLE,
                fn (string $field) => $subscription->isDirty($field),
            ));

            if ($subscription->isDirty('payment_id') && $subscription->getOriginal('payment_id') !== null) {
                $changed[] = 'payment_id';
            }

            if ($changed !== []) {
                throw new LogicException('Subscription fields are immutable: '.implode(', ', $changed));
            }
        });
    }

    protected function casts(): array
    {
        return [
            'account_type' => SubscriptionAccountType::class,
            'plan_account_type' => SubscriptionAccountType::class,
            'duration_unit' => SubscriptionDurationUnit::class,
            'duration_value' => 'integer',
            'price_minor' => 'integer',
            'features_workout' => 'boolean',
            'features_nutrition' => 'boolean',
            'status' => SubscriptionStatus::class,
            'source' => SubscriptionSource::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'canceled_at' => 'datetime',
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

    /**
     * Status derived from the timestamps, so it is correct even if the hourly sync has not run yet.
     */
    public function effectiveStatus(?CarbonInterface $at = null): SubscriptionStatus
    {
        $at ??= now();

        if ($this->status === SubscriptionStatus::CANCELED) {
            return SubscriptionStatus::CANCELED;
        }

        if ($this->ends_at <= $at) {
            return SubscriptionStatus::EXPIRED;
        }

        return $this->starts_at > $at ? SubscriptionStatus::SCHEDULED : SubscriptionStatus::ACTIVE;
    }
}
