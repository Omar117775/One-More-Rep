<?php

namespace Tests\Feature;

use App\Exceptions\AI\AiInvalidOutputException;
use App\Exceptions\AI\AiProviderException;
use App\Models\AiMessage;
use App\Services\AI\AiProviderFactory;
use App\Services\AI\Providers\FallbackProvider;
use App\Services\AI\Providers\GroqProvider;
use App\Services\AI\Providers\XaiProvider;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesUsers;
use Tests\Concerns\FakesAi;

/** xAI primary with an automatic Groq fallback: when it triggers, when it must not, the breaker, logging. HTTP is faked. */
class AiFallbackTest extends FeatureTestCase
{
    use CreatesUsers;
    use FakesAi;

    private const XAI_KEY = 'xai_test_SECRET_KEY_DO_NOT_LEAK';

    private const QUESTION = 'How many sets and reps should I do for chest training?';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'ai.provider' => 'xai', 'ai.xai.key' => self::XAI_KEY, 'ai.xai.model' => 'grok-4.20-0309-non-reasoning',
            'ai.fallback_provider' => 'groq', 'ai.groq.key' => self::FAKE_KEY,
            'ai.limits.per_minute' => 1000, 'ai.limits.per_day' => 10000, 'ai.limits.global_per_minute' => 10000, 'ai.limits.global_per_day' => 100000,
            'ai.retry.backoff_ms' => 0, 'ai.breaker.threshold' => 2, 'ai.breaker.cooldown' => 60, 'ai.knowledge.enabled' => false,
        ]);
        Cache::flush();
        Sanctum::actingAs($this->createTrainee());
    }

    /** @param  array<string, mixed>  $body */
    private function xaiBody(array $body): array
    {
        $body['model'] = 'grok-4.20-0309-non-reasoning';

        return $body;
    }

    /**
     * Fresh HTTP fake with one reply queue per provider host. A reply is a body array, ['status' => int, 'body' => array|string] or a ConnectionException.
     *
     * @param  list<mixed>  $xai
     * @param  list<mixed>  $groq
     */
    private function fakeBoth(array $xai, array $groq): void
    {
        Http::clearResolvedInstance(Factory::class);
        app()->forgetInstance(Factory::class);
        Http::preventStrayRequests();

        $queue = function (array $replies) {
            $sequence = Http::sequence();
            foreach ($replies as $reply) {
                if ($reply instanceof ConnectionException) {
                    $sequence->pushFailedConnection($reply->getMessage());
                } elseif (is_int($reply['status'] ?? null)) {
                    $sequence->push($reply['body'] ?? [], $reply['status']);
                } else {
                    $sequence->push($reply);
                }
            }

            return $sequence;
        };

        Http::fake(['api.x.ai/*' => $queue($xai), 'api.groq.com/*' => $queue($groq)]);
    }

    private function conversation(): int
    {
        return (int) $this->postJson('/api/v1/ai/conversations', [])->assertCreated()->json('data.id');
    }

    private function ask(int $id, string $content = self::QUESTION)
    {
        return $this->postJson("/api/v1/ai/conversations/{$id}/messages", ['content' => $content]);
    }

    /** @return list<Request> */
    private function requestsTo(string $host): array
    {
        return array_values(array_filter($this->sentRequests(), fn (Request $r) => str_contains($r->url(), $host)));
    }

    public function test_the_factory_wraps_a_configured_primary_and_secondary_and_otherwise_returns_the_primary(): void
    {
        $factory = app(AiProviderFactory::class);
        $this->assertInstanceOf(FallbackProvider::class, $factory->make());
        $this->assertSame('xai', $factory->make()->name());

        config(['ai.fallback_provider' => 'xai']); // same as the primary: no wrapper
        $this->assertInstanceOf(XaiProvider::class, $factory->make());

        config(['ai.fallback_provider' => 'groq', 'ai.groq.key' => null]); // unusable secondary: primary alone
        $this->assertInstanceOf(XaiProvider::class, $factory->make());

        config(['ai.fallback_provider' => '', 'ai.groq.key' => self::FAKE_KEY]);
        $this->assertInstanceOf(XaiProvider::class, $factory->make());

        config(['ai.provider' => 'groq', 'ai.fallback_provider' => 'xai']); // either order works
        $this->assertInstanceOf(FallbackProvider::class, $factory->make());
    }

    public function test_a_healthy_primary_answers_and_the_secondary_is_never_called(): void
    {
        $this->fakeBoth([$this->xaiBody($this->classification()), $this->xaiBody($this->completion('Primary answer.'))], []);

        $this->ask($this->conversation())->assertCreated()->assertJsonPath('data.content', 'Primary answer.');

        $this->assertCount(2, $this->requestsTo('api.x.ai'));
        $this->assertCount(0, $this->requestsTo('api.groq.com'));
        $this->assertSame('grok-4.20-0309-non-reasoning', AiMessage::query()->where('role', 'assistant')->latest('id')->value('model'));
    }

    public function test_a_primary_500_falls_back_without_retrying_the_primary_and_the_model_reflects_the_secondary(): void
    {
        $this->fakeBoth(
            [['status' => 500, 'body' => ['error' => 'boom']], ['status' => 500, 'body' => ['error' => 'boom']]],
            [$this->classification(), $this->completion('Secondary answer.')],
        );

        $this->ask($this->conversation())->assertCreated()->assertJsonPath('data.content', 'Secondary answer.');

        $this->assertCount(2, $this->requestsTo('api.x.ai'), 'one attempt per call, no same-provider retry');
        $this->assertCount(2, $this->requestsTo('api.groq.com'));
        $this->assertSame('openai/gpt-oss-120b', AiMessage::query()->where('role', 'assistant')->latest('id')->value('model'));
    }

    /** @return array<string, array{0: mixed}> */
    public static function transientPrimaryFailures(): array
    {
        return [
            '429 rate limit' => [['status' => 429, 'body' => ['error' => 'rate']]],
            '503 overloaded' => [['status' => 503, 'body' => ['error' => 'overloaded']]],
            '402 payment required' => [['status' => 402, 'body' => ['error' => 'pay']]],
            '403 credits exhausted' => [['status' => 403, 'body' => ['error' => 'Your team has no credits or licenses. Purchase credits.']]],
            '401 quota exceeded' => [['status' => 401, 'body' => ['error' => 'Billing quota exceeded']]],
        ];
    }

    #[DataProvider('transientPrimaryFailures')]
    public function test_transient_and_quota_failures_of_the_primary_fall_back(array $failure): void
    {
        $this->fakeBoth([$failure, $failure], [$this->classification(), $this->completion('Secondary answer.')]);

        $this->ask($this->conversation())->assertCreated()->assertJsonPath('data.content', 'Secondary answer.');
    }

    public function test_a_primary_timeout_and_a_connection_error_fall_back(): void
    {
        foreach (['cURL error 28: Operation timed out after 15001 milliseconds', 'cURL error 7: Failed to connect to api.x.ai'] as $message) {
            Cache::flush();
            $down = new ConnectionException($message);
            $this->fakeBoth([$down, $down], [$this->classification(), $this->completion('Secondary answer.')]);

            $this->ask($this->conversation())->assertCreated()->assertJsonPath('data.content', 'Secondary answer.');
        }
    }

    public function test_our_own_errors_never_fall_back(): void
    {
        foreach ([
            ['status' => 400, 'body' => ['error' => 'bad schema']],
            ['status' => 401, 'body' => ['error' => 'Incorrect API key provided']],
            ['status' => 404, 'body' => ['error' => 'model not found']],
            ['status' => 422, 'body' => ['error' => 'unprocessable']],
        ] as $failure) {
            Cache::flush();
            $this->fakeBoth([$failure], [$this->classification(), $this->completion('Must not be used.')]);
            $before = AiMessage::query()->count();

            $this->ask($this->conversation())->assertStatus(502)->assertJsonPath('code', 'ai_provider_error');

            $this->assertCount(0, $this->requestsTo('api.groq.com'), 'status '.$failure['status']);
            $this->assertSame($before, AiMessage::query()->count());
        }
    }

    public function test_invalid_output_from_the_primary_is_not_a_reason_to_fall_back(): void
    {
        $empty = ['model' => 'grok-4.20-0309-non-reasoning', 'choices' => [['message' => ['content' => ''], 'finish_reason' => 'stop']], 'usage' => []];
        $this->fakeBoth([$empty], [$this->completion('Must not be used.')]);

        $this->expectException(AiInvalidOutputException::class);
        try {
            app(AiProviderFactory::class)->make()->chat([['role' => 'user', 'content' => 'hi']]);
        } finally {
            $this->assertCount(0, $this->requestsTo('api.groq.com'));
        }
    }

    public function test_both_providers_down_is_502_and_nothing_is_saved(): void
    {
        $this->fakeBoth([['status' => 500], ['status' => 500]], [['status' => 500], ['status' => 500]]);
        $id = $this->conversation();

        $this->ask($id)->assertStatus(502)->assertJsonPath('code', 'ai_provider_error');

        $this->assertSame(0, AiMessage::query()->count());
    }

    public function test_the_breaker_skips_a_failing_primary_on_the_next_turn(): void
    {
        $this->fakeBoth(
            [['status' => 500], ['status' => 500]],
            [$this->classification(), $this->completion('One.'), $this->classification(), $this->completion('Two.')],
        );
        $id = $this->conversation();

        $this->ask($id)->assertCreated()->assertJsonPath('data.content', 'One.');
        $this->assertCount(2, $this->requestsTo('api.x.ai'));

        // Two consecutive primary failures (threshold 2) opened the breaker: the next turn goes straight to the secondary.
        $this->ask($id)->assertCreated()->assertJsonPath('data.content', 'Two.');
        $this->assertCount(2, $this->requestsTo('api.x.ai'));
        $this->assertCount(4, $this->requestsTo('api.groq.com'));
    }

    public function test_a_success_resets_the_failure_count(): void
    {
        $this->fakeBoth(
            [['status' => 500], $this->xaiBody($this->completion('ok')), ['status' => 500]],
            [$this->completion('s1'), $this->completion('s2')],
        );
        $provider = app(AiProviderFactory::class)->make();

        $provider->chat([['role' => 'user', 'content' => 'a']]);
        $provider->chat([['role' => 'user', 'content' => 'b']]);
        $provider->chat([['role' => 'user', 'content' => 'c']]);

        // fail, success, fail: never two in a row, so the primary is still tried.
        $this->assertCount(3, $this->requestsTo('api.x.ai'));
    }

    public function test_the_secondary_is_not_called_when_the_turn_deadline_has_no_time_left(): void
    {
        $this->fakeBoth([['status' => 500]], [$this->completion('Too late.')]);
        $provider = app(AiProviderFactory::class)->make();
        $this->assertInstanceOf(FallbackProvider::class, $provider);
        $provider->withDeadline(microtime(true) + 1);

        try {
            $provider->chat([['role' => 'user', 'content' => 'hi']]);
            $this->fail('Expected the primary failure.');
        } catch (AiProviderException $e) {
            $this->assertSame(502, $e->getStatusCode());
        }

        $this->assertCount(0, $this->requestsTo('api.groq.com'));
    }

    public function test_the_secondary_answers_within_the_remaining_turn_deadline(): void
    {
        $this->fakeBoth([['status' => 500]], [$this->completion('Answer.')]);
        $provider = app(AiProviderFactory::class)->make();
        $provider->withDeadline(microtime(true) + 9.5);

        $result = $provider->chat([['role' => 'user', 'content' => 'hi']], ['timeout' => 30]);

        $this->assertSame('Answer.', $result->content);
        $this->assertSame('groq', $provider->answeredBy());
    }

    public function test_fallback_logging_has_the_documented_shape(): void
    {
        $this->fakeBoth([['status' => 500], ['status' => 500]], [$this->classification(), $this->completion('Answer.')]);
        Log::spy();

        $this->ask($this->conversation())->assertCreated();

        Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context = []) => $message === 'ai.fallback'
            && $context === ['provider' => 'xai', 'status' => 500, 'fallback' => true])->atLeast()->once();
    }

    public function test_no_log_line_carries_prompt_text_answer_text_or_a_key(): void
    {
        $logs = [];
        Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$logs) {
            $logs[] = $e->message.' '.json_encode($e->context, JSON_UNESCAPED_UNICODE);
        });
        $this->fakeBoth([['status' => 500], ['status' => 500]], [$this->classification(), $this->completion('SECRET-ANSWER-TEXT')]);

        $this->ask($this->conversation(), 'How many sets and reps should I do for chest training? SECRET-PROMPT-TEXT')->assertCreated();

        $joined = implode("\n", $logs);
        $this->assertStringContainsString('ai.fallback', $joined);
        $this->assertStringNotContainsString('SECRET', $joined);
        $this->assertStringNotContainsString(self::XAI_KEY, $joined);
        $this->assertStringNotContainsString(self::FAKE_KEY, $joined);
    }

    public function test_the_primary_request_carries_the_key_only_as_a_bearer_header(): void
    {
        $this->fakeBoth([$this->xaiBody($this->classification()), $this->xaiBody($this->completion('ok'))], []);

        $this->ask($this->conversation())->assertCreated();

        foreach ($this->requestsTo('api.x.ai') as $request) {
            $this->assertSame(['Bearer '.self::XAI_KEY], $request->header('Authorization'));
            $this->assertStringNotContainsString(self::XAI_KEY, json_encode($request->data()));
            $this->assertStringNotContainsString(self::FAKE_KEY, json_encode($request->data()));
        }
    }

    public function test_the_groq_provider_is_used_alone_when_it_is_the_only_one(): void
    {
        config(['ai.provider' => 'groq', 'ai.fallback_provider' => null]);

        $this->assertInstanceOf(GroqProvider::class, app(AiProviderFactory::class)->make());
    }

    public function test_a_plan_job_secondary_never_outlives_the_job_deadline(): void
    {
        // Long (queue) calls: primary fails and no time is left before the job deadline: the secondary is not called.
        $this->fakeBoth([['status' => 500]], [$this->completion('Too late.')]);
        $provider = app(AiProviderFactory::class)->make();
        $provider->withDeadline(microtime(true) + 1);

        try {
            $provider->chat([['role' => 'user', 'content' => 'hi']], ['long_timeout' => true, 'timeout' => 540]);
            $this->fail('Expected the primary failure.');
        } catch (AiProviderException) {
        }
        $this->assertCount(0, $this->requestsTo('api.groq.com'));

        // With time left it is called, and answers.
        $this->fakeBoth([['status' => 500]], [$this->completion('In time.')]);
        $provider = app(AiProviderFactory::class)->make();
        $provider->withDeadline(microtime(true) + 300);

        $this->assertSame('In time.', $provider->chat([['role' => 'user', 'content' => 'hi']], ['long_timeout' => true, 'timeout' => 540])->content);
    }

    public function test_the_provider_name_is_the_one_that_answered(): void
    {
        $this->fakeBoth([['status' => 500]], [$this->completion('Secondary.')]);
        $provider = app(AiProviderFactory::class)->make();
        $this->assertSame('xai', $provider->name());

        $provider->chat([['role' => 'user', 'content' => 'hi']]);

        $this->assertSame('groq', $provider->name());
    }
}
