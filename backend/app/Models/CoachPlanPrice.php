<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Coach-specific override of a global service plan (append-only). A change inserts a new row; only the
 * deactivation stamp of an old row may be updated. Rows are never deleted.
 */
class CoachPlanPrice extends Model
{
    protected $guarded = ['*'];

    private const MUTABLE = ['deactivated_at', 'deactivated_by', 'updated_at'];

    protected static function booted(): void
    {
        static::updating(function (CoachPlanPrice $row): void {
            $illegal = array_diff(array_keys($row->getDirty()), self::MUTABLE);

            if ($illegal !== []) {
                throw new LogicException('Coach plan prices are append-only: '.implode(', ', $illegal));
            }
        });
        static::deleting(fn () => throw new LogicException('Coach plan prices cannot be deleted.'));
    }

    protected function casts(): array
    {
        return [
            'price_minor' => 'integer',
            'is_available' => 'boolean',
            'deactivated_at' => 'datetime',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('deactivated_at');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'plan_id');
    }

    public function coach(): BelongsTo
    {
        return $this->belongsTo(User::class, 'coach_id');
    }
}
