<?php

namespace App\Services\Knowledge;

use App\Exceptions\AI\AiInvalidOutputException;
use App\Exceptions\AI\AiTimeoutException;
use App\Exceptions\AI\AiUnavailableException;
use App\Services\AI\AiProviderFactory;
use App\Services\AI\FoodParse\FoodParseBreaker;
use App\Services\AI\OllamaSlot;
use App\Services\Knowledge\Contracts\Embedder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Local embeddings through Ollama `/api/embed` (bge-m3, 1024 dims). Reuses the AI layer's guards: the base URL passes the
 * production private-host check (AiProviderFactory::ollamaBaseUrl), calls take a slot of the shared OllamaSlot
 * semaphore, and connection failures feed the shared circuit breaker. Independent of `ai.provider` (chat may use another
 * provider). Never logs texts or vectors.
 */
class OllamaEmbedder implements Embedder
{
    public function __construct(
        private readonly AiProviderFactory $factory,
        private readonly FoodParseBreaker $breaker,
        private readonly OllamaSlot $slots,
    ) {}

    public function model(): string
    {
        return (string) config('ai.knowledge.embed_model', 'bge-m3');
    }

    public function dimensions(): int
    {
        return (int) config('ai.knowledge.dims', 1024);
    }

    public function embed(array $texts, int $waitMs, int $timeout): array
    {
        if ($texts === []) {
            return [];
        }

        $base = $this->factory->ollamaBaseUrl();

        if ($base === null || ! config('ai.knowledge.enabled')) {
            throw new AiUnavailableException('Embeddings are not available.');
        }

        $wait = $this->breaker->retryAfter();
        if ($wait > 0) {
            throw new AiUnavailableException('Embeddings are recovering.', $wait);
        }

        $lock = $this->slots->acquire($waitMs, $timeout + 15);

        try {
            $response = Http::withoutRedirecting()->timeout(max(1, $timeout))->acceptJson()->asJson()->post($base.'/api/embed', [
                'model' => $this->model(),
                'input' => array_values($texts),
                'keep_alive' => (string) config('ai.ollama.keep_alive', '5m'),
            ]);
        } catch (ConnectionException $e) {
            if (str_contains(strtolower($e->getMessage()), 'timed out') || str_contains($e->getMessage(), 'cURL error 28')) {
                throw new AiTimeoutException('Embedding timed out.');
            }
            $this->breaker->recordFailure();

            throw new AiUnavailableException('Embeddings are not available.');
        } finally {
            $lock->release();
        }

        if ($response->serverError()) {
            $this->breaker->recordFailure();

            throw new AiUnavailableException('Embeddings are not available.');
        }

        if (! $response->successful()) {
            throw new AiUnavailableException('Embeddings are not available.');
        }

        $this->breaker->recordSuccess();

        return $this->validated($response->json('embeddings'), count($texts));
    }

    /** @return list<list<float>> */
    private function validated(mixed $embeddings, int $expected): array
    {
        if (! is_array($embeddings) || count($embeddings) !== $expected) {
            throw new AiInvalidOutputException('Embedding service returned an invalid answer.');
        }

        $dims = $this->dimensions();
        $out = [];

        foreach ($embeddings as $vector) {
            if (! is_array($vector) || count($vector) !== $dims) {
                throw new AiInvalidOutputException('Embedding service returned an invalid answer.');
            }

            $clean = [];
            foreach ($vector as $value) {
                if (! is_int($value) && ! is_float($value) || ! is_finite((float) $value)) {
                    throw new AiInvalidOutputException('Embedding service returned an invalid answer.');
                }
                $clean[] = (float) $value;
            }

            $out[] = $clean;
        }

        return $out;
    }
}
