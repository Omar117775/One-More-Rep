<?php

namespace App\Http\Resources;

use App\Models\AiMessage;
use App\Services\AI\Guard\Refusals;
use App\Support\Iso;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** `disclaimer` is the fixed safety text on assistant answers (not on refusals); `structured` is set for plan messages only. */
class AiMessageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $assistantAnswer = $this->role === AiMessage::ROLE_ASSISTANT && $this->kind !== AiMessage::KIND_REFUSAL;

        return [
            'id' => $this->id,
            'conversation_id' => $this->ai_conversation_id,
            'role' => $this->role,
            'kind' => $this->kind,
            'content' => $this->content,
            'structured' => $this->structured,
            // Nutrition Knowledge Base (additive). `sources` is [] unless the answer was grounded; `knowledge` is null when the
            // knowledge base was not consulted. Both are built from database metadata only, never from model text.
            'sources' => $this->knowledge['sources'] ?? [],
            'knowledge' => $this->knowledge === null ? null : [
                'used' => (bool) ($this->knowledge['used'] ?? false),
                'reason' => $this->knowledge['reason'] ?? null,
                'degraded' => (bool) ($this->knowledge['degraded'] ?? false),
            ],
            'language' => $this->language,
            'disclaimer' => $assistantAnswer ? Refusals::disclaimer($this->language) : null,
            'created_at' => Iso::at($this->created_at),
        ];
    }
}
