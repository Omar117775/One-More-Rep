<?php

namespace Tests\Feature;

use App\Exceptions\AI\AiInvalidOutputException;
use App\Exceptions\AI\AiProviderException;
use App\Models\AiConversation;
use App\Services\AI\AiProviderFactory;
use App\Services\AI\Parsers\Schemas;
use App\Services\AI\Providers\GeminiProvider;
use App\Services\AI\Providers\GroqProvider;
use App\Services\AI\Providers\NullProvider;
use App\Services\AI\Providers\OllamaProvider;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesUsers;
use Tests\Concerns\FakesAi;

/** Spartan AI provider layer: selection, the disabled state, request shape and secret hygiene. */
class AiProviderTest extends FeatureTestCase
{
    use CreatesUsers;
    use FakesAi;

    private function factory(): AiProviderFactory
    {
        return app(AiProviderFactory::class);
    }

    public function test_no_provider_configured_is_disabled(): void
    {
        config(['ai.provider' => null]);

        $this->assertInstanceOf(NullProvider::class, $this->factory()->make());
        $this->assertFalse($this->factory()->available());
    }

    public function test_provider_selection(): void
    {
        $this->enableGroq();
        $this->assertInstanceOf(GroqProvider::class, $this->factory()->make());

        config(['ai.provider' => 'ollama']);
        $this->assertInstanceOf(OllamaProvider::class, $this->factory()->make());

        config(['ai.provider' => 'gemini', 'ai.gemini.paid_tier' => true, 'ai.gemini.key' => 'gem-key']);
        $this->assertInstanceOf(GeminiProvider::class, $this->factory()->make());
    }

    public function test_gemini_refuses_to_start_without_paid_tier_flag_or_key(): void
    {
        config(['ai.provider' => 'gemini', 'ai.gemini.key' => 'gem-key', 'ai.gemini.paid_tier' => false]);
        $this->assertInstanceOf(NullProvider::class, $this->factory()->make());

        config(['ai.gemini.paid_tier' => true, 'ai.gemini.key' => '']);
        $this->assertInstanceOf(NullProvider::class, $this->factory()->make());
    }

    public function test_groq_without_key_and_unknown_provider_are_disabled(): void
    {
        config(['ai.provider' => 'groq', 'ai.groq.key' => null]);
        $this->assertInstanceOf(NullProvider::class, $this->factory()->make());

        config(['ai.provider' => 'skynet']);
        $this->assertInstanceOf(NullProvider::class, $this->factory()->make());
    }

    public function test_disabled_ai_returns_503_ai_unavailable_and_never_calls_out(): void
    {
        config(['ai.provider' => null]);
        Http::preventStrayRequests();
        $trainee = $this->createTrainee();
        Sanctum::actingAs($trainee);

        $this->postJson('/api/v1/ai/conversations', [])->assertStatus(503)->assertJsonPath('code', 'ai_unavailable');
        $this->assertDatabaseCount('ai_conversations', 0);

        $conversation = AiConversation::query()->forceCreate(['user_id' => $trainee->id, 'title' => 'x']);
        $this->postJson("/api/v1/ai/conversations/{$conversation->id}/messages", ['content' => 'Build me a workout'])
            ->assertStatus(503)->assertJsonPath('code', 'ai_unavailable');
        $this->assertDatabaseCount('ai_messages', 0);

        $this->getJson('/api/v1/ai/suggestions')->assertOk()->assertJsonPath('meta.available', false);
    }

