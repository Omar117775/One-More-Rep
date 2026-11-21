<?php

namespace App\Services\AI;

use App\Exceptions\AI\AiBusyException;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;

/**
 * Cache-lock semaphore around local-model calls, shared by every Ollama caller (food parsing, embeddings): one of
 * `ai.ollama.max_concurrent` slots, polled for up to `$waitMs`; otherwise 429 `ai_busy`.
 */
class OllamaSlot
{
    public function acquire(int $waitMs, int $ttlSeconds): Lock
    {
        $slots = max(1, (int) config('ai.ollama.max_concurrent', 1));
        $deadline = microtime(true) + max(0, $waitMs) / 1000;

        do {
            for ($slot = 0; $slot < $slots; $slot++) {
                $lock = Cache::lock('ai:ollama:slot:'.$slot, max(10, $ttlSeconds));
                if ($lock->get()) {
                    return $lock;
                }
            }
            usleep(100_000);
        } while (microtime(true) < $deadline);

        throw new AiBusyException;
    }
}
