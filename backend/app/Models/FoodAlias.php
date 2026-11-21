<?php

namespace App\Models;

use App\Enums\Enums\AliasLocale;
use App\Enums\Enums\AliasSource;
use App\Enums\Enums\AliasStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FoodAlias extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'locale' => AliasLocale::class,
            'status' => AliasStatus::class,
            'source' => AliasSource::class,
            'reviewed_at' => 'datetime',
        ];
    }

    public function isApproved(): bool
    {
        return $this->status === AliasStatus::APPROVED;
    }

    public function food(): BelongsTo
    {
        return $this->belongsTo(Food::class);
    }
}
