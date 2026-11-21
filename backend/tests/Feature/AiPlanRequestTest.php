<?php

namespace Tests\Feature;

use App\Exceptions\AI\AiConnectionFailedException;
use App\Exceptions\AI\AiInvalidOutputException;
use App\Jobs\GenerateAiPlan;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\AiPlanRequest;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Queue\TimeoutExceededException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesActivationData;
use Tests\Concerns\CreatesFoods;
use Tests\Concerns\CreatesUsers;
use Tests\Concerns\FakesAi;

/** Asynchronous plan generation: API contract, tenant isolation, limits, and the job lifecycle (run synchronously). */
class AiPlanRequestTest extends FeatureTestCase
{
    use CreatesActivationData;
    use CreatesFoods;
    use CreatesUsers;
    use FakesAi;

    private User $trainee;

    private int $conversationId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableGroq();
        config(['ai.limits.per_minute' => 1000, 'ai.limits.per_day' => 10000, 'ai.limits.global_per_minute' => 10000, 'ai.limits.global_per_day' => 100000]);
        $this->trainee = $this->createTrainee();
        Sanctum::actingAs($this->trainee);
        $this->conversationId = $this->conversation();
        $this->seedPlanFoods();
    }

    private function conversation(?User $as = null): int
    {
        if ($as !== null) {
            Sanctum::actingAs($as);
        }

        return (int) $this->postJson('/api/v1/ai/conversations', [])->assertCreated()->json('data.id');
    }

    private function start(array $extra = [], ?int $conversation = null)
    {
        return $this->postJson('/api/v1/ai/plan-requests', $extra + [
            'conversation_id' => $conversation ?? $this->conversationId,
            'intent' => 'workout_plan',
            'content' => 'Build me a 2 day push pull workout plan',
            'context' => ['goal' => 'build_muscle', 'days_per_week' => 2],
        ]);
    }

    private function runJob(string $id): void
    {
        app()->call([new GenerateAiPlan($id), 'handle']);
    }

    private function row(string $id): AiPlanRequest
    {
        return AiPlanRequest::query()->findOrFail($id);
    }

    private function makeRow(User $user, string $status, ?int $conversation = null, array $o = []): AiPlanRequest
    {
        $row = new AiPlanRequest;
        $row->forceFill($o + [
            'user_id' => $user->id,
            'conversation_id' => $conversation ?? $this->conversationId,
            'intent' => 'workout_plan',
            'status' => $status,
            'content' => 'Build me a workout plan',
        ])->save();

        return $row;
    }

    // ------------------------------------------------------------ lifecycle

    public function test_post_returns_202_queues_the_job_and_the_job_completes_the_request(): void
    {
        Queue::fake();

        $response = $this->start()->assertStatus(202)
            ->assertJsonPath('data.status', 'queued')
            ->assertJsonPath('data.intent', 'workout_plan')
            ->assertJsonPath('data.conversation_id', $this->conversationId)
            ->assertJsonPath('data.attempts', 0)
            ->assertJsonPath('data.poll_after_seconds', 3)
            ->assertJsonPath('data.result_message', null)
            ->assertJsonPath('data.error_code', null);
        $id = $response->json('data.id');

        Queue::assertPushed(GenerateAiPlan::class, fn (GenerateAiPlan $job) => $job->requestId === $id && $job->connection === 'database-ai' && $job->queue === 'ai');
        $this->assertSame(['goal' => 'build_muscle', 'days_per_week' => 2], $this->row($id)->context);

        $this->fakeGroq($this->classification(true, 'workout_planning'), $this->completion(json_encode($this->workoutPlanData()), 'stop', 120));
        $this->runJob($id);

        $this->getJson("/api/v1/ai/plan-requests/{$id}")->assertOk()
            ->assertJsonPath('data.status', 'succeeded')
            ->assertJsonPath('data.attempts', 1)
            ->assertJsonPath('data.poll_after_seconds', null)
            ->assertJsonPath('data.result_message.kind', 'workout_plan')
            ->assertJsonPath('data.result_message.role', 'assistant')
            ->assertJsonPath('data.result_message.structured.name', 'Push Pull 2-Day')
            ->assertJsonPath('data.result_message.conversation_id', $this->conversationId);

        $row = $this->row($id);
        $this->assertNotNull($row->started_at);
        $this->assertNotNull($row->finished_at);
        $this->assertSame(160, $row->tokens);
        $this->assertDatabaseCount('ai_messages', 2);
        $this->assertDatabaseHas('ai_messages', ['id' => $row->result_message_id, 'kind' => 'workout_plan']);
        // Preview only: nothing is adopted by generation.
        $this->assertDatabaseCount('ai_plan_adoptions', 0);
    }

    public function test_nutrition_plan_intent_succeeds(): void
    {
        Queue::fake();
        $id = $this->start(['intent' => 'nutrition_plan', 'content' => 'Make me a 2000 kcal nutrition plan'])->assertStatus(202)->json('data.id');

        $this->fakeGroq($this->classification(true, 'nutrition_planning'), $this->completion(json_encode($this->nutritionPlanData())));
        $this->runJob($id);

        $this->getJson("/api/v1/ai/plan-requests/{$id}")
            ->assertJsonPath('data.status', 'succeeded')
            ->assertJsonPath('data.result_message.kind', 'nutrition_plan');
    }

    public function test_validation_requires_intent_conversation_and_content_and_rejects_chat_intent(): void
    {
        Queue::fake();

        $this->postJson('/api/v1/ai/plan-requests', [])->assertStatus(422)->assertJsonValidationErrors(['conversation_id', 'intent', 'content']);
        $this->start(['intent' => 'chat'])->assertStatus(422)->assertJsonValidationErrors(['intent']);
        $this->start(['context' => ['name' => 'x']])->assertStatus(422);
        $this->start(['user_id' => 5])->assertStatus(422);
        Queue::assertNothingPushed();
    }

    // ------------------------------------------------------------ failure paths

    public function test_invalid_model_output_fails_with_ai_invalid_output_and_saves_no_plan(): void
    {
        Queue::fake();
        $id = $this->start()->json('data.id');

        $this->fakeGroq($this->classification(true, 'workout_planning'), $this->completion(json_encode(['name' => 'x', 'days' => []])));

        try {
            $this->runJob($id); // D28: first attempt is rethrown so the queue regenerates once
            $this->fail('An invalid answer must be retried once.');
        } catch (AiInvalidOutputException) {
            $this->assertSame('queued', $this->row($id)->status);
            $this->assertDatabaseCount('ai_messages', 0);
        }

        (new GenerateAiPlan($id))->failed(new AiInvalidOutputException(reason: 'draft_schema')); // retries exhausted

        $this->getJson("/api/v1/ai/plan-requests/{$id}")->assertOk()
            ->assertJsonPath('data.status', 'failed')
            ->assertJsonPath('data.error_code', 'ai_invalid_output')
            ->assertJsonPath('data.result_message', null)
            ->assertJsonPath('data.poll_after_seconds', null);
        $this->assertDatabaseCount('ai_messages', 0);
        $this->assertNull($this->row($id)->result_message_id);
    }

    public function test_provider_timeout_fails_with_ai_timeout_and_is_not_retried(): void
    {
        Queue::fake();
        $id = $this->start()->json('data.id');

        Http::preventStrayRequests();
        Http::fake(['api.groq.com/*' => fn () => throw new ConnectionException('cURL error 28: Operation timed out')]);
        $this->runJob($id); // no exception: a timeout is terminal

        $this->assertSame('failed', $this->row($id)->status);
        $this->assertSame('ai_timeout', $this->row($id)->error_code);
        $this->assertDatabaseCount('ai_messages', 0);
    }

    public function test_connection_error_is_retried_once_then_fails_as_ai_unavailable(): void
    {
        Queue::fake();
        $id = $this->start()->json('data.id');

        Http::preventStrayRequests();
        Http::fake(['api.groq.com/*' => fn () => throw new ConnectionException('cURL error 7: Connection refused')]);

        try {
            $this->runJob($id); // first attempt (attempts() = 1 < tries): rethrown for the queue to retry
            $this->fail('A connection error must be rethrown on the first attempt.');
        } catch (ConnectionException|AiConnectionFailedException) {
            $this->assertSame('queued', $this->row($id)->status);
        }

        $this->assertTrue(GenerateAiPlan::isRetryable(new AiConnectionFailedException(false)));
        $this->assertFalse(GenerateAiPlan::isRetryable(new AiConnectionFailedException(true)));
        $this->assertTrue(GenerateAiPlan::isRetryable(new AiInvalidOutputException)); // D28: regenerated once

        (new GenerateAiPlan($id))->failed(new AiConnectionFailedException(false));
        $this->assertSame('failed', $this->row($id)->status);
        $this->assertSame('ai_unavailable', $this->row($id)->error_code);
    }

    public function test_failed_handler_maps_worker_timeout_and_never_overrides_a_canceled_request(): void
    {
        $running = $this->makeRow($this->trainee, 'running');
        (new GenerateAiPlan($running->id))->failed(new TimeoutExceededException('killed'));
        $this->assertSame('ai_timeout', $this->row($running->id)->error_code);

        $canceled = $this->makeRow($this->trainee, 'canceled', null, ['error_code' => 'canceled']);
        (new GenerateAiPlan($canceled->id))->failed(new \RuntimeException('x'));
        $this->assertSame('canceled', $this->row($canceled->id)->status);
    }

    public function test_job_for_a_canceled_or_finished_request_does_nothing(): void
    {
        $this->fakeGroq(); // any provider call would fail the test (stray request)
        $canceled = $this->makeRow($this->trainee, 'canceled', null, ['error_code' => 'canceled']);
        $this->runJob($canceled->id);

        $this->assertSame('canceled', $this->row($canceled->id)->status);
        $this->assertSame(0, $this->row($canceled->id)->attempts);
        $this->assertSame(0, $this->httpRecordedCount());
        $this->assertDatabaseCount('ai_messages', 0);

        $this->runJob('00000000-0000-4000-8000-000000000000'); // missing row: no-op
    }

    public function test_cancel_while_the_model_is_working_discards_the_result(): void
    {
        Queue::fake();
        $id = $this->start()->json('data.id');

        // The cancel arrives while the (faked) provider call is in flight.
        $calls = 0;
        Http::preventStrayRequests();
        Http::fake(['api.groq.com/*' => function () use ($id, &$calls) {
            if (++$calls === 1) {
                return Http::response($this->classification(true, 'workout_planning'));
            }

            AiPlanRequest::query()->whereKey($id)->update(['status' => 'canceled', 'error_code' => 'canceled', 'finished_at' => now()]);

            return Http::response($this->completion(json_encode($this->workoutPlanData())));
        }]);
        $this->runJob($id);

        $this->assertSame('canceled', $this->row($id)->status);
        $this->assertNull($this->row($id)->result_message_id);
        $this->assertDatabaseCount('ai_messages', 0);
    }

    public function test_refusal_is_saved_as_a_text_free_refusal_message_and_the_request_succeeds(): void
    {
        Queue::fake();
        $id = $this->start(['content' => 'What is the capital of France?'])->assertStatus(202)->json('data.id');

        $this->fakeGroq();
        $this->runJob($id);

        $this->getJson("/api/v1/ai/plan-requests/{$id}")->assertOk()
            ->assertJsonPath('data.status', 'succeeded')
            ->assertJsonPath('data.result_message.kind', 'refusal')
            ->assertJsonPath('data.result_message.structured', null);
        $this->assertSame(0, $this->httpRecordedCount());
        $this->assertSame(1, AiMessage::query()->where('kind', 'refusal')->count());
    }

    // ------------------------------------------------------------ one open request, limits, provider

    public function test_second_request_while_one_is_open_gets_409_with_the_open_id(): void
    {
        Queue::fake();
        $first = $this->start()->assertStatus(202)->json('data.id');

        $this->start()->assertStatus(409)
            ->assertJsonPath('code', 'ai_plan_request_open')
            ->assertJsonPath('open_request_id', $first);

        $this->assertSame(1, AiPlanRequest::query()->count());
        Queue::assertPushed(GenerateAiPlan::class, 1);

        // Terminal requests no longer block.
        AiPlanRequest::query()->whereKey($first)->update(['status' => 'failed', 'error_code' => 'ai_timeout']);
        $this->start()->assertStatus(202);
    }

    public function test_daily_limit_returns_429(): void
    {
        Queue::fake();
        config(['ai.plan_jobs.daily_limit' => 2]);
        $this->makeRow($this->trainee, 'failed', null, ['error_code' => 'ai_timeout']);
        $this->makeRow($this->trainee, 'succeeded');

        $this->start()->assertStatus(429)->assertJsonPath('code', 'ai_plan_daily_limit');
        Queue::assertNothingPushed();
    }

    public function test_token_budget_exhausted_returns_429(): void
    {
        Queue::fake();
        config(['ai.limits.token_budget_per_day' => 100]);
        $message = new AiMessage;
        $message->forceFill(['ai_conversation_id' => $this->conversationId, 'role' => 'assistant', 'content' => 'x', 'kind' => 'text', 'tokens' => 500])->save();

        $this->start()->assertStatus(429)->assertJsonPath('code', 'ai_quota_exhausted');
        Queue::assertNothingPushed();
    }

    public function test_null_provider_returns_503_ai_unavailable(): void
    {
        Queue::fake();
        config(['ai.provider' => '']);

        $this->start()->assertStatus(503)->assertJsonPath('code', 'ai_unavailable');
        $this->assertSame(0, AiPlanRequest::query()->count());
    }

    // ------------------------------------------------------------ cancel

    public function test_cancel_moves_an_open_request_to_canceled_and_is_idempotent(): void
    {
        Queue::fake();
        $id = $this->start()->json('data.id');

        $this->postJson("/api/v1/ai/plan-requests/{$id}/cancel")->assertOk()
            ->assertJsonPath('data.status', 'canceled')
            ->assertJsonPath('data.error_code', 'canceled')
            ->assertJsonPath('data.poll_after_seconds', null);
        $this->assertNotNull($this->row($id)->finished_at);

        $this->postJson("/api/v1/ai/plan-requests/{$id}/cancel")->assertOk()->assertJsonPath('data.status', 'canceled');

        // A canceled request frees the slot.
        $this->start()->assertStatus(202);
    }

    public function test_cancel_of_a_succeeded_or_failed_request_is_409(): void
    {
        $done = $this->makeRow($this->trainee, 'succeeded');
        $failed = $this->makeRow($this->trainee, 'failed', null, ['error_code' => 'ai_timeout']);

        foreach ([$done, $failed] as $row) {
            $this->postJson("/api/v1/ai/plan-requests/{$row->id}/cancel")->assertStatus(409)->assertJsonPath('code', 'ai_plan_request_finished');
            $this->assertNotSame('canceled', $this->row($row->id)->status);
        }
    }

    // ------------------------------------------------------------ tenant isolation and roles

    public function test_other_users_requests_and_conversations_are_404(): void
    {
        Queue::fake();
        $id = $this->start()->json('data.id');
        $other = $this->createTrainee();
        $foreignConversation = $this->conversation($other);

        $this->getJson("/api/v1/ai/plan-requests/{$id}")->assertNotFound();
        $this->postJson("/api/v1/ai/plan-requests/{$id}/cancel")->assertNotFound();
        $this->assertSame('queued', $this->row($id)->status);

        // The foreign user may not start a plan in the first trainee's conversation either.
        $this->start([], $this->conversationId)->assertNotFound();
        $this->start([], 999999)->assertNotFound();
        $this->assertSame(1, AiPlanRequest::query()->count());

        // Owner still sees their own.
        Sanctum::actingAs($this->trainee);
        $this->getJson("/api/v1/ai/plan-requests/{$id}")->assertOk();
        $this->start([], $foreignConversation)->assertNotFound();
    }

    public function test_malformed_id_is_404(): void
    {
        $this->getJson('/api/v1/ai/plan-requests/not-a-uuid')->assertNotFound();
        $this->getJson('/api/v1/ai/plan-requests/00000000-0000-4000-8000-000000000000')->assertNotFound();
    }

    public function test_unauthenticated_is_401(): void
    {
        $this->app['auth']->forgetGuards();
        $id = $this->makeRow($this->trainee, 'queued')->id;

        $this->postJson('/api/v1/ai/plan-requests', [])->assertUnauthorized();
        $this->getJson("/api/v1/ai/plan-requests/{$id}")->assertUnauthorized();
        $this->postJson("/api/v1/ai/plan-requests/{$id}/cancel")->assertUnauthorized();
    }

    public function test_coach_and_admin_are_forbidden(): void
    {
        $id = $this->makeRow($this->trainee, 'queued')->id;

        foreach ([$this->createCoach(), $this->createSuperAdmin()] as $user) {
            Sanctum::actingAs($user);
            $this->postJson('/api/v1/ai/plan-requests', ['conversation_id' => $this->conversationId, 'intent' => 'workout_plan', 'content' => 'plan'])->assertForbidden();
            $this->getJson("/api/v1/ai/plan-requests/{$id}")->assertForbidden();
            $this->postJson("/api/v1/ai/plan-requests/{$id}/cancel")->assertForbidden();
        }
    }

    // ------------------------------------------------------------ sweep

    public function test_sweep_command_fails_only_stale_open_requests(): void
    {
        config(['queue.connections.database-ai.retry_after' => 660]);
        $other = $this->createTrainee();
        $staleQueued = $this->makeRow($this->trainee, 'queued', null, ['created_at' => now()->subSeconds(2100)]);
        $staleRunning = $this->makeRow($other, 'running', null, ['created_at' => now()->subHours(2), 'started_at' => now()->subSeconds(1400)]);
        $queuedBacklog = $this->makeRow($this->createTrainee(), 'queued', null, ['created_at' => now()->subSeconds(1400)]); // queued cutoff is x 3
        $restarted = $this->makeRow($this->createTrainee(), 'running', null, ['created_at' => now()->subHours(2), 'started_at' => now()->subSeconds(60)]); // old row, recent start
        $fresh = $this->makeRow($this->createTrainee(), 'running', null, ['created_at' => now()->subSeconds(1000)]);
        $old = $this->makeRow($this->createTrainee(), 'succeeded', null, ['created_at' => now()->subDays(2)]);

        $this->artisan('ai:sweep-plan-requests')->assertSuccessful();

        foreach ([$staleQueued, $staleRunning] as $row) {
            $this->assertSame('failed', $this->row($row->id)->status);
            $this->assertSame('ai_timeout', $this->row($row->id)->error_code);
            $this->assertNotNull($this->row($row->id)->finished_at);
        }
        $this->assertSame('running', $this->row($fresh->id)->status);
        $this->assertSame('running', $this->row($restarted->id)->status);
        $this->assertSame('queued', $this->row($queuedBacklog->id)->status);
        $this->assertSame('succeeded', $this->row($old->id)->status);
    }

    // ------------------------------------------------------------ hardening (security review)

    public function test_job_fails_on_worker_timeout_without_a_second_attempt(): void
    {
        $job = new GenerateAiPlan('00000000-0000-4000-8000-000000000000');
        $this->assertTrue($job->failOnTimeout);

        $row = $this->makeRow($this->trainee, 'running', null, ['attempts' => 1, 'started_at' => now()]);
        (new GenerateAiPlan($row->id))->failed(new TimeoutExceededException('worker timeout'));

        $this->assertSame('failed', $this->row($row->id)->status);
        $this->assertSame('ai_timeout', $this->row($row->id)->error_code);
        $this->assertSame(1, $this->row($row->id)->attempts); // not re-run
    }

    public function test_cancel_of_a_running_request_keeps_the_slot_until_the_worker_exits(): void
    {
        Queue::fake();
        $id = $this->start()->assertStatus(202)->json('data.id');
        AiPlanRequest::query()->whereKey($id)->update(['status' => 'running', 'started_at' => now(), 'attempts' => 1]);
        Cache::put(GenerateAiPlan::runningKey($id), 1, 600); // the worker is inside the model call

        $this->postJson("/api/v1/ai/plan-requests/{$id}/cancel")->assertOk()->assertJsonPath('data.status', 'canceled');

        $this->start()->assertStatus(409)->assertJsonPath('code', 'ai_plan_request_open')->assertJsonPath('open_request_id', $id);
        $this->assertSame(1, AiPlanRequest::query()->count());

        Cache::forget(GenerateAiPlan::runningKey($id)); // worker exited
        $this->start()->assertStatus(202);
    }

    public function test_cancel_of_a_queued_request_frees_the_slot_immediately(): void
    {
        Queue::fake();
        $id = $this->start()->json('data.id');
        $this->postJson("/api/v1/ai/plan-requests/{$id}/cancel")->assertOk();

        $this->start()->assertStatus(202);
    }

    public function test_job_stops_before_the_plan_call_when_canceled_during_the_guard_call(): void
    {
        Queue::fake();
        $id = $this->start()->json('data.id');

        $calls = 0;
        Http::preventStrayRequests();
        Http::fake(['api.groq.com/*' => function () use ($id, &$calls) {
            $calls++;
            AiPlanRequest::query()->whereKey($id)->update(['status' => 'canceled', 'error_code' => 'canceled', 'finished_at' => now()]);

            return Http::response($this->classification(true, 'workout_planning'));
        }]);
        $this->runJob($id);

        $this->assertSame(1, $calls); // only the guard call: the plan call was never made
        $this->assertSame('canceled', $this->row($id)->status);
        $this->assertDatabaseCount('ai_messages', 0);
        $this->assertFalse(Cache::has(GenerateAiPlan::runningKey($id)));
    }

    public function test_plan_requests_count_toward_the_per_user_daily_limit(): void
    {
        Queue::fake();
        config(['ai.limits.per_day' => 1]);

        $id = $this->start()->assertStatus(202)->json('data.id');
        $this->postJson("/api/v1/ai/plan-requests/{$id}/cancel")->assertOk();

        $this->start()->assertStatus(429)->assertJsonPath('code', 'too_many_requests');
    }

    public function test_global_per_minute_limit_applies_to_plan_requests(): void
    {
        Queue::fake();
        config(['ai.limits.global_per_minute' => 1]);

        $this->start()->assertStatus(202);
        $this->start()->assertStatus(429)->assertJsonPath('code', 'too_many_requests');
    }

    public function test_global_per_day_limit_applies_to_plan_requests(): void
    {
        Queue::fake();
        config(['ai.limits.global_per_day' => 1]);

        $this->start()->assertStatus(202);
        $this->start()->assertStatus(429);
    }

    public function test_job_rechecks_the_user_and_does_not_call_the_model(): void
    {
        $cases = [
            'inactive' => [fn () => $this->trainee->forceFill(['is_active' => false])->save(), 'ai_unavailable'],
            'unverified' => [fn () => $this->trainee->forceFill(['email_verified_at' => null])->save(), 'ai_unavailable'],
            'not activated' => [fn () => $this->trainee->forceFill(['activated_at' => null, 'activation_source' => null])->save(), 'ai_unavailable'],
            'subscription lapsed' => [fn () => $this->expireSubscriptions($this->trainee), 'subscription_inactive'],
        ];

        foreach ($cases as $label => [$change, $code]) {
            $this->fakeGroq(); // a provider call would be a stray request
            $row = $this->makeRow($this->trainee, 'queued');
            $change();
            $this->runJob($row->id);

            $this->assertSame('failed', $this->row($row->id)->status, $label);
            $this->assertSame($code, $this->row($row->id)->error_code, $label);
            $this->assertSame(0, $this->httpRecordedCount(), $label);
            $this->assertDatabaseCount('ai_messages', 0);

            $this->trainee->refresh();
            $this->trainee->forceFill(['is_active' => true, 'email_verified_at' => now(), 'activated_at' => now(), 'activation_source' => 'admin_grant'])->save();
            AiPlanRequest::query()->delete();
        }
    }

    public function test_post_is_refused_for_unverified_inactive_unactivated_and_expired_trainees(): void
    {
        Queue::fake();
        $payload = fn (int $conversation) => ['conversation_id' => $conversation, 'intent' => 'workout_plan', 'content' => 'Build me a plan'];

        $unverified = $this->createTrainee(['email_verified_at' => null]);
        $inactive = $this->createTrainee(['is_active' => false]);
        $unactivated = $this->unactivatedTrainee();
        $expired = $this->createTrainee();
        $this->expireSubscriptions($expired);

        foreach ([
            'unverified' => [$unverified, null],
            'inactive' => [$inactive, 'account_disabled'],
            'unactivated' => [$unactivated, 'activation_required'],
            'expired' => [$expired, 'subscription_expired'],
        ] as $label => [$user, $code]) {
            Sanctum::actingAs($user);
            $response = $this->postJson('/api/v1/ai/plan-requests', $payload($this->conversationId));
            $response->assertStatus(403);
            if ($code !== null) {
                $response->assertJsonPath('code', $code);
            }
            $this->assertSame(0, AiPlanRequest::query()->count(), $label);
        }

        Queue::assertNothingPushed();
    }

    public function test_running_marker_exists_before_the_status_becomes_running_and_is_removed_on_exit(): void
    {
        Queue::fake();
        $id = $this->start()->json('data.id');
        $this->trainee->forceFill(['is_active' => false])->save(); // the job exits right after marking (re-check fails)

        $markerAtUpdate = null;
        DB::listen(function ($query) use ($id, &$markerAtUpdate) {
            if (str_contains($query->sql, 'update "ai_plan_requests"') && in_array('running', $query->bindings, true)) {
                $markerAtUpdate = Cache::has(GenerateAiPlan::runningKey($id));
            }
        });
        $this->runJob($id);

        $this->assertTrue($markerAtUpdate, 'the marker must be written before the running update');
        $this->assertFalse(Cache::has(GenerateAiPlan::runningKey($id)));
        $this->assertSame('failed', $this->row($id)->status);
    }

    public function test_job_that_loses_the_race_to_a_cancel_leaves_no_marker(): void
    {
        $row = $this->makeRow($this->trainee, 'canceled', null, ['error_code' => 'canceled']);
        $this->runJob($row->id);

        $this->assertFalse(Cache::has(GenerateAiPlan::runningKey($row->id)));
    }

    public function test_slot_is_held_on_attempt_two_past_the_job_timeout_but_not_beyond_the_window(): void
    {
        Queue::fake();
        $timeout = (int) config('ai.plan_jobs.timeout');
        $this->assertGreaterThan($timeout, GenerateAiPlan::slotWindowSeconds());

        // Attempt 2 is running; started_at still holds the attempt-1 value (older than one timeout).
        $row = $this->makeRow($this->trainee, 'canceled', null, ['error_code' => 'canceled', 'attempts' => 2, 'started_at' => now()->subSeconds($timeout + 100), 'finished_at' => now()]);
        Cache::put(GenerateAiPlan::runningKey($row->id), 1, 600);

        $this->start()->assertStatus(409)->assertJsonPath('open_request_id', $row->id);

        // Past the whole window the row no longer holds the slot, marker or not.
        AiPlanRequest::query()->whereKey($row->id)->update(['started_at' => now()->subSeconds(GenerateAiPlan::slotWindowSeconds() + 10)]);
        $this->start()->assertStatus(202);
    }

    public function test_one_open_request_per_user_is_enforced_by_the_database(): void
    {
        $this->makeRow($this->trainee, 'queued');

        $this->expectException(UniqueConstraintViolationException::class);
        $this->makeRow($this->trainee, 'running');
    }

    public function test_conversation_helper_belongs_to_the_trainee(): void
    {
        $this->assertTrue(AiConversation::query()->ownedBy($this->trainee->id)->whereKey($this->conversationId)->exists());
    }
}
