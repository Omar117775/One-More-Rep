<?php

namespace App\Services\AI\Providers;

/** Local development provider (Ollama, OpenAI-compatible /v1). No credentials. */
class OllamaProvider extends OpenAiCompatibleProvider
{
    /** Local runtime: a retry only adds CPU-inference latency. */
    protected function maxRetries(): int
    {
        return 0;
    }

    public function name(): string
    {
        return 'ollama';
    }

    /** Ollama's grammar-constrained decoding enforces maxItems / maxLength, so the size bounds are kept. */
    protected function prepareSchema(array $schema, bool $schemaLevel = true): array
    {
        return $schema;
    }

    /**
     * Every call refreshes the model's keep-alive so it stays loaded between turns (2026-11-16 audit: a cold first
     * turn took 27.6 s vs 13.7 s warm). Ollama's /v1 endpoint honours `keep_alive` (verified on 0.40.16).
     */
    protected function payload(array $messages, array $options): array
    {
        return parent::payload($messages, $options) + ['keep_alive' => (string) config('ai.ollama.keep_alive', '30m')];
    }
}
