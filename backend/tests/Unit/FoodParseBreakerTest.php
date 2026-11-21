<?php

namespace Tests\Unit;

use App\Services\AI\FoodParse\FoodParseBreaker;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** The short cache-based circuit breaker for the local model. */
class FoodParseBreakerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config(['ai.ollama.breaker.threshold' => 3, 'ai.ollama.breaker.window' => 60, 'ai.ollama.breaker.cooldown' => 30]);
    }

    public function test_it_opens_after_the_threshold_of_consecutive_failures(): void
    {
        $breaker = new FoodParseBreaker;

        $breaker->recordFailure();
        $breaker->recordFailure();
        $this->assertSame(0, $breaker->retryAfter());

        $breaker->recordFailure();
        $this->assertGreaterThan(0, $breaker->retryAfter());
        $this->assertLessThanOrEqual(30, $breaker->retryAfter());
    }

    public function test_a_success_resets_the_failure_count(): void
    {
        $breaker = new FoodParseBreaker;

        $breaker->recordFailure();
        $breaker->recordFailure();
        $breaker->recordSuccess();
        $breaker->recordFailure();
        $breaker->recordFailure();

        $this->assertSame(0, $breaker->retryAfter());
    }

    public function test_it_closes_by_itself_after_the_cooldown(): void
    {
        $breaker = new FoodParseBreaker;
        for ($i = 0; $i < 3; $i++) {
            $breaker->recordFailure();
        }
        $this->assertGreaterThan(0, $breaker->retryAfter());

        // Emulate the elapsed cooldown by rewinding the stored deadline (it is compared with real time()).
        Cache::put('ai:ollama:breaker:open_until', time() - 1, 30);

        $this->assertSame(0, $breaker->retryAfter());
    }
}
