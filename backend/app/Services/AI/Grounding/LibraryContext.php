<?php

namespace App\Services\AI\Grounding;

/**
 * One block of backend-retrieved facts for a Spartan AI turn (exercise record, computed nutrition values, or the asking
 * trainee's own workout / nutrition plan). `text` is DATA for the model (placed in a delimited, untrusted-data message);
 * `kind` selects the prompt rules.
 *
 * The grounding metadata (`sources`, `estimate`, `suggestion`) is built by the backend from database rows only and is
 * stored on the assistant message (`knowledge.grounding`); the model's text never adds to it.
 */
final class LibraryContext
{
    public const EXERCISE = 'exercise';

    public const NUTRITION = 'nutrition';

    public const WORKOUT_PLAN = 'workout_plan';

    public const NUTRITION_PLAN = 'nutrition_plan';

    /** Fixed server-side line appended when numbers are not backed by the nutrition library (never model-written). */
    public const ESTIMATE_EN = 'Not in our nutrition library — any numbers above are an AI estimate.';

    public const ESTIMATE_AR = 'الصنف ده مش موجود في مكتبة التغذية عندنا — أي أرقام فوق تقديرية من الذكاء الاصطناعي.';

    /**
     * @param  bool  $clarification  nutrition only: the numbers could not be computed yet and the user must be asked
     * @param  array{food_en: string, food_ar: ?string, amount: string, grams: float, nutrients: array<string, int|float|null>, estimate?: bool}|null  $computed  nutrition only: the backend-computed values
     * @param  list<array{type: string, label: string, label_ar?: ?string}>  $sources  library rows / plans the facts came from (labels are database values)
     * @param  bool  $estimate  numbers in the answer are an AI or low-quality estimate (food not in the library)
     * @param  bool  $suggestion  the data invites AI suggestions (alternatives, meals that fit the plan)
     */
    public function __construct(
        public readonly string $kind,
        public readonly string $text,
        public readonly bool $clarification = false,
        public readonly ?array $computed = null,
        public readonly array $sources = [],
        public readonly bool $estimate = false,
        public readonly bool $suggestion = false,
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

        $quality = ($c['estimate'] ?? false) === true
            ? ($ar ? 'قيم تقديرية' : 'estimate')
            : ($ar ? 'قيم تقريبية' : 'approximate');

        return ($ar ? "من قاعدة بيانات الأطعمة في التطبيق ({$quality}): " : "From the app's food database ({$quality}): ")
            ."{$amount} {$food} = ".implode($ar ? '، ' : ', ', $parts).'.';
    }

    /** The fixed "AI estimate" line for a food that is not in the library; null otherwise. */
    public function estimateNotice(string $language): ?string
    {
        return $this->estimate && $this->computed === null ? ($language === 'ar' ? self::ESTIMATE_AR : self::ESTIMATE_EN) : null;
    }

    /**
     * The contract exposed by AiMessageResource: null when nothing was grounded.
     *
     * @return array{sources: list<array{type: string, label: string}>, nutrition_estimate: bool, has_suggestion: bool}|null
     */
    public function grounding(string $language): ?array
    {
        if ($this->sources === [] && ! $this->estimate && ! $this->suggestion) {
            return null;
        }

        $seen = [];
        $sources = [];
        foreach ($this->sources as $source) {
            $label = $language === 'ar' && ($source['label_ar'] ?? null) ? (string) $source['label_ar'] : $source['label'];
            $key = $source['type'].'|'.$label;
            if (isset($seen[$key]) || $label === '') {
                continue;
            }
            $seen[$key] = true;
            $sources[] = ['type' => $source['type'], 'label' => mb_substr($label, 0, 120)];
        }

        return ['sources' => $sources, 'nutrition_estimate' => $this->estimate, 'has_suggestion' => $this->suggestion];
    }
}
