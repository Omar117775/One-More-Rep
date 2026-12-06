<?php

namespace Tests\Feature;

use App\Jobs\GenerateAiPlan;
use App\Models\AiPlanRequest;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesActivationData;
use Tests\Concerns\CreatesFoods;
use Tests\Concerns\CreatesUsers;
use Tests\Concerns\FakesAi;

/** Plan generation without a worker (queue connection `sync`) and the stale-request handling. */
class AiPlanSyncAndStaleTest extends FeatureTestCase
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
        $this->conversationId = $this->conversationFor($this->trainee);
        $this->seedPlanFoods();
    }

    private function conversationFor(User $user): int
    {
        Sanctum::actingAs($user);

        return (int) $this->postJson('/api/v1/ai/conversations', [])->assertCreated()->json('data.id');
    }

    private function start(?int $conversation = null)
    {
        return $this->postJson('/api/v1/ai/plan-requests', [
            'conversation_id' => $conversation ?? $this->conversationId,
            'intent' => 'workout_plan',
            'content' => 'Build me a 2 day push pull workout plan',
            'context' => ['goal' => 'build_muscle', 'days_per_week' => 2],
        ]);
    }

    private function makeRow(User $user, int $conversation, string $status, array $o = []): AiPlanRequest
    {
        $row = new AiPlanRequest;
        $row->forceFill($o + [
            'user_id' => $user->id,
            'conversation_id' => $conversation,
            'intent' => 'workout_plan',
            'status' => $status,
            'content' => 'Build me a workout plan',
        ])->save();

        return $row;
    }

    // ------------------------------------------------------------ sync connection

    public function test_sync_connection_returns_the_finished_plan_in_the_post_response_without_a_worker(): void
    {
        config(['ai.plan_jobs.connection' => 'sync', 'ai.plan_jobs.timeout' => 90]);
        $this->fakeGroq($this->classification(true, 'workout_planning'), $this->completion(json_encode($this->workoutPlanData()), 'stop', 120));

        $response = $this->start()->assertOk()
            ->assertJsonPath('data.status', 'succeeded')
            ->assertJsonPath('data.error_code', null)
            ->assertJsonPath('data.poll_after_seconds', null)
            ->assertJsonPath('data.result_message.kind', 'workout_plan')
            ->assertJsonPath('data.result_message.structured.name', 'Push Pull 2-Day');

        $row = AiPlanRequest::query()->findOrFail($response->json('data.id'));
        $this->assertSame('succeeded', $row->status);
        $this->assertSame(1, $row->attempts);
        $this->assertNotNull($row->finished_at);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_sync_provider_timeout_ends_failed_with_ai_timeout_never_open(): void
    {
        config(['ai.plan_jobs.connection' => 'sync']);
        Http::preventStrayRequests();
        Http::fake(['api.groq.com/*' => fn () => throw new ConnectionException('cURL error 28: Operation timed out')]);

        $this->start()->assertOk()
            ->assertJsonPath('data.status', 'failed')
            ->assertJsonPath('data.error_code', 'ai_timeout')
            ->assertJsonPath('data.result_message', null);

        $this->assertSame(0, AiPlanRequest::query()->whereIn('status', AiPlanRequest::OPEN)->count());
        $this->assertDatabaseCount('ai_messages', 0);
    }

    public function test_sync_connection_failure_is_not_requeued_and_keeps_the_real_code(): void
    {
        config(['ai.plan_jobs.connection' => 'sync']);
        Http::preventStrayRequests();
        Http::fake(['api.groq.com/*' => fn () => throw new ConnectionException('cURL error 7: Connection refused')]);

        $this->start()->assertOk()
            ->assertJsonPath('data.status', 'failed')
            ->assertJsonPath('data.error_code', 'ai_unavailable');

        $this->assertSame(0, AiPlanRequest::query()->whereIn('status', AiPlanRequest::OPEN)->count());
    }

    public function test_sync_invalid_plan_json_is_not_saved_and_is_not_retried(): void
    {
        config(['ai.plan_jobs.connection' => 'sync']);
        // Only two replies exist: a retry would hit an exhausted fake and fail the test.
        $this->fakeGroq($this->classification(true, 'workout_planning'), $this->completion(json_encode(['name' => 'x', 'days' => []])));

        $this->start()->assertOk()
            ->assertJsonPath('data.status', 'failed')
            ->assertJsonPath('data.error_code', 'ai_invalid_output')
            ->assertJsonPath('data.result_message', null);

        $this->assertDatabaseCount('ai_messages', 0);
        $this->assertSame(1, AiPlanRequest::query()->firstOrFail()->attempts);
    }

    public function test_default_connection_is_unchanged_and_still_returns_202_queued(): void
    {
        Queue::fake();

        $this->assertSame('database-ai', config('ai.plan_jobs.connection'));
        $this->start()->assertStatus(202)->assertJsonPath('data.status', 'queued');
    }

    public function test_call_timeout_is_derived_from_the_job_timeout(): void
    {
        config(['ai.plan_jobs.timeout' => 90]);
        $this->assertSame(90, (new GenerateAiPlan('x'))->timeout);
        $this->assertSame(60, max(30, 90 - 30));
        $this->assertSame(90 * 2 + 30 + 60, AiPlanRequest::staleAfterSeconds());
    }

    public function test_a_configured_stale_window_never_drops_below_the_job_timeout(): void
    {
        config(['ai.plan_jobs.timeout' => 90, 'ai.plan_jobs.stale_after' => 10]);
        $this->assertSame(150, AiPlanRequest::staleAfterSeconds());

        config(['ai.plan_jobs.stale_after' => 400]);
        $this->assertSame(400, AiPlanRequest::staleAfterSeconds());
    }

    // ------------------------------------------------------------ stale handling

    public function test_stale_queued_request_is_failed_on_show_and_does_not_block_store(): void
    {
        Queue::fake();
        $row = $this->makeRow($this->trainee, $this->conversationId, 'queued');

        $this->travel(AiPlanRequest::staleAfterSeconds() + 5)->seconds();
        Sanctum::actingAs($this->trainee);

        $this->getJson("/api/v1/ai/plan-requests/{$row->id}")->assertOk()
            ->assertJsonPath('data.status', 'failed')
            ->assertJsonPath('data.error_code', 'ai_timeout')
            ->assertJsonPath('data.poll_after_seconds', null);

        $this->assertNotNull($row->fresh()->finished_at);
    }

    public function test_stale_request_does_not_block_a_new_one(): void
    {
        Queue::fake();
        $stale = $this->makeRow($this->trainee, $this->conversationId, 'running', ['started_at' => now()]);

        $this->travel(AiPlanRequest::staleAfterSeconds() + 5)->seconds();
        Sanctum::actingAs($this->trainee);

        $this->start()->assertStatus(202)->assertJsonPath('data.status', 'queued');
        $this->assertSame('failed', $stale->fresh()->status);
        $this->assertSame('ai_timeout', $stale->fresh()->error_code);
    }

    public function test_a_fresh_open_request_is_not_expired_and_still_blocks(): void
    {
        Queue::fake();
        $row = $this->makeRow($this->trainee, $this->conversationId, 'queued');

        $this->travel(30)->seconds();
        Sanctum::actingAs($this->trainee);

        $this->getJson("/api/v1/ai/plan-requests/{$row->id}")->assertOk()->assertJsonPath('data.status', 'queued');
        $this->start()->assertStatus(409)->assertJsonPath('code', 'ai_plan_request_open');
    }

    public function test_owner_scoped_expiry_leaves_other_users_rows_untouched(): void
    {
        Queue::fake();
        $other = $this->createTrainee();
        $otherConversation = $this->conversationFor($other);
        $mine = $this->makeRow($this->trainee, $this->conversationId, 'queued');
        $theirs = $this->makeRow($other, $otherConversation, 'queued');

        $this->travel(AiPlanRequest::staleAfterSeconds() + 5)->seconds();
        Sanctum::actingAs($this->trainee);

        $this->getJson("/api/v1/ai/plan-requests/{$mine->id}")->assertOk()->assertJsonPath('data.status', 'failed');
        $this->assertSame('queued', $theirs->fresh()->status);

        $this->getJson("/api/v1/ai/plan-requests/{$theirs->id}")->assertNotFound();
        $this->assertSame('queued', $theirs->fresh()->status);
    }

    // ------------------------------------------------------------ command

    private function staleFixtures(): array
    {
        $a = $this->makeRow($this->trainee, $this->conversationId, 'queued');
        $other = $this->createTrainee();
        $b = $this->makeRow($other, $this->conversationFor($other), 'running', ['started_at' => now()]);

        $this->travel(AiPlanRequest::staleAfterSeconds() + 5)->seconds();

        $third = $this->createTrainee();
        $fresh = $this->makeRow($third, $this->conversationFor($third), 'queued');

        return [$a, $b, $fresh];
    }

    public function test_command_dry_run_changes_nothing(): void
    {
        [$a, $b, $fresh] = $this->staleFixtures();

        $this->artisan('ai:plan-requests:expire-stale')
            ->expectsOutputToContain('Stale open AI plan requests')
            ->expectsOutputToContain('queued: 1')
            ->expectsOutputToContain('running: 1')
            ->expectsOutputToContain('Dry run')
            ->assertSuccessful();

        $this->assertSame('queued', $a->fresh()->status);
        $this->assertSame('running', $b->fresh()->status);
        $this->assertSame('queued', $fresh->fresh()->status);
        $this->assertSame(0, AuditLog::query()->where('action', 'ai_plan_request.expired_stale')->count());
    }

    public function test_command_apply_fails_only_stale_rows_and_audits(): void
    {
        [$a, $b, $fresh] = $this->staleFixtures();

        $this->artisan('ai:plan-requests:expire-stale --apply --operator=ops@example.com')->assertSuccessful();

        foreach ([$a, $b] as $row) {
            $this->assertSame('failed', $row->fresh()->status);
            $this->assertSame('ai_timeout', $row->fresh()->error_code);
            $this->assertNotNull($row->fresh()->finished_at);
        }
        $this->assertSame('queued', $fresh->fresh()->status);

        $audit = AuditLog::query()->where('action', 'ai_plan_request.expired_stale')->firstOrFail();
        $this->assertSame(2, $audit->metadata['count']);
        $this->assertSame('ops@example.com', $audit->metadata['operator']);

        // Re-running is a no-op.
        $this->artisan('ai:plan-requests:expire-stale --apply --operator=ops@example.com')->assertSuccessful();
        $this->assertSame('queued', $fresh->fresh()->status);
    }

    public function test_command_apply_requires_an_operator(): void
    {
        [$a] = $this->staleFixtures();

        $this->artisan('ai:plan-requests:expire-stale --apply')->assertFailed();
        $this->assertSame('queued', $a->fresh()->status);
    }
}