    public function test_groq_request_uses_strict_json_schema_and_bearer_key(): void
    {
        $this->enableGroq();
        $this->fakeGroq($this->completion('{"in_scope":true,"category":"fitness_question","language":"en"}'));

        $result = $this->factory()->make()->structured([['role' => 'user', 'content' => 'hi']], Schemas::classification(), ['schema_name' => 'domain_classification']);

        $this->assertSame(['in_scope' => true, 'category' => 'fitness_question', 'language' => 'en'], $result->data);
        $this->assertSame(40, $result->totalTokens());

        Http::assertSent(function (Request $request) {
            $body = $request->data();

            return $request->url() === 'https://api.groq.com/openai/v1/chat/completions'
                && $request->hasHeader('Authorization', 'Bearer '.self::FAKE_KEY)
                && $body['model'] === 'openai/gpt-oss-20b'
                && $body['response_format']['type'] === 'json_schema'
                && $body['response_format']['json_schema']['strict'] === true
                && $body['response_format']['json_schema']['schema']['additionalProperties'] === false
                && $body['response_format']['json_schema']['schema']['required'] === ['in_scope', 'category', 'language']
                && $body['stream'] === false
                && ! array_key_exists('tools', $body)
                && isset($body['max_completion_tokens']);
        });
    }

    public function test_strict_schemas_require_every_property_and_forbid_extras(): void
    {
        $walk = function (array $schema) use (&$walk): void {
            if (($schema['type'] ?? null) === 'object') {
                $this->assertFalse($schema['additionalProperties']);
                $this->assertEqualsCanonicalizing(array_keys($schema['properties']), $schema['required']);
                array_map($walk, array_values($schema['properties']));
            }

            if (isset($schema['items'])) {
                $walk($schema['items']);
            }
        };

        foreach ([Schemas::classification(), Schemas::workoutPlan(), Schemas::nutritionPlan()] as $schema) {
            $walk($schema);
        }
    }

    public function test_ollama_uses_local_v1_endpoint_without_credentials(): void
    {
        config(['ai.provider' => 'ollama', 'ai.ollama.base_url' => 'http://127.0.0.1:11434', 'ai.ollama.model' => 'llama3.1']);
        Http::preventStrayRequests();
        Http::fake(['127.0.0.1:11434/*' => Http::response($this->completion('Train hard.'))]);

        $result = $this->factory()->make()->chat([['role' => 'user', 'content' => 'hi']]);

        $this->assertSame('Train hard.', $result->content);
        Http::assertSent(fn (Request $r) => $r->url() === 'http://127.0.0.1:11434/v1/chat/completions' && ! $r->hasHeader('Authorization'));
    }

    public function test_ollama_keeps_grammar_size_bounds_and_sends_keep_alive(): void
    {
        // 2026-11-16 performance audit: bounds cap generated tokens; keep_alive avoids cold model loads.
        config(['ai.provider' => 'ollama', 'ai.ollama.base_url' => 'http://127.0.0.1:11434', 'ai.ollama.model' => 'qwen2.5:3b', 'ai.ollama.keep_alive' => '30m']);
        Http::preventStrayRequests();
        Http::fake(['127.0.0.1:11434/*' => Http::response($this->completion('{"name":"P","notes":null,"days":[{"day_of_week":null,"meals":[{"name":"M","time":null,"items":[{"food":"oats","quantity":50,"unit":"g"}]}]}]}'))]);

        $this->factory()->make()->structured([['role' => 'user', 'content' => 'plan']], Schemas::nutritionPlan(), ['schema_name' => 'nutrition_plan']);

        Http::assertSent(function (Request $r) {
            $schema = $r->data()['response_format']['json_schema']['schema'];

            return $r->data()['keep_alive'] === '30m'
                && $schema['properties']['days']['maxItems'] === 1
                && $schema['properties']['days']['items']['properties']['meals']['maxItems'] === 4
                && $schema['properties']['days']['items']['properties']['meals']['items']['properties']['items']['maxItems'] === 4
                && $schema['properties']['name']['maxLength'] === 60;
        });
    }

    public function test_non_ollama_providers_get_size_keywords_stripped_from_strict_schemas(): void
    {
        $this->enableGroq();
        $this->fakeGroq($this->completion('{"name":"P","split":"Full","notes":null,"days":[]}'));

        try {
            $this->factory()->make()->structured([['role' => 'user', 'content' => 'plan']], Schemas::workoutPlan(), ['schema_name' => 'workout_plan']);
        } catch (\Throwable) {
            // The (empty) answer itself is irrelevant here; only the request body is asserted.
        }

        Http::assertSent(function (Request $r) {
            $json = json_encode($r->data()['response_format']['json_schema']['schema']);

            return ! str_contains($json, 'maxItems') && ! str_contains($json, 'maxLength') && ! array_key_exists('keep_alive', $r->data());
        });
    }

