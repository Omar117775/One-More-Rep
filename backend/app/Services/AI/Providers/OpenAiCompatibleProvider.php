<?php

namespace App\Services\AI\Providers;

use App\Exceptions\AI\AiConnectionFailedException;
use App\Exceptions\AI\AiInvalidOutputException;
use App\Exceptions\AI\AiProviderException;
use App\Services\AI\AiResult;
use App\Services\AI\Contracts\AiProvider;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use JsonException;

/**
 * Shared /chat/completions client for OpenAI-compatible APIs. Credentials are applied as a bearer header only;
 * failures are logged with the provider name and HTTP status, never with a key, URL, prompt or response body.
 */
abstract class OpenAiCompatibleProvider implements AiProvider
{
    public function __construct(
        protected readonly string $baseUrl,
        protected readonly string $model,
        protected readonly ?string $apiKey = null,
        protected readonly int $timeout = 30,
        protected readonly int $maxTokens = 2500,
    ) {}

    public function chat(array $messages, array $options = []): AiResult
    {
        return $this->send($this->payload($messages, $options), $this->timeoutFor($options));
    }

    public function structured(array $messages, array $jsonSchema, array $options = []): AiResult
    {
        $payload = $this->payload($messages, $options);
        $payload['response_format'] = [
            'type' => 'json_schema',
            'json_schema' => [
                'name' => (string) ($options['schema_name'] ?? 'response'),
                'strict' => true,
                'schema' => $this->prepareSchema($jsonSchema),
            ],
        ];

        $result = $this->send($payload, $this->timeoutFor($options));

        if ($result->finishReason === 'length') {
            throw new AiInvalidOutputException('Spartan AI returned an incomplete answer. Please try again.', reason: 'truncated');
        }

        try {
            $data = json_decode($result->content, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new AiInvalidOutputException(reason: 'json_decode');
        }

        if (! is_array($data)) {
            throw new AiInvalidOutputException(reason: 'not_an_object');
        }

        return new AiResult($result->content, $data, $result->usage, $result->model, $result->finishReason);
    }

    /** @return array<string, mixed> */
    protected function payload(array $messages, array $options): array
    {
        return [
            'model' => $this->model,
            'messages' => array_values($messages),
            'temperature' => (float) ($options['temperature'] ?? 0.4),
            $this->maxTokensKey() => (int) ($options['max_tokens'] ?? $this->maxTokens),
            'stream' => false,
        ] + (array) ($options['extra'] ?? []);
    }

    /** Size keywords some OpenAI-compatible APIs reject in strict mode; the Ollama provider keeps them (grammar-enforced). */
    private const SIZE_KEYWORDS = ['maxItems', 'minItems', 'maxLength', 'minLength'];

    /**
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    protected function prepareSchema(array $schema, bool $schemaLevel = true): array
    {
        $out = [];

        foreach ($schema as $key => $value) {
            // Only keywords of a schema node are stripped; a PROPERTY that happens to be named e.g. "maxItems" (a key
            // of a `properties` map) is kept, so `required` stays consistent.
            if ($schemaLevel && is_string($key) && in_array($key, self::SIZE_KEYWORDS, true)) {
                continue;
            }

            $out[$key] = is_array($value) ? $this->prepareSchema($value, $key !== 'properties' || ! $schemaLevel) : $value;
        }

        return $out;
    }

    protected function maxTokensKey(): string
    {
        return 'max_tokens';
    }

    /** Per-call timeout (classifier / remaining turn budget) capped by the configured provider timeout. */
    protected function timeoutFor(array $options): int
    {
        $requested = (int) ($options['timeout'] ?? 0);

        // Queue-worker plan generation (CPU inference takes minutes): the caller's explicit timeout is not capped.
        if ($requested > 0 && ($options['long_timeout'] ?? false) === true) {
            return $requested;
        }

        return $requested > 0 ? min($requested, $this->timeout) : $this->timeout;
    }

    protected function client(int $timeout): PendingRequest
    {
        // Never follow redirects: the host guard validated only this URL, not wherever a redirect points.
        $client = Http::acceptJson()->asJson()->withoutRedirecting()->timeout($timeout)->connectTimeout(min(5, $timeout));

        return ($this->apiKey !== null && $this->apiKey !== '') ? $client->withToken($this->apiKey) : $client;
    }

    private function send(array $payload, int $timeout): AiResult
    {
        $started = microtime(true);

        try {
            $response = $this->client($timeout)->post(rtrim($this->baseUrl, '/').'/chat/completions', $payload);
        } catch (ConnectionException $e) {
            $timedOut = str_contains($e->getMessage(), 'cURL error 28') || stripos($e->getMessage(), 'timed out') !== false;
            Log::warning('AI provider connection failed.', ['provider' => $this->name(), 'timed_out' => $timedOut]);

            throw new AiConnectionFailedException($timedOut);
        }

        if (! $response->successful()) { // includes 3xx: redirects are never followed
            Log::warning('AI provider returned an error.', ['provider' => $this->name(), 'status' => $response->status()]);

            throw new AiProviderException;
        }

        $body = $response->json();
        $content = is_array($body) ? ($body['choices'][0]['message']['content'] ?? null) : null;

        if (! is_string($content) || trim($content) === '') {
            throw new AiInvalidOutputException;
        }

        $usage = is_array($body['usage'] ?? null) ? $body['usage'] : [];
        $prompt = (int) ($usage['prompt_tokens'] ?? 0);
        $completion = (int) ($usage['completion_tokens'] ?? 0);

        // Performance telemetry (content-free): one line per model call, for latency audits and capacity planning.
        if (config('ai.telemetry', true)) {
            Log::info('ai.call', [
                'provider' => $this->name(),
                'schema' => isset($payload['response_format']['json_schema']['name']) ? (string) $payload['response_format']['json_schema']['name'] : null,
                'ms' => (int) round((microtime(true) - $started) * 1000),
                'prompt_tokens' => $prompt,
                'completion_tokens' => $completion,
                'max_tokens' => $payload[$this->maxTokensKey()] ?? null,
            ]);
        }

        return new AiResult(
            $content,
            null,
            ['prompt_tokens' => $prompt, 'completion_tokens' => $completion, 'total_tokens' => (int) ($usage['total_tokens'] ?? $prompt + $completion)],
            isset($body['model']) ? mb_substr((string) $body['model'], 0, 100) : $this->model,
            isset($body['choices'][0]['finish_reason']) ? (string) $body['choices'][0]['finish_reason'] : null,
        );
    }
}
