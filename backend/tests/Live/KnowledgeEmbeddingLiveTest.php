<?php

namespace Tests\Live;

use App\Models\KnowledgeChunk;
use App\Services\Knowledge\Contracts\Embedder;
use App\Services\Knowledge\Contracts\KnowledgeRetriever;
use App\Services\Knowledge\EmbeddingCodec;
use App\Services\Knowledge\OllamaEmbedder;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\CreatesKnowledge;
use Tests\Feature\FeatureTestCase;

/**
 * Opt-in live check against the REAL local Ollama (127.0.0.1:11434, bge-m3). Skipped unless OLLAMA_LIVE_TESTS=1 and not part
 * of the default suites (tests/Live is in no phpunit suite). Uses the in-memory SQLite database from phpunit.xml with three
 * SYNTHETIC English fixture chunks; the development database is never touched.
 *
 *   OLLAMA_LIVE_TESTS=1 vendor/bin/phpunit tests/Live/KnowledgeEmbeddingLiveTest.php
 */
#[Group('ollama-live')]
class KnowledgeEmbeddingLiveTest extends FeatureTestCase
{
    use CreatesKnowledge;

    protected function setUp(): void
    {
        if (getenv('OLLAMA_LIVE_TESTS') !== '1') {
            $this->markTestSkipped('Set OLLAMA_LIVE_TESTS=1 to run the live bge-m3 embedding test.');
        }

        parent::setUp();

        Cache::flush();
        config([
            'ai.knowledge.enabled' => true, 'ai.knowledge.embed_model' => 'bge-m3', 'ai.knowledge.dims' => 1024,
            'ai.ollama.base_url' => 'http://127.0.0.1:11434', 'ai.ollama.queue_wait_ms' => 0, 'ai.knowledge.query_timeout' => 90,
        ]);
        $this->app->bind(Embedder::class, OllamaEmbedder::class);
    }

    public function test_an_arabic_query_retrieves_the_matching_english_chunk(): void
    {
        $texts = [
            'Test fixture: protein intake supports muscle repair and growth after resistance training.',
            'Test fixture: drinking enough water through the day supports hydration and exercise performance.',
            'Test fixture: a regular sleep schedule supports recovery and energy levels.',
        ];

        $vectors = $this->app->make(Embedder::class)->embed($texts, 0, 120);
        $this->assertCount(3, $vectors);
        $this->assertCount(1024, $vectors[0]);

        $document = $this->makeDocument($this->makeSource(), $texts, 'indexed', [], false);
        foreach (KnowledgeChunk::query()->where('document_id', $document->id)->orderBy('ordinal')->get() as $i => $chunk) {
            $chunk->forceFill(['embedding' => EmbeddingCodec::encode($vectors[$i])])->save();
        }

        $result = $this->app->make(KnowledgeRetriever::class)->retrieve('كم جرام بروتين احتاج يوميا لبناء العضلات؟', 3, 120);

        fwrite(STDERR, "\n[live] degraded=".json_encode($result->degraded).' hits='.json_encode(array_map(fn ($h) => [$h->chunkId, round($h->score, 3)], $result->hits))."\n");

        $this->assertFalse($result->degraded);
        $this->assertNotEmpty($result->hits);
        $this->assertStringContainsString('protein intake', $result->hits[0]->content);
    }
}