    public function test_stripping_keeps_a_property_that_is_named_like_a_size_keyword(): void
    {
        $this->enableGroq();
        $this->fakeGroq($this->completion('{"maxItems":3}'));
        $schema = ['type' => 'object', 'properties' => ['maxItems' => ['type' => 'integer', 'maxItems' => 9]], 'required' => ['maxItems'], 'additionalProperties' => false];

        $this->factory()->make()->structured([['role' => 'user', 'content' => 'x']], $schema, ['schema_name' => 't']);

        Http::assertSent(function (Request $r) {
            $sent = $r->data()['response_format']['json_schema']['schema'];

            return isset($sent['properties']['maxItems'])
                && ! isset($sent['properties']['maxItems']['maxItems'])
                && $sent['required'] === ['maxItems']
                && $sent['additionalProperties'] === false;
        });
    }

    public function test_ai_call_telemetry_contains_no_text(): void
    {
        config(['ai.provider' => 'ollama', 'ai.ollama.base_url' => 'http://127.0.0.1:11434', 'ai.ollama.model' => 'qwen2.5:3b']);
        Http::preventStrayRequests();
        Http::fake(['127.0.0.1:11434/*' => Http::response($this->completion('SECRET-ANSWER-TEXT'))]);
        Log::spy();

        $this->factory()->make()->chat([['role' => 'user', 'content' => 'SECRET-PROMPT-TEXT']]);

        Log::shouldHaveReceived('info')->withArgs(function (string $message, array $context = []) {
            $json = json_encode($context);

            return $message === 'ai.call'
                && array_keys($context) === ['provider', 'schema', 'ms', 'prompt_tokens', 'completion_tokens', 'max_tokens']
                && ! str_contains($json, 'SECRET');
        })->once();
    }

    public function test_default_ollama_model_is_the_provisional_qwen_model_from_config(): void
    {
        // The source default, independent of any local OLLAMA_MODEL override.
        $this->assertStringContainsString("env('OLLAMA_MODEL', 'qwen2.5:3b')", (string) file_get_contents(config_path('ai.php')));
    }

    public function test_in_production_ollama_is_allowed_only_on_private_or_listed_hosts(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        config(['ai.provider' => 'ollama', 'ai.ollama.model' => 'qwen2.5:3b', 'ai.ollama.allowed_hosts' => ['Ollama.']]);

        $allowed = ['http://127.0.0.1:11434', 'http://localhost:11434', 'http://10.0.0.5:11434', 'http://192.168.1.20:11434',
            'http://172.16.3.4:11434', 'http://[::1]:11434', 'http://[fd00::5]:11434', 'http://ollama:11434',
            'http://OLLAMA:11434', 'http://ollama.:11434', 'http://localhost.:11434', 'http://[::ffff:10.0.0.5]:11434',
            'http://[::ffff:127.0.0.1]:11434', 'http://[fe80::1]:11434'];
        foreach ($allowed as $url) {
            config(['ai.ollama.base_url' => $url]);
            $this->assertNotInstanceOf(NullProvider::class, $this->factory()->make(), $url);
        }

        $rejected = ['http://8.8.8.8:11434', 'https://ollama.example.com', 'http://user:pw@10.0.0.5:11434', 'ftp://10.0.0.5',
            'http://0.0.0.0:11434', 'http://[2001:4860::8888]:11434', 'not a url', '',
            'http://[::ffff:8.8.8.8]:11434', 'http://[::8.8.8.8]:11434', 'http://[64:ff9b::808:808]:11434',
            'http://[2002:808:808::1]:11434', 'http://[2001:0:4136:e378::1]:11434', 'http://[::]:11434',
            'http://2130706433:11434', 'http://0177.0.0.1:11434', 'http://100.64.0.1:11434'];
        foreach ($rejected as $url) {
            config(['ai.ollama.base_url' => $url]);
            $this->assertInstanceOf(NullProvider::class, $this->factory()->make(), $url);
        }
    }

