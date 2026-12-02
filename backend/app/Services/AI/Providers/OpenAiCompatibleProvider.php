<?php

namespace App\Services\AI\Providers;

use App\Exceptions\AI\AiConnectionFailedException;
use App\Exceptions\AI\AiInvalidOutputException;
use App\Exceptions\AI\AiUpstreamException;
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
        return $this->send($this->payload($messages, $options), $this->timeoutFor($options), ($options['long_timeout'] ?? false) === true, $this->retriesFor($options));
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

        $result = $this->send($payload, $this->timeoutFor($options), ($options['long_timeout'] ?? false) === true, $this->retriesFor($options));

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

    /** A retry needs at least this many seconds left in the call budget. */
    private const MIN_RETRY_SECONDS = 3;

    /** Size keywords some OpenAI-compatible APIs reject in strict mode. */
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

    /** Extra attempts after a 429/5xx (0 or 1). */
    protected function maxRetries(): int
    {
        return min(1, max(0, (int) config('ai.retry.max', 1)));
    }

    /** A caller that has a secondary provider (FallbackProvider) passes `retries` => 0: failing over beats waiting. */
    private function retriesFor(array $options): int
    {
        return isset($options['retries']) ? min($this->maxRetries(), max(0, (int) $options['retries'])) : $this->maxRetries();
    }

    /** Pause before the retry in ms: the provider's Retry-After (seconds) when larger than the configured backoff; never above 2 s. */
    private function backoffMs(?string $retryAfter): int
    {
        $ms = (int) config('ai.retry.backoff_ms', 400);
        if ($retryAfter !== null && ctype_digit($retryAfter)) {
            $ms = max($ms, (int) $retryAfter * 1000);
        }

        return max(0, min($ms, 2000));
    }

    /** Credits / quota / billing wording in an error body. The body is inspected, never logged or returned. */
    private function bodySaysExhausted(string $body): bool
    {
        return preg_match('/credit|quota|billing|insufficient|exhaust|spending limit|balance|payment required/i', mb_substr($body, 0, 2000)) === 1;
    }

    private function send(array $payload, int $timeout, bool $longTimeout = false, int $maxRetries = 1): AiResult
    {
        $started = microtime(true);

        $attempt = 0;

        while (true) {
            try {
                $response = $this->client($timeout)->post(rtrim($this->baseUrl, '/').'/chat/completions', $payload);
            } catch (ConnectionException $e) {
                $timedOut = str_contains($e->getMessage(), 'cURL error 28') || stripos($e->getMessage(), 'timed out') !== false;
                Log::warning('AI provider connection failed.', ['provider' => $this->name(), 'timed_out' => $timedOut]);

                throw new AiConnectionFailedException($timedOut);
            }

            $status = $response->status();

            // One bounded retry, only for rate limiting (429) and provider-side 5xx. Never for 4xx (bad key, bad request) or
            // timeouts, never for plan jobs, and only when the retry still fits in what is left of THIS call's budget
            // (`$timeout` is already capped by the turn deadline): a slow failure never earns a second full-length call.
            if (! $response->successful() && ($status === 429 || $status >= 500) && $attempt < $maxRetries && ! $longTimeout) {
                $backoffMs = $this->backoffMs($response->header('Retry-After'));
                $remaining = (int) floor($timeout - (microtime(true) - $started) - $backoffMs / 1000);

                if ($remaining >= self::MIN_RETRY_SECONDS) {
                    $attempt++;
                    $timeout = $remaining;
                    Log::info('AI provider transient error, retrying once.', ['provider' => $this->name(), 'status' => $status]);
                    if ($backoffMs > 0) {
                        usleep($backoffMs * 1000);
                    }

                    continue;
                }
            }

            break;
        }

        if (! $response->successful()) { // includes 3xx: redirects are never followed
            Log::warning('AI provider returned an error.', ['provider' => $this->name(), 'status' => $response->status()]);

            $status = $response->status();
            $exhausted = in_array($status, [401, 402, 403], true) && $this->bodySaysExhausted($response->body());

            // Rate limit / quota still exceeded after the retry: the same safe "capacity" answer as the daily budget.
            if ($status === 429) {
                throw new AiUpstreamException($status, false, __('Spartan AI has reached its daily capacity. Please try again tomorrow.'), 503, 'ai_quota_exhausted');
            }

            throw new AiUpstreamException($status, $exhausted);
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
