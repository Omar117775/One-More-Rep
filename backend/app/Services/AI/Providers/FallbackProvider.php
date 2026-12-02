<?php

namespace App\Services\AI\Providers;

use App\Exceptions\AI\AiConnectionFailedException;
use App\Exceptions\AI\AiUpstreamException;
use App\Services\AI\AiResult;
use App\Services\AI\CircuitBreaker;
use App\Services\AI\Contracts\AiProvider;
use Illuminate\Support\Facades\Log;

/**
 * A primary provider with an automatic secondary. The secondary answers ONLY after a transient or quota failure of the
 * primary: connection error or timeout, HTTP 429 / 5xx / 402, or a 401/403 whose body says credits, quota or billing are
 * exhausted. Never on our own errors (a 400 schema error, invalid output, validation) and never to retry a refusal
 * (refusals are answers, not failures). The secondary call uses what is left of the turn deadline. A short cache
 * circuit breaker (per primary) skips a dead primary so it adds no latency to every turn.
 * Logs `{provider, status, fallback}` only: never prompt or answer text, keys or health data.
 */
class FallbackProvider implements AiProvider
{
    /** The secondary needs at least this many seconds left to be worth calling. */
    private const MIN_SECONDS = 3;

    private ?string $answeredBy = null;

    private ?float $deadlineAt = null;

    public function __construct(
        private readonly AiProvider $primary,
        private readonly AiProvider $secondary,
        private readonly CircuitBreaker $breaker,
    ) {}

    public function name(): string
    {
        // The provider that answered last (so anything recording usage names the real one); the primary before any answer.
        return $this->answeredBy ?? $this->primary->name();
    }

    /** The provider that produced the last successful answer. */
    public function answeredBy(): ?string
    {
        return $this->answeredBy;
    }

    /** The turn deadline (epoch seconds, float): the secondary call never outlives it. */
    public function withDeadline(?float $deadlineAt): self
    {
        $this->deadlineAt = $deadlineAt;

        return $this;
    }

    public function chat(array $messages, array $options = []): AiResult
    {
        return $this->run(fn (AiProvider $p, array $o) => $p->chat($messages, $o), $options);
    }

    public function structured(array $messages, array $jsonSchema, array $options = []): AiResult
    {
        return $this->run(fn (AiProvider $p, array $o) => $p->structured($messages, $jsonSchema, $o), $options);
    }

    /**
     * @param  \Closure(AiProvider, array<string, mixed>): AiResult  $call
     * @param  array<string, mixed>  $options
     */
    private function run(\Closure $call, array $options): AiResult
    {
        $long = ($options['long_timeout'] ?? false) === true;

        if ($this->breaker->retryAfter() > 0) {
            Log::info('ai.fallback', ['provider' => $this->primary->name(), 'status' => 'breaker_open', 'fallback' => true]);

            return $this->answerWith($this->secondary, $call, $this->secondaryOptions($options, $long, false));
        }

        // Failing over beats waiting: no same-provider retry, and the primary gets a shorter share of the budget.
        $primaryOptions = ['retries' => 0] + $options;
        if (! $long) {
            $cap = max(1, (int) config('ai.fallback.primary_timeout', 15));
            $primaryOptions['timeout'] = min((int) ($options['timeout'] ?? 0) > 0 ? (int) $options['timeout'] : $cap, $cap);
        }

        try {
            $result = $call($this->primary, $primaryOptions);
            $this->breaker->recordSuccess();
            $this->answeredBy = $this->primary->name();

            return $result;
        } catch (AiConnectionFailedException|AiUpstreamException $e) {
            $transient = $e instanceof AiConnectionFailedException || $e->isTransient();

            if (! $transient) {
                throw $e; // our own request is wrong (e.g. 400, bad key without a credit message): the secondary would fail too
            }

            $this->breaker->recordFailure();
            Log::warning('ai.fallback', [
                'provider' => $this->primary->name(),
                'status' => $e instanceof AiUpstreamException ? $e->upstreamStatus : ($e->timedOut ? 'timeout' : 'connection'),
                'fallback' => true,
            ]);

            $secondaryOptions = $this->secondaryOptions($options, $long, true);
            if ($secondaryOptions === null) {
                throw $e; // no time left for a second call
            }

            return $this->answerWith($this->secondary, $call, $secondaryOptions);
        }
    }

    /**
     * @param  \Closure(AiProvider, array<string, mixed>): AiResult  $call
     * @param  array<string, mixed>|null  $options
     */
    private function answerWith(AiProvider $provider, \Closure $call, ?array $options): AiResult
    {
        // The breaker is open (or time ran out): only the secondary can answer, with whatever time remains.
        $result = $call($provider, $options ?? ['retries' => 0]);
        $this->answeredBy = $provider->name();

        return $result;
    }

    /**
     * The secondary's call options: the remaining turn deadline (or the caller's own timeout when no deadline was set),
     * at least MIN_SECONDS. Null when too little time is left and the primary just failed.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>|null
     */
    private function secondaryOptions(array $options, bool $long, bool $afterPrimaryFailure): ?array
    {
        $options = ['retries' => 0] + $options;

        if ($long) {
            // Plan jobs: the caller's timeout is not capped, but the secondary never outlives the job deadline.
            if ($this->deadlineAt === null) {
                return $options;
            }

            $left = (int) floor($this->deadlineAt - microtime(true));
            if ($afterPrimaryFailure && $left < self::MIN_SECONDS) {
                return null;
            }
            $options['timeout'] = max(1, $left);

            return $options;
        }

        $requested = (int) ($options['timeout'] ?? 0);
        $left = $this->deadlineAt !== null
            ? (int) floor($this->deadlineAt - microtime(true))
            : ($requested > 0 ? $requested : (int) config('ai.timeout', 30));

        if ($afterPrimaryFailure && $left < self::MIN_SECONDS) {
            return null;
        }

        $options['timeout'] = max(1, min($left, (int) config('ai.timeout', 30)));

        return $options;
    }
}