    public function test_ollama_redirects_are_never_followed_and_count_as_provider_errors(): void
    {
        config(['ai.provider' => 'ollama', 'ai.ollama.base_url' => 'http://127.0.0.1:11434', 'ai.ollama.model' => 'qwen2.5:3b']);
        Http::preventStrayRequests();
        Http::fake([
            '127.0.0.1:11434/*' => Http::response('', 302, ['Location' => 'http://203.0.113.10/v1/chat/completions']),
            '203.0.113.10/*' => Http::response($this->completion('should never be reached')),
        ]);

        try {
            $this->factory()->make()->chat([['role' => 'user', 'content' => 'hi']]);
            $this->fail('Expected a provider exception.');
        } catch (AiProviderException) {
        }

        Http::assertSentCount(1);
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '203.0.113.10'));
    }

    public function test_http_errors_are_logged_with_status_only_and_the_key_never_leaks(): void
    {
        $this->enableGroq();
        Log::spy();
        $this->fakeGroq(['status' => 401, 'body' => ['error' => ['message' => 'Invalid API Key '.self::FAKE_KEY]]]);

        try {
            $this->factory()->make()->chat([['role' => 'user', 'content' => 'secret prompt text']]);
            $this->fail('Expected a provider exception.');
        } catch (AiProviderException $e) {
            $this->assertStringNotContainsString(self::FAKE_KEY, $e->getMessage());
            $this->assertSame('ai_provider_error', $e->errorCode);
        }

        Log::shouldHaveReceived('warning')->once()->withArgs(function (string $message, array $context = []) {
            return $context === ['provider' => 'groq', 'status' => 401]
                && ! str_contains(json_encode([$message, $context]), self::FAKE_KEY)
                && ! str_contains(json_encode([$message, $context]), 'secret prompt text');
        });
    }

    public function test_api_responses_never_contain_the_key_on_provider_failure(): void
    {
        $this->enableGroq();
        $trainee = $this->createTrainee();
        Sanctum::actingAs($trainee);
        config(['ai.retry.backoff_ms' => 0]);
        $this->fakeGroq(['status' => 500, 'body' => ['error' => 'boom '.self::FAKE_KEY]], ['status' => 500, 'body' => ['error' => 'boom '.self::FAKE_KEY]]);

        $conversation = $this->postJson('/api/v1/ai/conversations', [])->assertCreated()->json('data.id');
        $response = $this->postJson("/api/v1/ai/conversations/{$conversation}/messages", ['content' => 'Plan my workout split'])
            ->assertStatus(502)->assertJsonPath('code', 'ai_provider_error');

        $this->assertStringNotContainsString(self::FAKE_KEY, $response->getContent());
        $this->assertDatabaseCount('ai_messages', 0);
        $this->getJson('/api/v1/ai/suggestions')->assertOk();
        $this->assertStringNotContainsString(self::FAKE_KEY, $this->getJson('/api/v1/ai/suggestions')->getContent());
    }

    public function test_truncated_or_non_json_structured_output_is_invalid(): void
    {
        $this->enableGroq();

        $this->fakeGroq($this->completion('{"in_scope": tr', 'length'));
        $this->expectException(AiInvalidOutputException::class);
        $this->factory()->make()->structured([['role' => 'user', 'content' => 'x']], Schemas::classification());
    }

    public function test_non_json_structured_output_is_invalid(): void
    {
        $this->enableGroq();
        $this->fakeGroq($this->completion('Sure! Here is your plan'));

        $this->expectException(AiInvalidOutputException::class);
        $this->factory()->make()->structured([['role' => 'user', 'content' => 'x']], Schemas::classification());
    }
}
