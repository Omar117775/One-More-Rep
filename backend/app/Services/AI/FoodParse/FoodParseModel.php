<?php

namespace App\Services\AI\FoodParse;

use App\Exceptions\AI\AiConnectionFailedException;
use App\Exceptions\AI\AiInvalidOutputException;
use App\Exceptions\AI\AiTimeoutException;
use App\Exceptions\AI\AiUnavailableException;
use App\Services\AI\AiProviderFactory;
use App\Services\AI\CircuitBreaker;
use App\Services\AI\Providers\FallbackProvider;
use App\Services\AI\Providers\NullProvider;

/**
 * The only caller of the AI provider for food parsing. Uses the configured provider (with its automatic fallback, see
 * AiProviderFactory) and adds one bounded retry on invalid output only, and strict output sanitizing. Never logs the
 * text or the model output.
 */
class FoodParseModel
{
    private const MAX_ATTEMPTS = 2;

    public function __construct(
        private readonly AiProviderFactory $factory,
        private readonly FoodParseSanitizer $sanitizer,
    ) {}

    public function modelName(): string
    {
        $provider = strtolower(trim((string) config('ai.provider')));

        return (string) config('ai.'.$provider.'.model', $provider);
    }

    /**
     * @return array{items: list<array<string, mixed>>, needs_clarification: bool, clarification_question: string|null}
     *
     * @throws AiUnavailableException|AiTimeoutException|AiInvalidOutputException
     */
    public function extract(string $text): array
    {
        $provider = $this->factory->make();
        if ($provider instanceof NullProvider) {
            throw new AiUnavailableException;
        }

        // PHP must be allowed to outlive the calls (primary + fallback). Only ever RAISES a finite limit;
        // 0 (unlimited, e.g. CLI/queue workers/tests) is left alone.
        $perCall = (int) config('ai.timeout', 30) + ($provider instanceof FallbackProvider ? (int) config('ai.fallback.primary_timeout', 15) : 0);
        $needed = $perCall * self::MAX_ATTEMPTS + 15;
        $current = (int) ini_get('max_execution_time');
        if ($current > 0 && $current < $needed && function_exists('set_time_limit')) {
            @set_time_limit($needed);
        }

        // A single provider (no fallback) gets a fail-fast breaker: a dead provider is not retried by every request.
        $breaker = $provider instanceof FallbackProvider ? null : new CircuitBreaker('food_parse:'.strtolower(trim((string) config('ai.provider'))));
        $wait = $breaker?->retryAfter() ?? 0;
        if ($wait > 0) {
            throw new AiUnavailableException('Spartan AI is recovering. Please try again shortly.', $wait);
        }

        // The whole parse (both attempts, primary and fallback) stays inside the budget PHP was allowed above.
        $deadline = microtime(true) + $needed - 15;

        $messages = [
            ['role' => 'system', 'content' => FoodParsePrompt::SYSTEM],
            ['role' => 'user', 'content' => $text],
        ];
        $options = ['schema_name' => 'food_parse', 'temperature' => 0, 'max_tokens' => 600];

        for ($attempt = 1; ; $attempt++) {
            if ($provider instanceof FallbackProvider) {
                $provider->withDeadline($deadline);
            }

            try {
                $result = $provider->structured($messages, FoodParsePrompt::schema(), $options);

                $clean = $this->sanitizer->sanitize($result->data);
                $breaker?->recordSuccess();

                return $clean;
            } catch (AiConnectionFailedException $e) {
                if ($e->timedOut) {
                    throw new AiTimeoutException;
                }
                $breaker?->recordFailure();

                throw new AiUnavailableException('Spartan AI is not available right now.', 30);
            } catch (AiInvalidOutputException $e) {
                if ($attempt >= self::MAX_ATTEMPTS) {
                    throw $e;
                }
            }
        }
    }
}
