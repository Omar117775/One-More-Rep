<?php

namespace App\Services\Knowledge;

use App\Exceptions\AI\AiUnavailableException;
use App\Services\Knowledge\Contracts\Embedder;

/**
 * No embedding service (the current runtime): indexing stores chunks without vectors and retrieval is keyword-only.
 * Binding a real Embedder later restores hybrid (cross-language) retrieval without touching the callers.
 */
class NullEmbedder implements Embedder
{
    public function model(): string
    {
        return 'none';
    }

    public function dimensions(): int
    {
        return 0;
    }

    public function embed(array $texts, int $waitMs, int $timeout): array
    {
        throw new AiUnavailableException('Embeddings are not available.');
    }
}
