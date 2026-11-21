<?php

namespace Tests\Unit;

use App\Exceptions\AI\AiInvalidOutputException;
use App\Services\AI\FoodParse\FoodParseSanitizer;
use Tests\TestCase;

/** The model output is untrusted: only the documented keys survive and nutrition numbers are discarded. */
class FoodParseSanitizerTest extends TestCase
{
    private function sanitize(mixed $data): array
    {
        return (new FoodParseSanitizer)->sanitize($data);
    }

    public function test_a_valid_answer_passes_through(): void
    {
        $out = $this->sanitize([
            'items' => [['food' => ' فراخ ', 'quantity' => 200, 'unit' => 'g', 'preparation' => 'grilled', 'size' => 'Large']],
            'needs_clarification' => false,
            'clarification_question' => null,
        ]);

        $this->assertSame([['food' => 'فراخ', 'quantity' => 200.0, 'unit' => 'g', 'preparation' => 'grilled', 'size' => 'large']], $out['items']);
        $this->assertFalse($out['needs_clarification']);
        $this->assertNull($out['clarification_question']);
    }

    public function test_nutrition_and_unknown_keys_are_dropped(): void
    {
        $out = $this->sanitize([
            'items' => [['food' => 'rice', 'quantity' => 1, 'unit' => null, 'preparation' => null, 'size' => null, 'kcal' => 999, 'protein_g' => 50, 'calories' => 5]],
            'kcal' => 1234,
            'total_calories' => 1234,
        ]);

        $this->assertSame(['food', 'quantity', 'unit', 'preparation', 'size'], array_keys($out['items'][0]));
        $this->assertSame(['items', 'needs_clarification', 'clarification_question'], array_keys($out));
        $this->assertStringNotContainsString('999', json_encode($out));
    }

    public function test_strings_are_cleaned_and_capped_and_bad_values_become_null(): void
    {
        $out = $this->sanitize(['items' => [
            ['food' => str_repeat('a', 500)."\n<script>", 'quantity' => 'abc', 'unit' => ['g'], 'preparation' => str_repeat('b', 200), 'size' => 'huge'],
            ['food' => 'x', 'quantity' => -3, 'unit' => 5, 'preparation' => null, 'size' => null],
            ['food' => 'y', 'quantity' => INF, 'unit' => null, 'preparation' => null, 'size' => null],
            ['food' => 'z', 'quantity' => true, 'unit' => null, 'preparation' => null, 'size' => null],
        ], 'clarification_question' => str_repeat('q', 900)]);

        $this->assertSame(120, mb_strlen($out['items'][0]['food']));
        $this->assertStringNotContainsString('<', $out['items'][0]['food']);
        $this->assertNull($out['items'][0]['quantity']);
        $this->assertNull($out['items'][0]['unit']);
        $this->assertSame(60, mb_strlen($out['items'][0]['preparation']));
        $this->assertNull($out['items'][0]['size']);
        $this->assertNull($out['items'][1]['quantity']);
        $this->assertNull($out['items'][2]['quantity']);
        $this->assertNull($out['items'][3]['quantity']);
        $this->assertSame(200, mb_strlen($out['clarification_question']));
    }

    public function test_rows_without_a_food_and_non_array_rows_are_dropped_and_the_list_is_capped(): void
    {
        $rows = [['food' => ''], 'junk', 5, ['quantity' => 3]];
        for ($i = 0; $i < 30; $i++) {
            $rows[] = ['food' => "food {$i}"];
        }

        $out = $this->sanitize(['items' => $rows]);

        // The cap applies to the raw rows (20), then rows without a usable food are dropped (4 of them).
        $this->assertCount(16, $out['items']);
        $this->assertSame('food 0', $out['items'][0]['food'] ?? null);
    }

    public function test_garbage_is_rejected(): void
    {
        foreach ([null, 'text', 5, [], ['items' => 'x'], ['items' => ['a' => ['food' => 'x']]], ['foods' => []]] as $garbage) {
            try {
                $this->sanitize($garbage);
                $this->fail('Expected AiInvalidOutputException for '.json_encode($garbage));
            } catch (AiInvalidOutputException $e) {
                $this->assertSame('ai_invalid_output', $e->errorCode);
            }
        }
    }

    public function test_an_empty_item_list_is_valid(): void
    {
        $this->assertSame([], $this->sanitize(['items' => [], 'needs_clarification' => true, 'clarification_question' => 'What did you eat?'])['items']);
    }
}
