<?php

namespace App\Models;

use App\Enums\Enums\KnowledgeSourceStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A publication in the Nutrition Knowledge Base. Never mass assignable; KnowledgeSourceService is the only writer. */
class KnowledgeSource extends Model
{
    use SoftDeletes;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'status' => KnowledgeSourceStatus::class,
            'approved_at' => 'datetime',
            'retired_at' => 'datetime',
        ];
    }

    public function documents(): HasMany
    {
        return $this->hasMany(KnowledgeDocument::class, 'source_id');
    }
}
