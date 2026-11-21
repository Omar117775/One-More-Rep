<?php

namespace App\Models;

use App\Enums\Enums\CoachService;
use App\Enums\Enums\EntitlementSource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A service entitlement (workout / nutrition) of one coach relationship for one period. */
class ServiceEntitlement extends Model
{
    /** Nothing is mass assignable: the entitlement service sets every column explicitly. */
    protected $guarded = ['*'];

    protected $table = 'relationship_services';

    protected function casts(): array
    {
        return [
            'service' => CoachService::class,
            'source' => EntitlementSource::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function relationship(): BelongsTo
    {
        return $this->belongsTo(CoachTraineeRelationship::class, 'relationship_id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /** Not revoked and covering the instant (default: now). */
    public function scopeLive(Builder $query, $at = null): Builder
    {
        $at ??= now();

        return $query->whereNull('revoked_at')
            ->where('starts_at', '<=', $at)
            ->where(fn (Builder $q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $at));
    }

    public function isLive($at = null): bool
    {
        $at ??= now();

        return $this->revoked_at === null
            && $this->starts_at <= $at
            && ($this->ends_at === null || $this->ends_at > $at);
    }
}
