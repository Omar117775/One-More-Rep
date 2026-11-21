<?php

namespace App\Services\AI\Parsers;

use App\Enums\Enums\FoodUnit;

/**
 * JSON schemas for strict structured outputs (Groq): every property is required, additionalProperties is false and
 * optional values are `null` unions. Numeric bounds are NOT expressed here (strict mode does not support them
 * everywhere); the parsers enforce every bound server-side.
 */
final class Schemas
{
    public const CATEGORIES = [
        'workout_planning', 'exercise_programming', 'training_split', 'sets_reps', 'rest', 'progression', 'fitness_question',
        'nutrition_planning', 'meal_structure', 'calories_macros', 'nutrition_question', 'out_of_scope',
    ];

    /** @return array<string, mixed> */
    public static function classification(): array
    {
        return self::object([
            'in_scope' => ['type' => 'boolean'],
            'category' => ['type' => 'string', 'enum' => self::CATEGORIES],
            'language' => ['type' => 'string', 'enum' => ['en', 'ar', 'other']],
        ]);
    }

    /** @return array<string, mixed> */
    public static function workoutPlan(): array
    {
        // Size bounds (maxItems / maxLength) are enforced by Ollama's grammar-constrained decoding: on CPU every output
        // token costs ~0.17 s, so they cap generation time (2026-11-16 audit: 1,773 tokens / 288 s before). Providers
        // that do not support these keywords get them stripped (OpenAiCompatibleProvider::prepareSchema).
        return self::object([
            'name' => self::str(60),
            'split' => self::str(40),
            'notes' => self::nullableString(240),
            'days' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 7, 'items' => self::object([
                'day_number' => ['type' => 'integer'],
                'name' => self::str(40),
                'exercises' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 6, 'items' => self::object([
                    'name' => self::str(60),
                    'sets' => ['type' => 'integer'],
                    'reps_min' => ['type' => 'integer'],
                    'reps_max' => ['type' => 'integer'],
                    'rest_seconds' => ['type' => 'integer'],
                    'instructions' => self::nullableString(140),
                    'notes' => self::nullableString(90),
                ])],
            ])],
        ]);
    }

    /**
     * The model proposes foods and amounts ONLY. It never supplies kcal, macros or totals: the backend resolves every
     * food against the food database and computes all numbers (NutritionPlanResolver).
     *
     * @return array<string, mixed>
     */
    public static function nutritionPlan(): array
    {
        // One every-day template of at most 4 meals x 4 items. Without these grammar-enforced bounds the 3B model ran to
        // the 2,500-token cap and was truncated (2026-11-16 audit: 2 x ~410 s, reason "truncated").
        return self::object([
            'name' => self::str(60),
            'notes' => self::nullableString(240),
            'days' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 1, 'items' => self::object([
                'day_of_week' => ['type' => ['integer', 'null']],
                'meals' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 4, 'items' => self::object([
                    'name' => self::str(30),
                    'time' => self::nullableString(5),
                    'items' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 4, 'items' => self::object([
                        'food' => self::str(50),
                        'quantity' => ['type' => 'number'],
                        'unit' => ['type' => 'string', 'enum' => FoodUnit::values()],
                    ])],
                ])],
            ])],
        ]);
    }

    /** @return array<string, mixed> */
    private static function nullableString(?int $maxLength = null): array
    {
        return ['type' => ['string', 'null']] + ($maxLength !== null ? ['maxLength' => $maxLength] : []);
    }

    /** @return array<string, mixed> */
    private static function str(int $maxLength): array
    {
        return ['type' => 'string', 'maxLength' => $maxLength];
    }

    /**
     * @param  array<string, array<string, mixed>>  $properties
     * @return array<string, mixed>
     */
    private static function object(array $properties): array
    {
        return [
            'type' => 'object',
            'properties' => $properties,
            'required' => array_keys($properties),
            'additionalProperties' => false,
        ];
    }
}
