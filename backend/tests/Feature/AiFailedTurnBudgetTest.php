<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AI\SpartanAssistant;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesUsers;
use Tests\Concerns\FakesAi;

/** L5 / G45: tokens consumed by FAILED provider turns count against the daily budget without storing content again. */
class AiFailedTurnBudgetTest extends FeatureTestCase
{
    use CreatesUsers;
    use FakesAi;

    private User $trainee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableGroq();
        config(['ai.limits.per_minute' => 1000, 'ai.limits.per_day' => 10000, 'ai.limits.global_per_minute' => 10000, 'ai.limits.global_per_day' => 100000]);
        $this->trainee = $this->createTrainee();
        Sanctum::actingAs($this->trainee);
    }

    private function send(int $conversation, string $content, array $extra = [])
    {
        return $this->postJson("/api/v1/ai/conversations/{$conversation}/messages", ['content' => $content] + $extra);
    }

    public function test_failed_turn_tokens_count_toward_the_daily_budget_without_storing_rows(): void
    {
        config(['ai.limits.token_budget_per_day' => 100]);
        $id = (int) $this->postJson('/api/v1/ai/conversations', [])->assertCreated()->json('data.id');

        // Classifier ok (40 tokens), the model answers (40 tokens) but with a plan the parser rejects: the turn fails.
        $this->fakeGroq($this->classification(), $this->completion(json_encode(['name' => 'Empty', 'split' => 'x', 'notes' => null, 'days' => []])));
        $response = $this->send($id, 'secret goal text', ['intent' => 'workout_plan']);
        $this->assertGreaterThanOrEqual(400, $response->status());

        $this->assertDatabaseCount('ai_messages', 0);
        $this->assertSame(80, (int) Cache::get(SpartanAssistant::failedTokensKey()));

        // 80 < 100: still allowed.
        $this->fakeGroq($this->classification(), $this->completion('Fine.'));
        $this->send($id, 'Plan my workout')->assertCreated();

        // Spent: failed 80 + saved 80 >= 100 -> 503.
        Cache::forget('ai:tokens:'.now('UTC')->toDateString());
        $this->send($id, 'Plan my workout')->assertStatus(503)->assertJsonPath('code', 'ai_quota_exhausted');
    }

    public function test_failed_turn_without_consumed_tokens_records_nothing_and_next_day_is_fresh(): void
    {
        $id = (int) $this->postJson('/api/v1/ai/conversations', [])->assertCreated()->json('data.id');

        $this->fakeGroq(['status' => 500, 'body' => []]);
        $this->assertGreaterThanOrEqual(500, $this->send($id, 'Plan my workout')->status());
        $this->assertNull(Cache::get(SpartanAssistant::failedTokensKey()));

        Cache::put(SpartanAssistant::failedTokensKey(), 5000);
        config(['ai.limits.token_budget_per_day' => 100]);
        $this->send($id, 'Plan my workout')->assertStatus(503);

        $this->travel(1)->day();
        $this->fakeGroq($this->classification(), $this->completion('Fine.'));
        $this->send($id, 'Plan my workout')->assertCreated();
    }
}
