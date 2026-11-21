<?php

namespace Tests\Concerns;

use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/** Fake Groq (OpenAI-compatible) replies. Tests never reach a real network. */
trait FakesAi
{
    public const FAKE_KEY = 'gsk_test_SECRET_KEY_DO_NOT_LEAK';

    protected function enableGroq(): void
    {
        config(['ai.provider' => 'groq', 'ai.groq.key' => self::FAKE_KEY]);
    }

    /** An OpenAI-style completion body. */
    protected function completion(string $content, string $finish = 'stop', int $tokens = 40): array
    {
        return [
            'id' => 'chatcmpl-test',
            'model' => 'openai/gpt-oss-120b',
            'choices' => [['index' => 0, 'message' => ['role' => 'assistant', 'content' => $content], 'finish_reason' => $finish]],
            'usage' => ['prompt_tokens' => $tokens - 10, 'completion_tokens' => 10, 'total_tokens' => $tokens],
        ];
    }

    protected function classification(bool $inScope = true, string $category = 'fitness_question', string $language = 'en'): array
    {
        return $this->completion(json_encode(['in_scope' => $inScope, 'category' => $inScope ? $category : 'out_of_scope', 'language' => $language]));
    }

    /** Queue replies in call order (classifier first, then the answer). Anything beyond the queue fails the test. */
    protected function fakeGroq(array ...$replies): void
    {
        // A fresh HTTP factory per call: stubs from an earlier (exhausted) fake would otherwise match first.
        Http::clearResolvedInstance(Factory::class);
        app()->forgetInstance(Factory::class);

        Http::preventStrayRequests();
        $sequence = Http::sequence();

        foreach ($replies as $reply) {
            is_int($reply['status'] ?? null) ? $sequence->push($reply['body'] ?? [], $reply['status']) : $sequence->push($reply);
        }

        Http::fake(['api.groq.com/*' => $sequence]);
    }

    /** @return list<Request> */
    protected function sentRequests(): array
    {
        return Http::recorded()->map(fn (array $pair) => $pair[0])->all();
    }

    protected function httpRecordedCount(): int
    {
        return count(Http::recorded());
    }

    /** @return array<string, mixed> */
    protected function workoutPlanData(array $overrides = []): array
    {
        return array_replace([
            'name' => 'Push Pull 2-Day',
            'split' => 'Push / Pull',
            'notes' => 'Add weight when all reps are clean.',
            'days' => [
                ['day_number' => 1, 'name' => 'Push', 'exercises' => [
                    ['name' => 'barbell bench press', 'sets' => 4, 'reps_min' => 6, 'reps_max' => 8, 'rest_seconds' => 120, 'instructions' => 'Control the bar.', 'notes' => null],
                    ['name' => 'Sandbag Slam', 'sets' => 3, 'reps_min' => 12, 'reps_max' => 12, 'rest_seconds' => 45, 'instructions' => null, 'notes' => 'Explosive.'],
                ]],
                ['day_number' => 3, 'name' => 'Pull', 'exercises' => [
                    ['name' => 'Sandbag Slam', 'sets' => 2, 'reps_min' => 10, 'reps_max' => 15, 'rest_seconds' => 60, 'instructions' => null, 'notes' => null],
                ]],
            ],
        ], $overrides);
    }

    /**
     * What the model returns for a nutrition plan: foods and amounts ONLY (no kcal, macros or totals). Needs
     * seedPlanFoods() so the names resolve against the food database (the class must use CreatesFoods).
     *
     * @return array<string, mixed>
     */
    protected function nutritionPlanData(array $overrides = []): array
    {
        $item = fn (string $food, float $qty, string $unit) => ['food' => $food, 'quantity' => $qty, 'unit' => $unit];

        return array_replace([
            'name' => 'Lean Gain 2000',
            'notes' => 'Drink water through the day.',
            'days' => [[
                'day_of_week' => null,
                'meals' => [
                    ['name' => 'Breakfast', 'time' => '08:00', 'items' => [
                        $item('Oats', 80, 'g'),
                        $item('Cooked eggs', 3, 'piece'),
                    ]],
                    ['name' => 'Lunch', 'time' => '13:00', 'items' => [
                        $item('Chicken breast', 200, 'g'),
                        $item('Rice', 200, 'g'),
                    ]],
                    ['name' => 'Dinner', 'time' => null, 'items' => [
                        $item('Salmon', 180, 'g'),
                    ]],
                    ['name' => 'Snacks', 'time' => '17:00', 'items' => [
                        $item('Greek yogurt', 200, 'g'),
                        $item('Banana', 1, 'piece'),
                        $item('Almonds', 30, 'g'),
                        $item('Olive oil', 1, 'tbsp'),
                    ]],
                ],
            ]],
        ], $overrides);
    }

    /**
     * Catalog foods for nutritionPlanData() (per-100 g values; portions for the piece/tbsp items). The computed day
     * total is 2006 kcal. @return array<string, \App\Models\Food>
     */
    protected function seedPlanFoods(): array
    {
        $food = fn (string $name, float $kcal, float $p, float $c, float $f) => $this->makeFood(['name_en' => $name, 'kcal' => $kcal, 'protein_g' => $p, 'carbs_g' => $c, 'fat_g' => $f]);

        $foods = [
            'oats' => $food('Oats', 389, 13.2, 66, 6.9),
            'eggs' => $food('Cooked eggs', 143, 12.6, 0.7, 9.5),
            'chicken' => $food('Chicken breast', 165, 31, 0, 3.6),
            'rice' => $food('Rice', 130, 2.7, 28, 0.3),
            'salmon' => $food('Salmon', 208, 20, 0, 13),
            'yogurt' => $food('Greek yogurt', 59, 10, 3.6, 0.4),
            'banana' => $food('Banana', 89, 1.1, 23, 0.3),
            'almonds' => $food('Almonds', 579, 21, 22, 50),
            'oil' => $food('Olive oil', 884, 0, 0, 100),
        ];
        $this->makePortion($foods['eggs'], 'piece', 50, true);
        $this->makePortion($foods['banana'], 'piece', 118, true);
        $this->makePortion($foods['oil'], 'tbsp', 13.5);

        return $foods;
    }
}
