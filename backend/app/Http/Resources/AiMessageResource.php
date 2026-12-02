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
    /** @return array{sources: list<array{type: string, label: string}>, nutrition_estimate: bool, has_suggestion: bool}|null */
    private function grounding(): ?array
    {
        $g = $this->knowledge['grounding'] ?? null;

        if (! is_array($g)) {
            return null;
        }

        return [
            'sources' => array_values(array_map(fn (array $s) => ['type' => (string) ($s['type'] ?? ''), 'label' => (string) ($s['label'] ?? '')], array_filter((array) ($g['sources'] ?? []), 'is_array'))),
            'nutrition_estimate' => (bool) ($g['nutrition_estimate'] ?? false),
            'has_suggestion' => (bool) ($g['has_suggestion'] ?? false),
        ];
    }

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
            'knowledge' => ($this->knowledge === null || ! array_key_exists('used', $this->knowledge)) ? null : [
                'used' => (bool) ($this->knowledge['used'] ?? false),
                'reason' => $this->knowledge['reason'] ?? null,
                'degraded' => (bool) ($this->knowledge['degraded'] ?? false),
            ],
            // Library grounding (additive): null, or the app records the answer was based on (labels are database values, never
            // model text), whether numbers are an estimate and whether the answer carries AI suggestions.
            'grounding' => $this->grounding(),
            'language' => $this->language,
            'disclaimer' => $assistantAnswer ? Refusals::disclaimer($this->language) : null,
            'created_at' => Iso::at($this->created_at),
        ];
    }
}
