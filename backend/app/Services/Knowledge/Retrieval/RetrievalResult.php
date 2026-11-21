<?php

namespace App\Services\Knowledge\Retrieval;

/**
 * @param  list<KnowledgeHit>  $hits
 * @param  bool  $hasContent  whether any approved, indexed chunk exists at all
 * @param  bool  $degraded  keyword-only because the embedding service was unavailable
 */
final class RetrievalResult
{
    /** @param  list<KnowledgeHit>  $hits */
    public function __construct(
        public readonly array $hits,
        public readonly bool $hasContent,
        public readonly bool $degraded = false,
    ) {}
}
