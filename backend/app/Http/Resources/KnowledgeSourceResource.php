<?php

namespace App\Http\Resources;

use App\Support\Iso;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Admin view of a knowledge source (documents only when loaded). */
class KnowledgeSourceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'publisher' => $this->publisher,
            'authors' => $this->authors,
            'url' => $this->url,
            'license' => $this->license,
            'rights_note' => $this->rights_note,
            'language' => $this->language,
            'status' => $this->status->value,
            'approved_at' => Iso::at($this->approved_at),
            'retired_at' => Iso::at($this->retired_at),
            'created_at' => Iso::at($this->created_at),
            'documents' => KnowledgeDocumentResource::collection($this->whenLoaded('documents')),
        ];
    }
}
