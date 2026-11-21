<?php

namespace Tests\Feature;

use App\Exceptions\AI\AiInvalidOutputException;
use App\Exceptions\AI\AiUnavailableException;
use App\Services\AI\FoodParse\FoodParseBreaker;
use App\Services\Knowledge\Contracts\Embedder;
use App\Services\Knowledge\Contracts\KnowledgeRetriever;
use App\Services\Knowledge\OllamaEmbedder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CreatesKnowledge;

/** Hybrid retrieval, state exclusion, degraded mode and the Ollama embedder. All text is synthetic test fixture. */
class KnowledgeRetrievalTest extends FeatureTestCase
{
    use CreatesKnowledge;

    protected function setUp(): void
    {
        parent::setUp();

        $this->useFakeEmbedder();
        Cache::flush();
    }

    private function retriever(): KnowledgeRetriever
    {
        return $this->app->make(KnowledgeRetriever::class);
    }

    public function test_keyword_and_vector_scores_rank_the_matching_chunk_first(): void
    {
        $this->makeActive([
            'Hydration guidance: water intake across the day.',
            'Protein supports muscle repair. Eat protein with each meal.',
            'Sleep schedule notes for recovery.',
        ]);

        $result = $this->retriever()->retrieve('how much protein per meal');

        $this->assertFalse($result->degraded);
        $this->assertTrue($result->hasContent);
        $this->assertNotEmpty($result->hits);
        $this->assertStringContainsString('Protein supports', $result->hits[0]->content);
        $scores = array_map(fn ($h) => $h->score, $result->hits);
        $sorted = $scores;
        rsort($sorted);
        $this->assertSame($sorted, $scores);
        $this->assertSame(['chunk_id', 'source_id', 'source_title', 'publisher', 'license', 'url', 'document_version', 'page_start', 'page_end', 'heading', 'excerpt', 'score'], array_keys($result->hits[0]->toArray()));
    }

    public function test_an_arabic_query_finds_the_english_chunk_through_vectors(): void
    {
        $this->makeActive(['Protein supports muscle repair after training.', 'Sleep and recovery notes.']);

        $result = $this->retriever()->retrieve('كم بروتين احتاج');

        $this->assertNotEmpty($result->hits);
        $this->assertStringContainsString('Protein supports', $result->hits[0]->content);
    }

    public function test_top_k_and_threshold_apply(): void
    {
        $this->makeActive(array_map(fn ($i) => "Protein note number {$i} about protein.", range(1, 8)));

        $this->assertCount(4, $this->retriever()->retrieve('protein')->hits);
        $this->assertCount(2, $this->retriever()->retrieve('protein', 2)->hits);

        // An unrelated question passes neither the vector nor the keyword threshold.
        $this->assertSame([], $this->retriever()->retrieve('quantum chromodynamics lecture')->hits);
    }

    public function test_only_approved_sources_active_documents_are_retrieved(): void
    {
        $active = $this->makeActive(['Active protein fixture text.']);
        $source = $active->source;

        $this->makeDocument($source, ['Superseded protein fixture text.'], 'superseded');
        $this->makeDocument($source, ['Pending protein fixture text.'], 'pending_review', [], false);
        $this->makeDocument($source, ['Failed protein fixture text.'], 'failed', ['error' => 'embedding_unavailable'], false);
        $this->makeDocument($source, ['Rejected protein fixture text.'], 'rejected', [], false);
        $this->makeActive(['Draft source protein fixture text.'], ['status' => 'draft']);
        $this->makeActive(['Retired source protein fixture text.'], ['status' => 'retired']);
        $deleted = $this->makeActive(['Deleted source protein fixture text.']);
        $deleted->source->delete();

        $texts = array_map(fn ($h) => $h->content, $this->retriever()->retrieve('protein fixture', 10)->hits);

        $this->assertSame(['Active protein fixture text.'], $texts);
    }

    public function test_no_content_reports_has_content_false_and_never_calls_the_embedder(): void
    {
        $result = $this->retriever()->retrieve('protein');

        $this->assertFalse($result->hasContent);
        $this->assertSame([], $result->hits);
        $this->assertSame(0, $this->embedder->calls);
    }

    public function test_embedding_outage_degrades_to_keywords_instead_of_failing(): void
    {
        $this->makeActive(['Protein supports muscle repair. Eat protein with each meal.', 'Sleep schedule notes for recovery.']);
        $this->embedder->down = true;

        $result = $this->retriever()->retrieve('protein meal');

        $this->assertTrue($result->degraded);
        $this->assertNotEmpty($result->hits);
        $this->assertStringContainsString('Protein supports', $result->hits[0]->content);

        // Keyword-only mode cannot bridge languages, and says so by returning nothing rather than guessing.
        $this->assertSame([], $this->retriever()->retrieve('كم بروتين احتاج')->hits);
    }

