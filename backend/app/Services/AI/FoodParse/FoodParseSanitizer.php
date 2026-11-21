<?php

namespace App\Services\AI\FoodParse;

use App\Exceptions\AI\AiInvalidOutputException;

/**
 * Strict server-side validation of the model output. Only {items[{food, quantity, unit, preparation, size}],
 * needs_clarification, clarification_question} survive: every other key (kcal, protein, ...) is discarded, strings
 * are cleaned and length-capped, and anything that is not the expected shape is rejected.
 */
final class FoodParseSanitizer
{
    private const SIZES = ['small', 'medium', 'large'];

    /**
     * @param  mixed  $data  decoded model JSON
     * @return array{items: list<array{food: string, quantity: float|null, unit: string|null, preparation: string|null, size: string|null}>, needs_clarification: bool, clarification_question: string|null}
     *
     * @throws AiInvalidOutputException when the output is not an object with an `items` list
     */
    public function sanitize(mixed $data): array
    {
        if (! is_array($data) || ! isset($data['items']) || ! is_array($data['items']) || ! array_is_list($data['items'])) {
            throw new AiInvalidOutputException;
        }

        $items = [];
        foreach (array_slice($data['items'], 0, max(1, (int) config('ai.food_parse.max_items', 20))) as $raw) {
            if (! is_array($raw)) {
                continue;
            }
            $food = $this->text($raw['food'] ?? null, 120);
            if ($food === null) {
                continue;
            }
            $size = is_string($raw['size'] ?? null) ? strtolower(trim($raw['size'])) : null;
            $items[] = [
                'food' => $food,
                'quantity' => $this->quantity($raw['quantity'] ?? null),
                'unit' => $this->text($raw['unit'] ?? null, 30),
                'preparation' => $this->text($raw['preparation'] ?? null, 60),
                'size' => in_array($size, self::SIZES, true) ? $size : null,
            ];
        }

        return [
            'items' => $items,
            'needs_clarification' => filter_var($data['needs_clarification'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'clarification_question' => $this->text($data['clarification_question'] ?? null, 200),
        ];
    }

    private function quantity(mixed $value): ?float
    {
        if (is_bool($value) || (! is_int($value) && ! is_float($value) && ! (is_string($value) && is_numeric($value)))) {
            return null;
        }
        $number = (float) $value;

        return is_finite($number) && $number > 0 && $number <= 100000 ? round($number, 4) : null;
    }

    private function text(mixed $value, int $max): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $clean = trim((string) preg_replace('/\s+/u', ' ', (string) preg_replace('/[\p{C}<>]/u', ' ', $value)));

        return $clean === '' ? null : mb_substr($clean, 0, $max);
    }
}
