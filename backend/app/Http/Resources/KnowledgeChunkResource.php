<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Admin chunk preview (full text, no embedding). */
class KnowledgeChunkResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'ordinal' => $this->ordinal,
            'page_start' => $this->page_start,
            'page_end' => $this->page_end,
            'heading' => $this->heading,
            'content' => $this->content,
            'token_estimate' => $this->token_estimate,
            'embedded' => $this->embedding !== null,
        ];
    }
}
