<?php

namespace App\Services\Knowledge\Contracts;

use App\Services\Knowledge\Retrieval\RetrievalResult;

interface KnowledgeRetriever
{
    /** Ranked, threshold-filtered chunks of approved sources. Never throws because embeddings are unavailable (degrades). */
    public function retrieve(string $query, ?int $topK = null, ?int $embedTimeout = null): RetrievalResult;
}
