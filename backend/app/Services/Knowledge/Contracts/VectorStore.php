<?php

namespace App\Services\Knowledge\Contracts;

/**
 * Nearest-neighbour search over ACTIVE chunk embeddings. The PHP implementation scans and ranks cosine similarity;
 * a pgvector implementation can replace it without touching the retriever (docs: NUTRITION_KNOWLEDGE_BASE.md).
 */
interface VectorStore
{
    /** Number of active chunks that carry an embedding of this model and dimension. */
    public function countActive(string $model, int $dims): int;

    /**
     * @param  list<float>  $query
     * @param  list<int>|null  $restrictToIds  null = every active chunk
     * @return array<int, float> chunk id => cosine similarity, best first, at most $limit entries
     */
    public function nearest(array $query, string $model, int $dims, int $limit, ?array $restrictToIds = null): array;
}
