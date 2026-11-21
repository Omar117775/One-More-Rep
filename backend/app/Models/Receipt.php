<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

/** Immutable once inserted (also enforced by a PostgreSQL trigger). Voiding adds a ReceiptVoid row. */
class Receipt extends Model
{
    public $timestamps = false;

    protected $guarded = ['*'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Receipts are immutable.'));
        static::deleting(fn () => throw new LogicException('Receipts cannot be deleted.'));
    }

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'sequence' => 'integer',
            'duration_value' => 'integer',
            'total_minor' => 'integer',
            'issued_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(ReceiptLine::class)->orderBy('position');
    }

    public function void(): HasOne
    {
        return $this->hasOne(ReceiptVoid::class);
    }
}
