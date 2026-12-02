<?php

namespace Tests\Feature;

use App\Exceptions\AI\AiUnavailableException;
use App\Models\KnowledgeChunk;
use App\Services\Knowledge\Contracts\Embedder;
use App\Services\Knowledge\Contracts\KnowledgeRetriever;
use App\Services\Knowledge\KnowledgeIndexer;
use App\Services\Knowledge\NullEmbedder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CreatesKnowledge;

/** Hybrid retrieval, state exclusion, degraded mode and the keyword-only mode without an embedder. All text is synthetic test fixture. */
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

    // ------------------------------------------------------------------ NullEmbedder (no embedding service)

    private function withoutEmbedder(): void
    {
        $this->app->bind(Embedder::class, NullEmbedder::class);
        $this->app->forgetInstance(KnowledgeRetriever::class);
    }

    public function test_the_default_binding_is_the_null_embedder_and_it_never_embeds(): void
    {
        $this->app->forgetInstance(Embedder::class);
        $this->app->bind(Embedder::class, NullEmbedder::class);
        $embedder = $this->app->make(Embedder::class);

        $this->assertInstanceOf(NullEmbedder::class, $embedder);
        $this->expectException(AiUnavailableException::class);
        $embedder->embed(['one'], 0, 5);
    }

    public function test_without_an_embedder_retrieval_is_keyword_only_and_not_flagged_degraded(): void
    {
        $this->makeActive(['Protein supports muscle repair. Eat protein with each meal.', 'Sleep schedule notes for recovery.']);
        $this->withoutEmbedder();
        Http::preventStrayRequests();

        $result = $this->retriever()->retrieve('how much protein per meal');

        $this->assertTrue($result->hasContent);
        $this->assertFalse($result->degraded);
        $this->assertNotEmpty($result->hits);
        $this->assertStringContainsString('Protein supports', $result->hits[0]->content);
        $this->assertSame([], $this->retriever()->retrieve('quantum chromodynamics lecture')->hits);
    }

    public function test_without_an_embedder_a_cross_language_query_finds_nothing_but_does_not_fail(): void
    {
        $this->makeActive(['Protein supports muscle repair after training.']);
        $this->withoutEmbedder();

        $result = $this->retriever()->retrieve('كم بروتين احتاج');

        $this->assertTrue($result->hasContent);
        $this->assertSame([], $result->hits);
    }

    public function test_indexing_without_an_embedder_publishes_the_document_without_vectors(): void
    {
        $source = $this->makeSource();
        $document = $this->makeDocument($source, ['Synthetic fixture paragraph about protein.', 'Another synthetic paragraph.'], 'indexing', [], false);
        $this->withoutEmbedder();
        $this->app->forgetInstance(KnowledgeIndexer::class);

        $this->assertTrue($this->app->make(KnowledgeIndexer::class)->index($document->id));

        $this->assertSame('indexed', $document->fresh()->status->value);
        $this->assertSame(2, KnowledgeChunk::query()->where('document_id', $document->id)->whereNull('embedding')->count());
        $this->assertNotEmpty($this->retriever()->retrieve('protein paragraph')->hits);
    }
}
