<?php

namespace App\Models;

use App\Enums\Enums\KnowledgeDocumentStatus;
use App\Enums\Enums\KnowledgeSourceStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A retrievable piece of text. Never mass assignable. */
class KnowledgeChunk extends Model
{
    protected $guarded = ['*'];

    protected $hidden = ['embedding'];

    /**
     * The ONLY retrievable chunks: indexed (active) document of an approved, non-deleted source. Retired sources,
     * unapproved sources, superseded/failed/rejected versions are all excluded here, in one place.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereHas('document', fn (Builder $d) => $d
            ->where('status', KnowledgeDocumentStatus::INDEXED->value)
            ->whereHas('source', fn (Builder $s) => $s->where('status', KnowledgeSourceStatus::APPROVED->value)->whereNull('deleted_at')));
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(KnowledgeDocument::class, 'document_id');
    }
}
