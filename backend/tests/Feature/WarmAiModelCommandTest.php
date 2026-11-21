<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WarmAiModelCommandTest extends FeatureTestCase
{
    public function test_ollama_provider_posts_model_and_keep_alive_without_a_prompt(): void
    {
        config(['ai.provider' => 'ollama', 'ai.ollama.base_url' => 'http://127.0.0.1:11434', 'ai.ollama.model' => 'qwen2.5:3b', 'ai.ollama.keep_alive' => '10m']);
        Http::preventStrayRequests();
        Http::fake(['127.0.0.1:11434/*' => Http::response(['done' => true])]);

        $this->artisan('ai:warm-model')->assertExitCode(0);

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request): bool {
            return $request->url() === 'http://127.0.0.1:11434/api/generate'
                && $request->method() === 'POST'
                && $request->data() === ['model' => 'qwen2.5:3b', 'keep_alive' => '10m'];
        });
    }

    public function test_other_providers_do_nothing_and_exit_zero(): void
    {
        foreach ([null, '', 'groq', 'gemini'] as $provider) {
            config(['ai.provider' => $provider]);
            Http::preventStrayRequests();
            Http::fake();

            $this->artisan('ai:warm-model')->assertExitCode(0);
            Http::assertNothingSent();
        }
    }

    public function test_failure_exits_zero_and_logs_only_the_class_name(): void
    {
        config(['ai.provider' => 'ollama', 'ai.ollama.base_url' => 'http://127.0.0.1:11434']);
        Http::fake(['127.0.0.1:11434/*' => fn () => throw new ConnectionException('cURL error 7: secret-host:11434 refused')]);
        Log::spy();

        $this->artisan('ai:warm-model')->assertExitCode(0);

        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => $context === ['exception' => ConnectionException::class]);
    }

    public function test_http_error_status_exits_zero(): void
    {
        config(['ai.provider' => 'ollama', 'ai.ollama.base_url' => 'http://127.0.0.1:11434']);
        Http::fake(['127.0.0.1:11434/*' => Http::response('nope', 500)]);

        $this->artisan('ai:warm-model')->assertExitCode(0);
    }

    public function test_it_is_not_scheduled_unless_enabled(): void
    {
        $this->assertFalse((bool) config('ai.warmup.enabled'));
        $commands = collect(app(Schedule::class)->events())->map(fn ($event) => (string) $event->command)->implode(' ');

        $this->assertStringNotContainsString('ai:warm-model', $commands);
        $this->assertStringContainsString('ai:sweep-plan-requests', $commands);
    }
}
