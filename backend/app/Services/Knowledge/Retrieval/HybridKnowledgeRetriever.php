<?php

namespace App\Services\Knowledge\Retrieval;

use App\Models\KnowledgeChunk;
use App\Services\Knowledge\Contracts\Embedder;
use App\Services\Knowledge\Contracts\KnowledgeRetriever;
use App\Services\Knowledge\Contracts\VectorStore;
use App\Services\Knowledge\NullEmbedder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Hybrid retrieval over approved sources' active (indexed) documents only (KnowledgeChunk::active()).
 *  1. Keyword candidates: PostgreSQL full text (to_tsquery 'simple', prefix terms OR-ed, ranked by ts_rank, GIN-indexed),
 *     or LIKE on SQLite. Up to `candidates` (50).
 *  2. Vector scores (only when a real Embedder is bound; with the NullEmbedder retrieval is keyword-only, which is the
 *     normal mode and is not flagged `degraded`): query embedding against stored chunk embeddings. While the active corpus is at most
 *     `vector_scan_limit` chunks every embedding is scanned (this is what makes Arabic queries find English chunks, where
 *     keywords cannot match); above it only keyword candidates are reranked.
 *  3. Score = vector_weight * cosine + (1 - vector_weight) * keyword coverage (ranking); a chunk is kept when its cosine
 *     is >= min_score (measured with bge-m3: matching EN/AR pairs 0.49-0.57, unrelated 0.28-0.42). Without a vector
 *     (embeddings down, or a chunk of another embedding model) the score is keyword coverage alone, kept when >=
 *     min_keyword_score, and the result is flagged `degraded` only when the embedding call itself failed.
 * The query text is never logged.
 */
class HybridKnowledgeRetriever implements KnowledgeRetriever
{
    public function __construct(
        private readonly Embedder $embedder,
        private readonly VectorStore $vectors,
    ) {}

    public function retrieve(string $query, ?int $topK = null, ?int $embedTimeout = null): RetrievalResult
    {
        $topK = max(1, min($topK ?? (int) config('ai.knowledge.top_k', 4), 20));
        $cfg = (array) config('ai.knowledge');

        if (! KnowledgeChunk::query()->active()->exists()) {
            return new RetrievalResult([], false);
        }

        $terms = QueryTerms::of($query);
        $candidateIds = $this->keywordCandidates($terms, (int) $cfg['candidates']);

        $degraded = false;
        $cosines = [];
        $model = $this->embedder->model();
        $dims = $this->embedder->dimensions();

        // No embedding service: keyword-only retrieval (cross-language matches are weaker); not an error.
        if ($this->embedder instanceof NullEmbedder) {
            return new RetrievalResult($this->rank($candidateIds, $terms, [], $topK, $cfg), true, false);
        }

        try {
            $total = $this->vectors->countActive($model, $dims);

            if ($total === 0) {
                $degraded = true; // content exists but none of it is embedded with the current model
            } else {
                $vector = $this->embedder->embed(
                    [mb_substr($query, 0, 2000)],
                    2000,
                    max(1, $embedTimeout ?? (int) $cfg['query_timeout']),
                )[0];
                $scan = $total <= (int) $cfg['vector_scan_limit'];
                $cosines = $this->vectors->nearest($vector, $model, $dims, $scan ? $total : max(1, count($candidateIds)), $scan ? null : $candidateIds);
            }
        } catch (Throwable $e) {
            $degraded = true;
            $cosines = [];
            Log::info('Knowledge retrieval degraded to keywords.', ['reason' => class_basename($e)]);
        }

        $ids = array_values(array_unique(array_merge($candidateIds, array_slice(array_keys($cosines), 0, (int) $cfg['candidates']))));

        return new RetrievalResult($this->rank($ids, $terms, $cosines, $topK, $cfg), true, $degraded);
    }

    /**
     * @param  list<int>  $ids
     * @param  list<string>  $terms
     * @param  array<int, float>  $cosines
     * @return list<KnowledgeHit>
     */
    private function rank(array $ids, array $terms, array $cosines, int $topK, array $cfg): array
    {
        if ($ids === []) {
            return [];
        }

        $weight = min(1.0, max(0.0, (float) $cfg['vector_weight']));
        $chunks = KnowledgeChunk::query()->active()
            ->select(['id', 'document_id', 'page_start', 'page_end', 'heading', 'content', 'content_normalized'])
            ->whereIn('id', $ids)
            ->with('document.source')
            ->get();

        $scored = [];

        foreach ($chunks as $chunk) {
            $keyword = QueryTerms::coverage($terms, (string) $chunk->content_normalized);

            if (isset($cosines[$chunk->id])) {
                // Relevance gate on the cosine itself (a cross-language match has no keyword overlap, so a combined
                // gate would reject it); keyword coverage only boosts the ranking.
                $score = $weight * max(0.0, $cosines[$chunk->id]) + (1 - $weight) * $keyword;
                $passes = $cosines[$chunk->id] >= (float) $cfg['min_score'];
            } else {
                $score = $keyword;
                $passes = $keyword >= (float) $cfg['min_keyword_score'];
            }

            if ($passes) {
                $scored[] = [$score, $chunk];
            }
        }

        usort($scored, fn (array $a, array $b) => [$b[0], $a[1]->id] <=> [$a[0], $b[1]->id]);

        return array_map(function (array $pair): KnowledgeHit {
            [$score, $chunk] = $pair;
            $document = $chunk->document;
            $source = $document->source;

            return new KnowledgeHit(
                $chunk->id,
                $source->id,
                $source->title,
                $source->publisher,
                $source->license,
                $source->url,
                $document->version,
                $chunk->page_start,
                $chunk->page_end,
                $chunk->heading,
                $chunk->content,
                $score,
            );
        }, array_slice($scored, 0, $topK));
    }

    /**
     * @param  list<string>  $terms  letters and digits only (QueryTerms), so safe in a tsquery and in LIKE
     * @return list<int>
     */
    private function keywordCandidates(array $terms, int $limit): array
    {
        if ($terms === []) {
            return [];
        }

        $query = KnowledgeChunk::query()->active();

        if (DB::getDriverName() === 'pgsql') {
            $tsquery = implode(' | ', array_map(fn (string $t) => "'{$t}':*", $terms));
            $vector = "to_tsvector('simple', knowledge_chunks.content_normalized)";
            $query->whereRaw("{$vector} @@ to_tsquery('simple', ?)", [$tsquery])
                ->orderByRaw("ts_rank({$vector}, to_tsquery('simple', ?)) desc", [$tsquery]);
        } else {
            $query->where(function ($q) use ($terms) {
                foreach ($terms as $term) {
                    $q->orWhere('knowledge_chunks.content_normalized', 'like', '%'.$term.'%');
                }
            });
        }

        return $query->orderBy('knowledge_chunks.id')->limit($limit)->pluck('knowledge_chunks.id')->map(fn ($id) => (int) $id)->all();
    }
}
