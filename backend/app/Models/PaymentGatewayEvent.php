<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One received gateway callback. Written only by PaymentWebhookService. */
class PaymentGatewayEvent extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'hmac_valid' => 'boolean',
            'payload' => 'array',
            'received_at' => 'datetime',
            'next_attempt_at' => 'datetime',
        ];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