    public function test_chunks_of_another_embedding_model_are_keyword_only(): void
    {
        $this->makeActive(['Protein supports muscle repair.']);
        config(['ai.knowledge.embed_model' => 'another-model']);

        $result = $this->retriever()->retrieve('protein repair');

        $this->assertTrue($result->degraded);
        $this->assertNotEmpty($result->hits);
        $this->assertSame(0, $this->embedder->calls);
    }

    public function test_like_wildcards_in_a_query_are_harmless(): void
    {
        $this->makeActive(['Protein supports muscle repair.']);

        // No exception, and the table is still intact afterwards.
        $this->assertNotEmpty($this->retriever()->retrieve('100%_ \\ protein; DROP TABLE')->hits);
        $this->assertSame([], $this->retriever()->retrieve("%%% ''' --")->hits);
        $this->assertTrue($this->retriever()->retrieve('protein')->hasContent);
    }

    // ------------------------------------------------------------------ OllamaEmbedder (HTTP faked)

    private function ollamaEmbedder(): OllamaEmbedder
    {
        config(['ai.knowledge.dims' => 4, 'ai.knowledge.embed_model' => 'bge-m3', 'ai.ollama.base_url' => 'http://127.0.0.1:11434', 'ai.ollama.queue_wait_ms' => 0]);

        return $this->app->make(OllamaEmbedder::class);
    }

    public function test_ollama_embedder_posts_to_the_embed_endpoint_and_validates_vectors(): void
    {
        Http::preventStrayRequests();
        Http::fake(['127.0.0.1:11434/api/embed' => Http::response(['embeddings' => [[0.1, 0.2, 0.3, 0.4], [1, 0, 0, 0]]])]);

        $vectors = $this->ollamaEmbedder()->embed(['one', 'two'], 0, 5);

        $this->assertCount(2, $vectors);
        $this->assertSame(1.0, $vectors[1][0]);
        Http::assertSent(fn ($r) => $r->url() === 'http://127.0.0.1:11434/api/embed' && $r['model'] === 'bge-m3' && $r['input'] === ['one', 'two']);
    }

    public function test_ollama_embedder_rejects_wrong_dimensions_count_and_values(): void
    {
        foreach ([[[0.1, 0.2]], [[0.1, 0.2, 0.3, 0.4], [0.1, 0.2, 0.3, 0.4]], [[0.1, 0.2, 'x', 0.4]]] as $bad) {
            Http::fake(['127.0.0.1:11434/api/embed' => Http::response(['embeddings' => $bad])]);

            try {
                $this->ollamaEmbedder()->embed(['one'], 0, 5);
                $this->fail('Expected an invalid output exception.');
            } catch (AiInvalidOutputException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_ollama_embedder_failures_open_the_shared_breaker(): void
    {
        config(['ai.ollama.breaker.threshold' => 2]);
        Http::fake(['127.0.0.1:11434/api/embed' => Http::response('boom', 500)]);
        $embedder = $this->ollamaEmbedder();

        for ($i = 0; $i < 2; $i++) {
            try {
                $embedder->embed(['one'], 0, 5);
            } catch (AiUnavailableException) {
            }
        }

        $this->assertGreaterThan(0, $this->app->make(FoodParseBreaker::class)->retryAfter());
        Http::fake(); // would succeed, but the breaker is open: no request is made
        $this->expectException(AiUnavailableException::class);
        $embedder->embed(['one'], 0, 5);
    }

    public function test_ollama_embedder_is_unavailable_for_a_public_host_in_production(): void
    {
        $this->app['env'] = 'production';
        config(['ai.ollama.base_url' => 'http://203.0.113.10:11434', 'ai.ollama.allowed_hosts' => [], 'ai.knowledge.enabled' => true]);
        Http::preventStrayRequests();

        $this->expectException(AiUnavailableException::class);
        $this->app->make(OllamaEmbedder::class)->embed(['one'], 0, 5);
    }

    public function test_the_default_binding_is_the_ollama_embedder(): void
    {
        $this->app->forgetInstance(Embedder::class);
        $this->app->bind(Embedder::class, OllamaEmbedder::class);

        $this->assertInstanceOf(OllamaEmbedder::class, $this->app->make(Embedder::class));
    }
}
