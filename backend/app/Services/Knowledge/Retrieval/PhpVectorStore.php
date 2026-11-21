<?php

namespace App\Services\Knowledge\Retrieval;

use App\Enums\Enums\KnowledgeDocumentStatus;
use App\Enums\Enums\KnowledgeSourceStatus;
use App\Services\Knowledge\Contracts\VectorStore;
use App\Services\Knowledge\EmbeddingCodec;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Brute-force cosine over the active chunks (portable: PostgreSQL and SQLite). Rows are streamed and only the best
 * `$limit` scores are kept, so memory stays flat. Chunks of a document embedded with another model or dimension are
 * skipped: those vectors are not comparable with the query.
 */
class PhpVectorStore implements VectorStore
{
    public function countActive(string $model, int $dims): int
    {
        return $this->base($model, $dims)->count();
    }

    public function nearest(array $query, string $model, int $dims, int $limit, ?array $restrictToIds = null): array
    {
        if ($restrictToIds === []) {
            return [];
        }

        $best = [];
        $builder = $this->base($model, $dims)->select('knowledge_chunks.id', 'knowledge_chunks.embedding');

        if ($restrictToIds !== null) {
            $builder->whereIn('knowledge_chunks.id', $restrictToIds);
        }

        $builder->orderBy('knowledge_chunks.id')->chunk(300, function ($rows) use (&$best, $query, $limit) {
            foreach ($rows as $row) {
                $vector = EmbeddingCodec::decode($row->embedding);

                if ($vector === null) {
                    continue;
                }

                $best[(int) $row->id] = EmbeddingCodec::cosine($query, $vector);
            }

            arsort($best);
            $best = array_slice($best, 0, $limit, true);
        });

        arsort($best);

        return $best;
    }

    private function base(string $model, int $dims): Builder
    {
        return DB::table('knowledge_chunks')
            ->join('knowledge_documents', 'knowledge_documents.id', '=', 'knowledge_chunks.document_id')
            ->join('knowledge_sources', 'knowledge_sources.id', '=', 'knowledge_documents.source_id')
            ->where('knowledge_documents.status', KnowledgeDocumentStatus::INDEXED->value)
            ->where('knowledge_documents.embedding_model', $model)
            ->where('knowledge_documents.embedding_dims', $dims)
            ->where('knowledge_sources.status', KnowledgeSourceStatus::APPROVED->value)
            ->whereNull('knowledge_sources.deleted_at')
            ->whereNotNull('knowledge_chunks.embedding');
    }
}
