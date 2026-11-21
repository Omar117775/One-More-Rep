<?php

namespace App\Services\Knowledge;

use App\Services\Knowledge\Contracts\KnowledgeRetriever;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Retrieval for one Spartan AI chat turn. Never fails the turn: any retrieval problem becomes `used: false` with a
 * reason. Returns null only when the feature is switched off (the chat contract then carries no knowledge fields).
 */
class KnowledgeGrounding
{
    public function __construct(private readonly KnowledgeRetriever $retriever) {}

    public function prepare(string $question, int $remainingSeconds = 8): ?GroundedContext
    {
        if (! config('ai.knowledge.enabled')) {
            return null;
        }

        try {
            $result = $this->retriever->retrieve($question, null, max(1, min($remainingSeconds, (int) config('ai.knowledge.query_timeout', 8))));
        } catch (Throwable $e) {
            Log::warning('Knowledge retrieval failed.', ['reason' => class_basename($e)]);

            return GroundedContext::unused('retrieval_error');
        }

        if (! $result->hasContent) {
            return GroundedContext::unused('no_approved_source');
        }

        // Fit as many hits as the prompt budget allows (in rank order); only those are "provided" and ever listed as sources.
        $budget = (int) config('ai.knowledge.max_context_chars', 3600);
        $provided = [];

        foreach ($result->hits as $hit) {
            $length = mb_strlen($hit->content);

            if ($length > $budget) {
                if ($provided !== [] || $budget < 300) {
                    break;
                }
                $hit = new Retrieval\KnowledgeHit(
                    $hit->chunkId, $hit->sourceId, $hit->sourceTitle, $hit->publisher, $hit->license, $hit->url, $hit->documentVersion,
                    $hit->pageStart, $hit->pageEnd, $hit->heading, rtrim(mb_substr($hit->content, 0, $budget)), $hit->score,
                );
                $length = mb_strlen($hit->content);
            }

            $provided[] = $hit;
            $budget -= $length;
        }

        if ($provided === []) {
            return GroundedContext::unused('no_relevant_source', $result->degraded);
        }

        return new GroundedContext(true, null, $result->degraded, $provided);
    }
}
