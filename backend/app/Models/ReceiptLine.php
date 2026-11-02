<?php

namespace App\Models;

use App\Enums\Enums\ReceiptLineKind;
use Illuminate\Database\Eloquent\Model;
use LogicException;

class ReceiptLine extends Model
{
    public $timestamps = false;

    protected $guarded = ['*'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Receipt lines are immutable.'));
        static::deleting(fn () => throw new LogicException('Receipt lines cannot be deleted.'));
    }

    protected function casts(): array
    {
        return ['kind' => ReceiptLineKind::class, 'amount_minor' => 'integer', 'position' => 'integer'];
    }
}
