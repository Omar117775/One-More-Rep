<?php

namespace App\Models;

use App\Enums\Enums\ActivationItemKind;
use App\Enums\Enums\CoachService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One redeemable item (platform plan or coach service) of an admin-issued code. Plan data is a snapshot. */
class ActivationCodeItem extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'kind' => ActivationItemKind::class,
            'service' => CoachService::class,
            'duration_value' => 'integer',
            'price_minor' => 'integer',
            'redeemed_at' => 'datetime',
        ];
    }

    public function code(): BelongsTo
    {
        return $this->belongsTo(ActivationCode::class, 'activation_code_id');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'plan_id');
    }

    public function relationship(): BelongsTo
    {
        return $this->belongsTo(CoachTraineeRelationship::class, 'relationship_id');
    }
}
