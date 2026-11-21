<?php

namespace Tests\Support;

use App\Exceptions\AI\AiUnavailableException;
use App\Services\Knowledge\Contracts\Embedder;

/**
 * Deterministic test embedder (8 dims). A text's vector counts topic words, so texts about the same topic are close
 * and an Arabic text about a topic is close to an English one (the same dimension). Never touches the network.
 */
class FakeEmbedder implements Embedder
{
    /** Topic dimension => words (lowercase; Arabic written in the TextNormalizer form is not needed: plain contains). */
    public const TOPICS = [
        0 => ['protein', 'بروتين'],
        1 => ['water', 'hydration', 'ماء', 'سوائل'],
        2 => ['fiber', 'fibre', 'الياف', 'ألياف'],
        3 => ['sleep', 'نوم'],
        4 => ['sodium', 'salt', 'ملح'],
    ];

    public bool $down = false;

    public int $calls = 0;

    public int $failAfterBatches = -1;

    /** Simulated latency per batch (used by the time-boxed indexing slice tests). */
    public int $sleepMs = 0;

    private int $batches = 0;

    public function model(): string
    {
        return (string) config('ai.knowledge.embed_model');
    }

    public function dimensions(): int
    {
        return (int) config('ai.knowledge.dims');
    }

    public function embed(array $texts, int $waitMs, int $timeout): array
    {
        $this->calls++;

        if ($this->down || ($this->failAfterBatches >= 0 && $this->batches >= $this->failAfterBatches)) {
            throw new AiUnavailableException('Embeddings are not available.');
        }

        $this->batches++;

        if ($this->sleepMs > 0) {
            usleep($this->sleepMs * 1000);
        }

        return array_map(fn (string $text) => $this->vector($text), array_values($texts));
    }

    /** @return list<float> */
    public function vector(string $text): array
    {
        $text = mb_strtolower($text);
        $v = array_fill(0, $this->dimensions(), 0.01);

        foreach (self::TOPICS as $dim => $words) {
            foreach ($words as $word) {
                $v[$dim] += mb_substr_count($text, $word);
            }
        }

        $norm = sqrt(array_sum(array_map(fn ($x) => $x * $x, $v)));

        return array_map(fn ($x) => $x / $norm, $v);
    }
}
