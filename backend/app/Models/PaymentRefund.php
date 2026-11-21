<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A refund or void of a gateway payment. Written only by RefundService / PaymentWebhookService; `succeeded` is set
 * only by a verified provider callback.
 */
class PaymentRefund extends Model
{
    public const KIND_REFUND = 'refund';

    public const KIND_VOID = 'void';

    public const REQUESTED = 'requested';

    public const PENDING = 'pending';

    public const SUCCEEDED = 'succeeded';

    public const FAILED = 'failed';

    /** Statuses that hold part of the payment amount (counted against the cap). */
    public const ACTIVE = [self::REQUESTED, self::PENDING, self::SUCCEEDED];

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'provider_response' => 'array',
            'confirmed_at' => 'datetime',
        ];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
