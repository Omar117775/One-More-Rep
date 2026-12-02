<?php

namespace App\Services\AI;

use Illuminate\Support\Facades\Cache;

/**
 * Short, cache-based circuit breaker, one per `$name` (e.g. a provider). `threshold` consecutive failures inside `window`
 * seconds open it for `cooldown` seconds, during which callers skip the protected call; it then closes by itself.
 * Stores only counters and a timestamp: never request or response content.
 */
final class CircuitBreaker
{
    public function __construct(private readonly string $name) {}

    private function failuresKey(): string
    {
        return 'ai:breaker:'.$this->name.':failures';
    }

    private function openKey(): string
    {
        return 'ai:breaker:'.$this->name.':open_until';
    }

    /** Seconds left until the breaker closes, or 0 when it is closed. */
    public function retryAfter(): int
    {
        return max(0, (int) Cache::get($this->openKey(), 0) - time());
    }

    public function recordFailure(): void
    {
        Cache::add($this->failuresKey(), 0, max(1, (int) config('ai.breaker.window', 60)));
        $failures = (int) Cache::increment($this->failuresKey());

        if ($failures >= max(1, (int) config('ai.breaker.threshold', 3))) {
            $cooldown = max(1, (int) config('ai.breaker.cooldown', 60));
            Cache::put($this->openKey(), time() + $cooldown, $cooldown);
            Cache::forget($this->failuresKey());
        }
    }

    public function recordSuccess(): void
    {
        Cache::forget($this->failuresKey());
    }
}
