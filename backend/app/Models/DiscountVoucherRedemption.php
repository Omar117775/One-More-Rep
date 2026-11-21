<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DiscountVoucherRedemption extends Model
{
    public const RESERVED = 'reserved';

    public const REDEEMED = 'redeemed';

    public const RELEASED = 'released';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'redeemed_at' => 'datetime',
            'released_at' => 'datetime',
        ];
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(DiscountVoucher::class, 'voucher_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
