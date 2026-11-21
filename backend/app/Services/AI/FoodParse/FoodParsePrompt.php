<?php

namespace App\Services\AI\FoodParse;

/**
 * The fixed system prompt and output schema of the food parser. The model only extracts what the user wrote; it is
 * never asked for, and never trusted with, nutrition numbers. The user text is sent as the only other message.
 */
final class FoodParsePrompt
{
    public const SYSTEM = <<<'TXT'
You extract the foods a person says they ate. Reply with JSON only.
The text may be English or Egyptian Arabic. Keep each food name exactly as the user wrote it (do not translate it).
For each food give: quantity (a number only if the user wrote one, otherwise null), unit (as written, e.g. g, gram, جرام, رغيف, طبق, cup, or null), preparation (e.g. grilled, مشوي, or null), size (small, medium, large or null).
Never guess an amount. Never give calories or nutrients. If something is unclear set needs_clarification to true and ask one short question in the user's language.
Example: "اكلت 200 جرام فراخ مشوية وطبق كشري" -> {"items":[{"food":"فراخ","quantity":200,"unit":"جرام","preparation":"مشوية","size":null},{"food":"كشري","quantity":1,"unit":"طبق","preparation":null,"size":null}],"needs_clarification":false,"clarification_question":null}
Example: "had some chicken" -> {"items":[{"food":"chicken","quantity":null,"unit":null,"preparation":null,"size":null}],"needs_clarification":true,"clarification_question":"How much chicken did you eat?"}
TXT;

    /** @return array<string, mixed> strict JSON schema (all properties required, no extra keys) */
    public static function schema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['items', 'needs_clarification', 'clarification_question'],
            'properties' => [
                'items' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'required' => ['food', 'quantity', 'unit', 'preparation', 'size'],
                        'properties' => [
                            'food' => ['type' => 'string'],
                            'quantity' => ['type' => ['number', 'null']],
                            'unit' => ['type' => ['string', 'null']],
                            'preparation' => ['type' => ['string', 'null']],
                            'size' => ['type' => ['string', 'null'], 'enum' => ['small', 'medium', 'large', null]],
                        ],
                    ],
                ],
                'needs_clarification' => ['type' => 'boolean'],
                'clarification_question' => ['type' => ['string', 'null']],
            ],
        ];
    }
}
