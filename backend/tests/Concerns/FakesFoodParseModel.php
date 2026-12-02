<?php

namespace Tests\Concerns;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/** Fake the configured AI provider (Groq, OpenAI-compatible) for the food parser. Tests never reach a real network. */
trait FakesFoodParseModel
{
    protected function enableFoodParseModel(): void
    {
        config([
            'ai.provider' => 'groq',
            'ai.fallback_provider' => null,
            'ai.groq.key' => 'gsk_test_SECRET_KEY_DO_NOT_LEAK',
            'ai.retry.backoff_ms' => 0,
            'ai.food_parse.per_minute' => 1000,
            'ai.food_parse.per_day' => 10000,
        ]);
    }

    /** @return array<string, mixed> an OpenAI-style completion whose content is the given model answer */
    protected function modelReply(array|string $answer): array
    {
        return [
            'id' => 'chatcmpl-test',
            'model' => 'openai/gpt-oss-120b',
            'choices' => [['index' => 0, 'message' => ['role' => 'assistant', 'content' => is_string($answer) ? $answer : json_encode($answer, JSON_UNESCAPED_UNICODE)], 'finish_reason' => 'stop']],
            'usage' => ['prompt_tokens' => 100, 'completion_tokens' => 20, 'total_tokens' => 120],
        ];
    }

    /** One model item as the model would return it. @return array<string, mixed> */
    protected function modelItem(string $food, int|float|null $quantity = null, ?string $unit = null, ?string $preparation = null, ?string $size = null): array
    {
        return ['food' => $food, 'quantity' => $quantity, 'unit' => $unit, 'preparation' => $preparation, 'size' => $size];
    }

    /** @param  list<array<string, mixed>>  $items */
    protected function modelAnswer(array $items, bool $needsClarification = false, ?string $question = null): array
    {
        return $this->modelReply(['items' => $items, 'needs_clarification' => $needsClarification, 'clarification_question' => $question]);
    }

    /**
     * Queue replies in call order. A reply is a body array, ['status' => int, 'body' => array] or an Exception
     * (thrown by the HTTP client). Anything beyond the queue fails the test (stray requests are prevented).
     */
    protected function fakeFoodParseModel(array|ConnectionException ...$replies): void
    {
        Http::clearResolvedInstance(Factory::class);
        app()->forgetInstance(Factory::class);

        Http::preventStrayRequests();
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

        Http::fake(['api.groq.com/*' => $sequence]);
    }

    /** @return list<Request> */
    protected function foodParseRequests(): array
    {
        return Http::recorded()->map(fn (array $pair) => $pair[0])->all();
    }
}
