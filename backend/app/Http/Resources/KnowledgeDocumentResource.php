<?php

namespace App\Http\Resources;

use App\Support\Iso;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Admin view of a document version. The storage path is internal and never exposed. */
class KnowledgeDocumentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'source_id' => $this->source_id,
            'version' => $this->version,
            'reindex_of_id' => $this->reindex_of_id,
            'original_filename' => $this->original_filename,
            'sha256' => $this->sha256,
            'mime' => $this->mime,
            'byte_size' => $this->byte_size,
            'page_count' => $this->page_count,
            'status' => $this->status->value,
            'error' => $this->error,
            'embedding_model' => $this->embedding_model,
            'embedding_dims' => $this->embedding_dims,
            'chunk_count' => $this->whenCounted('chunks'),
            'extracted_at' => Iso::at($this->extracted_at),
            'reviewed_at' => Iso::at($this->reviewed_at),
            'indexed_at' => Iso::at($this->indexed_at),
            'superseded_at' => Iso::at($this->superseded_at),
            'created_at' => Iso::at($this->created_at),
        ];
    }
}
