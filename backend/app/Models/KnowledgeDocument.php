<?php

namespace App\Models;

use App\Enums\Enums\KnowledgeDocumentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One uploaded version of a knowledge source. Never mass assignable; the knowledge services are the only writers. */
class KnowledgeDocument extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'status' => KnowledgeDocumentStatus::class,
            'version' => 'integer',
            'byte_size' => 'integer',
            'page_count' => 'integer',
            'embedding_dims' => 'integer',
            'extracted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'indexed_at' => 'datetime',
            'superseded_at' => 'datetime',
        ];
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(KnowledgeSource::class, 'source_id')->withTrashed();
    }

    public function chunks(): HasMany
    {
        return $this->hasMany(KnowledgeChunk::class, 'document_id');
    }
}
