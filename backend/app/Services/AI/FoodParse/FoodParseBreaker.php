<?php

namespace App\Services\AI\FoodParse;

use Illuminate\Support\Facades\Cache;

/**
 * Short, cache-based circuit breaker for the local model. `threshold` consecutive connection failures inside
 * `window` seconds open it for `cooldown` seconds, during which callers fail fast with 503; it then closes by itself.
 */
final class FoodParseBreaker
{
    private const FAILURES = 'ai:ollama:breaker:failures';

    private const OPEN_UNTIL = 'ai:ollama:breaker:open_until';

    /** Seconds left until the breaker closes, or 0 when it is closed. */
    public function retryAfter(): int
    {
        return max(0, (int) Cache::get(self::OPEN_UNTIL, 0) - time());
    }

    public function recordFailure(): void
    {
        Cache::add(self::FAILURES, 0, max(1, (int) config('ai.ollama.breaker.window', 60)));
        $failures = (int) Cache::increment(self::FAILURES);

        if ($failures >= max(1, (int) config('ai.ollama.breaker.threshold', 3))) {
            $cooldown = max(1, (int) config('ai.ollama.breaker.cooldown', 30));
            Cache::put(self::OPEN_UNTIL, time() + $cooldown, $cooldown);
            Cache::forget(self::FAILURES);
        }
    }

    public function recordSuccess(): void
    {
        Cache::forget(self::FAILURES);
    }
}
