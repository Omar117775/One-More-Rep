<?php

namespace App\Services\AI\Grounding;

/**
 * One block of backend-retrieved library facts for a Spartan AI turn (exercise record or computed nutrition values).
 * `text` is DATA for the model (placed in a delimited, untrusted-data message); `kind` selects the prompt rules.
 */
final class LibraryContext
{
    public const EXERCISE = 'exercise';

    public const NUTRITION = 'nutrition';

    /**
     * @param  bool  $clarification  nutrition only: the numbers could not be computed yet and the user must be asked
     * @param  array{food_en: string, food_ar: ?string, amount: string, grams: float, nutrients: array<string, int|float|null>}|null  $computed  nutrition only: the backend-computed values
     */
    public function __construct(
        public readonly string $kind,
        public readonly string $text,
        public readonly bool $clarification = false,
        public readonly ?array $computed = null,
    ) {}

    /** Server-side line with the authoritative numbers, appended to the answer so the user always sees them as computed. */
    public function authoritativeLine(string $language): ?string
    {
        if ($this->computed === null) {
            return null;
        }

        $c = $this->computed;
        $n = $c['nutrients'];
        $ar = $language === 'ar';
        $food = $ar && $c['food_ar'] !== null ? $c['food_ar'] : $c['food_en'];
        $grams = rtrim(rtrim(number_format($c['grams'], 2, '.', ''), '0'), '.');
        $amount = $c['amount'] === $grams.' g' ? $c['amount'] : $c['amount'].' ('.$grams.' g)';

        $parts = [
            $n['kcal'].($ar ? ' سعر حراري' : ' kcal'),
            $n['protein_g'].' g '.($ar ? 'بروتين' : 'protein'),
            $n['carbs_g'].' g '.($ar ? 'كربوهيدرات' : 'carbs'),
            $n['fat_g'].' g '.($ar ? 'دهون' : 'fat'),
        ];
        if ($n['fiber_g'] !== null) {
            $parts[] = $n['fiber_g'].' g '.($ar ? 'ألياف' : 'fiber');
        }

        return ($ar ? 'من قاعدة بيانات الأطعمة في التطبيق (قيم تقريبية): ' : "From the app's food database (approximate): ")
            ."{$amount} {$food} = ".implode($ar ? '، ' : ', ', $parts).'.';
    }
}
