<?php

namespace App\Services\AI\FoodParse;

use App\Exceptions\AI\AiConnectionFailedException;
use App\Exceptions\AI\AiInvalidOutputException;
use App\Exceptions\AI\AiTimeoutException;
use App\Exceptions\AI\AiUnavailableException;
use App\Services\AI\AiProviderFactory;
use App\Services\AI\OllamaSlot;
use App\Services\AI\Providers\NullProvider;
use Illuminate\Contracts\Cache\Lock;

/**
 * The only caller of the local model for food parsing. Reuses the provider layer (AiProviderFactory, including its
 * production private-host guard) and adds: a cache-lock semaphore around model calls, a circuit breaker, one bounded
 * retry on invalid output only, and strict output sanitizing. Never logs the text or the model output.
 */
class FoodParseModel
{
    private const MAX_ATTEMPTS = 2;

    public function __construct(
        private readonly AiProviderFactory $factory,
        private readonly FoodParseBreaker $breaker,
        private readonly FoodParseSanitizer $sanitizer,
        private readonly OllamaSlot $slots,
    ) {}

    public function modelName(): string
    {
        return (string) config('ai.ollama.model');
    }

    /**
     * @return array{items: list<array<string, mixed>>, needs_clarification: bool, clarification_question: string|null}
     *
     * @throws AiUnavailableException|AiBusyException|AiTimeoutException|AiInvalidOutputException
     */
    public function extract(string $text): array
    {
        $provider = $this->factory->make();
        if (strtolower(trim((string) config('ai.provider'))) !== 'ollama' || $provider instanceof NullProvider) {
            throw new AiUnavailableException;
        }

        $wait = $this->breaker->retryAfter();
        if ($wait > 0) {
            throw new AiUnavailableException('Spartan AI is recovering. Please try again shortly.', $wait);
        }

        // The shared slot is held per attempt (never across the retry), so one request blocks others for at most
        // one model call. PHP must be allowed to outlive the calls, or a fatal timeout would skip the release.
        // Only ever RAISES a finite limit; 0 (unlimited, e.g. CLI/queue workers/tests) is left alone.
        $needed = (int) config('ai.ollama.timeout', 45) * self::MAX_ATTEMPTS + 15;
        $current = (int) ini_get('max_execution_time');
        if ($current > 0 && $current < $needed && function_exists('set_time_limit')) {
            @set_time_limit($needed);
        }

        $messages = [
            ['role' => 'system', 'content' => FoodParsePrompt::SYSTEM],
            ['role' => 'user', 'content' => $text],
        ];
        $options = [
            'schema_name' => 'food_parse',
            'temperature' => 0,
            'max_tokens' => 600,
            'extra' => [
                'options' => ['temperature' => 0, 'num_ctx' => (int) config('ai.ollama.num_ctx', 2048)],
                'keep_alive' => (string) config('ai.ollama.keep_alive', '5m'),
            ],
        ];

        for ($attempt = 1; ; $attempt++) {
            $lock = $this->acquireSlot();
            try {
                $result = $provider->structured($messages, FoodParsePrompt::schema(), $options);
                $clean = $this->sanitizer->sanitize($result->data);
                $this->breaker->recordSuccess();

                return $clean;
            } catch (AiConnectionFailedException $e) {
                if ($e->timedOut) {
                    throw new AiTimeoutException;
                }
                $this->breaker->recordFailure();

                throw new AiUnavailableException('Spartan AI is not available right now.', (int) config('ai.ollama.breaker.cooldown', 30));
            } catch (AiInvalidOutputException $e) {
                if ($attempt >= self::MAX_ATTEMPTS) {
                    throw $e;
                }
            } finally {
                $lock->release();
            }
        }
    }

    /** One of `max_concurrent` cache-lock slots (shared with embeddings through OllamaSlot); otherwise 429 `ai_busy`. */
    private function acquireSlot(): Lock
    {
        return $this->slots->acquire((int) config('ai.ollama.queue_wait_ms', 2000), (int) config('ai.ollama.timeout', 45) + 10);
    }
}
