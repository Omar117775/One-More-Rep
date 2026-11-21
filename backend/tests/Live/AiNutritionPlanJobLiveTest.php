<?php

namespace Tests\Live;

use App\Jobs\GenerateAiPlan;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\AiPlanRequest;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Group;
use Tests\Integration\FlowTestCase;

/**
 * Opt-in LIVE check of the asynchronous plan job for a NUTRITION plan intent (G33), mirroring AiPlanJobLiveTest, against
 * the real local Ollama on the guarded PostgreSQL TEST database (never the development database). The job runs
 * synchronously in this process with the long per-call timeout a worker would use. Nothing is faked: the row must end
 * `succeeded` with a real, validated `nutrition_plan` message whose numbers are all catalog-computed (or a guard refusal), OR `failed` with a specific error
 * code. Elapsed seconds and tokens go to STDERR.
 *
 * Skipped unless OLLAMA_LIVE_TESTS=1.
 * Run (PowerShell):  $env:OLLAMA_LIVE_TESTS='1'; vendor/bin/phpunit -c phpunit.integration.xml tests/Live/AiNutritionPlanJobLiveTest.php
 * Optional: $env:AI_PLAN_LIVE_TIMEOUT='600' (job timeout, s), $env:OLLAMA_LIVE_MODEL='qwen2.5:3b'.
 */
#[Group('ollama-live')]
class AiNutritionPlanJobLiveTest extends FlowTestCase
{
    private const FAILURE_CODES = ['ai_timeout', 'ai_invalid_output', 'ai_unavailable', 'ai_budget_exhausted', 'ai_conversation_full', 'subscription_inactive'];

    protected function setUp(): void
    {
        parent::setUp();

        if (getenv('OLLAMA_LIVE_TESTS') !== '1') {
            $this->markTestSkipped('Set OLLAMA_LIVE_TESTS=1 to run the live AI nutrition plan job test (needs a local Ollama).');
        }

        $timeout = (int) (getenv('AI_PLAN_LIVE_TIMEOUT') ?: 600);

        // Real local runtime, private loopback only (the production guard is unchanged).
        config([
            'ai.provider' => 'ollama', 'ai.ollama.base_url' => 'http://127.0.0.1:11434', 'ai.ollama.model' => (string) (getenv('OLLAMA_LIVE_MODEL') ?: 'qwen2.5:3b'),
            'ai.ollama.timeout' => 45, 'ai.timeout' => 30, // HTTP-turn caps stay small: only the plan job may use the long timeout
            'ai.plan_jobs.timeout' => $timeout, 'ai.plan_jobs.call_timeout' => max(60, $timeout - 60),
            'ai.limits.token_budget_per_day' => 0, 'cache.default' => 'array',
        ]);
        Cache::flush();
    }

    public function test_job_generates_a_real_nutrition_plan_or_fails_with_a_specific_code(): void
    {
        $log = fn (string $line) => fwrite(STDERR, "[nutrition-plan-job] {$line}\n");

        $trainee = $this->createTrainee();
        $this->giveSubscription($trainee, 'active', null, 60);

        $conversation = new AiConversation;
        $conversation->forceFill(['user_id' => $trainee->id])->save();

        $request = new AiPlanRequest;
        $request->forceFill([
            'user_id' => $trainee->id,
            'conversation_id' => $conversation->id,
            'intent' => 'nutrition_plan',
            'status' => AiPlanRequest::STATUS_QUEUED,
            'content' => 'Create a simple one day nutrition plan of about 2200 kcal for building muscle, with three meals and a snack.',
            'context' => ['goal' => 'build_muscle', 'experience' => 'beginner', 'units' => 'metric'],
        ])->save();

        $started = microtime(true);
        $job = new GenerateAiPlan($request->id);
        try {
            app()->call([$job, 'handle']);
        } catch (\Throwable $e) {
            // A provider-unavailable error is rethrown on attempt 1 so the queue retries; here it simply ends the request.
            $log('attempt 1 rethrown for retry: '.get_class($e));
            $job->failed($e);
        }
        $elapsed = round(microtime(true) - $started, 1);

        $row = AiPlanRequest::query()->with('resultMessage')->findOrFail($request->id);
        $log("status={$row->status} error_code=".($row->error_code ?? 'null')." attempts={$row->attempts} tokens={$row->tokens} elapsed={$elapsed}s model=".config('ai.ollama.model'));
        $this->assertNotNull($row->started_at);
        $this->assertNotNull($row->finished_at);
        $this->assertFalse(Cache::has(GenerateAiPlan::runningKey($row->id)), 'the running marker is removed on exit');

        $log('job '.($row->status === AiPlanRequest::STATUS_SUCCEEDED ? 'succeeded' : 'did not succeed ('.$row->status.')'));

        if ($row->status === AiPlanRequest::STATUS_SUCCEEDED) {
            $message = $row->resultMessage;
            $this->assertNotNull($message);
            $this->assertSame($conversation->id, $message->ai_conversation_id);

            // A refusal is a legitimate result of the guard; a plan must be real and validated.
            if ($message->kind === 'refusal') {
                $log('result was a refusal message (guard): '.$message->content);
                $this->assertNull($message->structured);

                return;
            }

            $this->assertSame('nutrition_plan', $message->kind);
            $plan = $message->structured;
            $this->assertIsArray($plan);
            $this->assertGreaterThan(0, (float) ($plan['daily_kcal'] ?? 0), 'the computed plan has a calorie total');
            $days = $plan['days'] ?? null;
            $this->assertIsArray($days);
            $this->assertNotEmpty($days, 'the validated plan has days');
            $this->assertSame('food_database', $plan['nutrition_source'] ?? null);

            // Every stored number comes from the food database: each item carries its source and the catalog food id.
            $items = 0;
            foreach ($days as $day) {
                foreach ($day['meals'] as $meal) {
                    foreach ($meal['items'] as $item) {
                        $items++;
                        $this->assertSame('food_database', $item['nutrition_source'] ?? null);
                        $this->assertNotEmpty($item['food_id'] ?? null);
                    }
                }
            }
            $this->assertGreaterThan(0, $items);
            $log('job SUCCEEDED: plan "'.($plan['name'] ?? '?').'" '.(int) round((float) $plan['daily_kcal']).' kcal (computed), '.count($days).' day(s), '.$items.' resolved item(s), unmatched='.count($plan['unmatched_items'] ?? []).'; meals per day: '.implode(',', array_map(fn ($d) => count($d['meals'] ?? []), $days)));

            return;
        }

        // Failure is acceptable on slow hardware, but it must be specific and must not leave a fabricated plan behind.
        $this->assertSame(AiPlanRequest::STATUS_FAILED, $row->status, 'the request must end succeeded or failed, not stay open');
        $this->assertContains($row->error_code, self::FAILURE_CODES, 'failure must carry a specific error code');
        $this->assertNull($row->result_message_id);
        $this->assertSame(0, AiMessage::query()->where('ai_conversation_id', $conversation->id)->where('kind', 'nutrition_plan')->count(), 'no plan message after a failure');
    }
}
