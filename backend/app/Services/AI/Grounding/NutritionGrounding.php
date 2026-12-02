<?php

namespace App\Services\AI\Grounding;

use App\Models\Food;
use App\Services\AI\FoodParse\FoodMatcher;
use App\Services\AI\FoodParse\FoodUnitResolver;
use App\Services\Nutrition\Food\NutritionEngine;
use App\Support\Text\FoodState;
use App\Support\Text\FoodTextNormalizer;

/**
 * Turns a calorie/macro question about a food and an amount ("calories in 150g rice", "كم سعر في 150 جرام رز") into
 * backend-computed values. The food comes from FoodMatcher (library names and aliases), the grams from the unit
 * (FoodUnitResolver portions or a metric/imperial weight) and the numbers from NutritionEngine: the same
 * per-100 g calculation the food log uses. Nothing is guessed: a missing amount, an unknown unit or several
 * raw/cooked variants produce a clarification the assistant must ask, and an unknown food produces "not found".
 */
class NutritionGrounding
{
    private const MAX_GRAMS = 20000;

    private const MAX_OPTIONS = 4;

    /** Normalized words that make a message a nutrient question (English forms also match their plural). */
    private const NUTRIENT_WORDS = [
        'calorie', 'cal', 'kcal', 'macro', 'protein', 'carb', 'carbs', 'carbohydrate', 'fat', 'fiber', 'fibre', 'nutrition', 'nutrient', 'nutritional',
        'سعر', 'سعره', 'سعرات', 'كالوري', 'كالورى', 'كالوريز', 'كالوريه', 'بروتين', 'كارب', 'كربوهيدرات', 'كاربوهيدرات', 'دهون', 'دهن', 'الياف', 'ماكروز', 'ماكرو',
    ];

    /** Words that are never part of the food name. */
    private const FILLER = [
        'how', 'many', 'much', 'what', 'whats', 'is', 'are', 'the', 'a', 'an', 'in', 'of', 'for', 'does', 'do', 'have', 'has', 'contain', 'contains', 'per',
        'tell', 'me', 'about', 'please', 'info', 'count', 'amount', 'total', 'there', 'inside', 'nutrition', 'nutritional', 'value', 'values', 'facts',
        'calorie', 'calories', 'cal', 'cals', 'kcal', 'macro', 'macros', 'protein', 'proteins', 'carb', 'carbs', 'carbohydrate', 'carbohydrates', 'fat', 'fats', 'fiber', 'fibre', 'nutrient', 'nutrients',
        'should', 'eat', 'day', 'daily', 'need', 'burn', 'lose', 'weight', 'plan', 'goal', 'my', 'i', 'to', 'can', 'week', 'meal', 'meals', 'diet', 'target', 'intake', 'maintenance', 'good', 'best', 'high', 'low',
        'كم', 'كام', 'سعر', 'سعره', 'سعرات', 'حراريه', 'حراريات', 'حرارية', 'كالوري', 'كالورى', 'كالوريز', 'كالوريه', 'بروتين', 'كارب', 'كربوهيدرات', 'كاربوهيدرات', 'دهون', 'دهن', 'الياف', 'ماكروز', 'ماكرو',
        'في', 'من', 'ل', 'ب', 'عن', 'على', 'علي', 'ما', 'هي', 'هو', 'ايه', 'اي', 'ايش', 'عدد', 'قيمه', 'غذائيه', 'الغذائيه', 'يحتوي', 'بيحتوي', 'فيها', 'فيه', 'لو', 'سمحت', 'ممكن', 'قولي', 'عايز', 'اعرف', 'اريد', 'عاوز',
        'احتاج', 'يوميا', 'اليوم', 'اكل', 'وجبه', 'وجبات', 'هدف', 'خطه', 'وزن', 'احرق', 'اخسر', 'انا',
    ];

    /** @var array<string, list<string>> weight unit => normalized spellings */
    private const WEIGHT_UNITS = [
        'g' => ['g', 'gm', 'gms', 'gr', 'gram', 'grams', 'gramme', 'grammes', 'جم', 'جرام', 'جرامات', 'غ', 'غم', 'غرام', 'جرم', 'جراما'],
        'kg' => ['kg', 'kgs', 'kilo', 'kilos', 'kilogram', 'kilograms', 'كجم', 'كيلو', 'كيلوجرام', 'كغ', 'كيلوغرام'],
        'oz' => ['oz', 'ounce', 'ounces', 'اونصه', 'اونصة', 'اونس'],
        'lb' => ['lb', 'lbs', 'pound', 'pounds', 'رطل', 'باوند'],
    ];

    private const GRAMS_PER_UNIT = ['g' => 1.0, 'kg' => 1000.0, 'oz' => 28.3495, 'lb' => 453.592];

    /** @var array<string, list<string>> FoodUnitResolver unit => normalized spellings */
    private const PORTION_UNITS = [
        'cup' => ['cup', 'cups', 'glass', 'glasses', 'كوب', 'اكواب', 'كوباية', 'كوبايه', 'كباية', 'كبايه'],
        'piece' => ['piece', 'pieces', 'pc', 'pcs', 'قطعه', 'قطع', 'حبه', 'حبات'],
        'slice' => ['slice', 'slices', 'شريحه', 'شرائح'],
        'tbsp' => ['tbsp', 'tablespoon', 'tablespoons'],
        'tsp' => ['tsp', 'teaspoon', 'teaspoons'],
        'spoon' => ['spoon', 'spoons', 'معلقه', 'ملعقه', 'معالق', 'ملاعق'],
        'plate' => ['plate', 'plates', 'طبق', 'اطباق'],
        'loaf' => ['loaf', 'loaves', 'رغيف', 'ارغفه'],
        'sandwich' => ['sandwich', 'sandwiches', 'سندوتش', 'ساندويتش', 'ساندوتش', 'سندويتش'],
    ];

    public function __construct(
        private readonly FoodMatcher $matcher,
        private readonly FoodUnitResolver $units,
        private readonly NutritionEngine $engine,
    ) {}

    /** The question is a calorie/macro question: a nutrient word is present. */
    public function isNutritionQuestion(string $message): bool
    {
        foreach ($this->words(FoodTextNormalizer::normalize($message)) as $word) {
            if (in_array($word, self::NUTRIENT_WORDS, true) || in_array(rtrim($word, 's'), self::NUTRIENT_WORDS, true)) {
                return true;
            }
        }

        return false;
    }

    public function prepare(string $message): ?LibraryContext
    {
        if (! $this->isNutritionQuestion($message)) {
            return null;
        }

        [$amount, $unit, $rest] = $this->extractAmount($message);
        $phrase = $this->foodPhrase($rest);
        if ($phrase === '') {
            return null; // "how many calories should I eat" is a general question, not a food lookup
        }

        $result = $this->matcher->matchPhrase($phrase);
        /** @var Food|null $food */
        $food = $result['match'];
        $candidates = $result['candidates'];

        if ($food !== null && $result['state']['requested'] === null) {
            $variants = $this->variantsOf($food, $candidates);
            if ($variants !== []) {
                return $this->clarify('food_state', [$food, ...$variants], $amount, $unit);
            }
        }

        if ($food === null) {
            if ($candidates !== []) {
                return $this->clarify($result['state']['reason'] !== null ? 'food_state' : 'food_choice', $candidates, $amount, $unit);
            }

            return $amount === null ? null : new LibraryContext(LibraryContext::NUTRITION, "NOT FOUND: no food matching \"{$phrase}\" exists in the app's food library. Say it was not found in the app's library. You may give ONLY a rough calorie/macro estimate from general knowledge, clearly labelled as an AI estimate (never as library data); the app adds its own estimate notice. Offer to log a known food instead.
", false, null, [], true);
        }

        if ($amount === null) {
            return new LibraryContext(LibraryContext::NUTRITION, $this->foodLine($food)."CLARIFICATION REQUIRED: the amount is missing. Ask the user how much (grams or a unit such as a cup or piece). Do NOT state any calories or macros yet.\n", true);
        }

        $grams = $this->grams($food, $amount, $unit);
        if ($grams === null) {
            return new LibraryContext(LibraryContext::NUTRITION, $this->foodLine($food)."CLARIFICATION REQUIRED: the unit '".($unit ?? 'none')."' cannot be converted to grams for this food (no matching portion in the library). Ask the user for the weight in grams. Do NOT state any calories or macros yet.\n", true);
        }

        $nutrients = $this->engine->forGrams($food->per100g(), $grams);
        $estimate = ($food->data_quality->value ?? 'estimate') === 'estimate';

        return new LibraryContext(LibraryContext::NUTRITION, $this->computed($food, $nutrients, $grams, $amount, $unit), false, [
            'food_en' => $food->name_en,
            'food_ar' => $food->name_ar ?: null,
            'amount' => $this->amountLabel($amount, $unit),
            'grams' => $grams,
            'nutrients' => $nutrients,
            'estimate' => $estimate,
        ], [['type' => 'food', 'label' => (string) $food->name_en, 'label_ar' => $food->name_ar ?: null]], $estimate);
    }

    /**
     * @param  list<Food>  $options
     */
    private function clarify(string $reason, array $options, ?float $amount, ?string $unit): LibraryContext
    {
        $list = [];
        foreach (array_slice($options, 0, self::MAX_OPTIONS) as $option) {
            $list[] = '- '.$option->name_en.($option->name_ar ? ' / '.$option->name_ar : '');
        }

        $what = $reason === 'food_state'
            ? 'The library has several preparation variants (for example raw/dry vs cooked) with very different values.'
            : 'Several library foods match.';
        $given = $amount === null ? 'The amount is also missing: ask for it (grams or a unit).' : 'Amount given by the user: '.$this->amountLabel($amount, $unit).'.';

        return new LibraryContext(LibraryContext::NUTRITION, "CLARIFICATION REQUIRED: {$what} Ask the user which one they mean, listing exactly these options:\n".implode("\n", $list)."\n{$given}\nDo NOT choose one, and do NOT state any calories or macros yet.\n", true);
    }

    /**
     * Raw/cooked/dry variants of the matched food from the other candidates: same first name word, a state in the
     * name, and at least two distinct state classes among match + variants (so "Rice, raw" vs "Rice, cooked").
     *
     * @param  list<Food>  $candidates
     * @return list<Food>
     */
    private function variantsOf(Food $food, array $candidates): array
    {
        $first = explode(' ', (string) $food->name_en_normalized)[0];
        $variants = array_values(array_filter($candidates, fn (Food $c) => $c->id !== $food->id
            && explode(' ', (string) $c->name_en_normalized)[0] === $first
            && $this->stateClasses($c) !== []));

        $classes = [];
        foreach ([$food, ...$variants] as $f) {
            array_push($classes, ...$this->stateClasses($f));
        }

        return count(array_unique($classes)) >= 2 ? $variants : [];
    }

    /** @return list<string> subset of raw | dried | cooked */
    private function stateClasses(Food $food): array
    {
        $out = [];
        foreach (FoodState::ofFoodName($food->name_en_normalized) as $state) {
            $out[] = in_array($state, ['raw', 'dried'], true) ? $state : (($state === 'cooked' || in_array($state, FoodState::COOKED_FAMILY, true)) ? 'cooked' : null);
        }

        return array_values(array_unique(array_filter($out)));
    }

    private function grams(Food $food, float $amount, ?string $unit): ?float
    {
        if ($amount <= 0) {
            return null;
        }

        if ($unit !== null && isset(self::GRAMS_PER_UNIT[$unit])) {
            $grams = round($amount * self::GRAMS_PER_UNIT[$unit], 2);
        } else {
            $portion = $unit === null ? $this->units->defaultPortion($food) : $this->units->forUnit($food, $unit);
            if ($portion === null) {
                return null;
            }
            $grams = $this->engine->gramsForPortion($portion->grams, $amount);
        }

        return $grams > 0 && $grams <= self::MAX_GRAMS ? $grams : null;
    }

    /** @param  array<string, int|float|null>  $n  NutritionEngine::forGrams, the food-log calculation (FoodLogService::createEntry) */
    private function computed(Food $food, array $n, float $grams, float $amount, ?string $unit): string
    {
        $fmt = fn (int|float|null $v, string $u) => $v === null ? 'not available in the library' : $v.' '.$u;
        $quality = $food->data_quality->value ?? 'estimate';

        return $this->foodLine($food)
            .'AMOUNT: '.$this->amountLabel($amount, $unit).' = '.rtrim(rtrim(number_format($grams, 2, '.', ''), '0'), '.')." g\n"
            ."COMPUTED VALUES (AUTHORITATIVE, computed by the app from the library; copy these numbers exactly, never change, round differently, recompute or add other numbers):\n"
            .'- calories: '.$fmt($n['kcal'], 'kcal')."\n"
            .'- protein: '.$fmt($n['protein_g'], 'g')."\n"
            .'- carbs: '.$fmt($n['carbs_g'], 'g')."\n"
            .'- fat: '.$fmt($n['fat_g'], 'g')."\n"
            .'- fiber: '.$fmt($n['fiber_g'], 'g')."\n"
            ."DATA QUALITY: {$quality}. These are library values per the stated amount, approximate for any specific product or home cooking; say so, never present them as exact.\n";
    }

    private function foodLine(Food $food): string
    {
        return 'FOOD: '.$food->name_en.($food->name_ar ? ' / '.$food->name_ar : '')."\n";
    }

    private function amountLabel(float $amount, ?string $unit): string
    {
        return rtrim(rtrim(number_format($amount, 2, '.', ''), '0'), '.').' '.($unit ?? 'x');
    }

    /**
     * First number with its unit. Returns [amount, unit, text without the amount] where unit is g|kg|oz|lb, a
     * FoodUnitResolver unit, or null (a bare count such as "2 eggs").
     *
     * @return array{0: float|null, 1: string|null, 2: string}
     */
    private function extractAmount(string $message): array
    {
        $text = strtr(mb_strtolower($message), [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '٫' => '.', '،' => ' ',
        ]);

        if (preg_match('/(?<![\p{L}\p{N}.])(\d{1,6}(?:[.,]\d{1,3})?)\s*([\p{L}]+)?/u', $text, $m, PREG_OFFSET_CAPTURE) !== 1) {
            return [null, null, $text];
        }

        $amount = (float) str_replace(',', '.', $m[1][0]);
        $word = isset($m[2]) ? FoodTextNormalizer::normalize($m[2][0]) : '';
        $unit = $this->unitOf($word);
        $end = $m[1][1] + strlen($m[1][0]);
        if ($unit !== null) {
            $end = $m[2][1] + strlen($m[2][0]);
        }

        return [$amount, $unit, substr($text, 0, $m[0][1]).' '.substr($text, $end)];
    }

    private function unitOf(string $word): ?string
    {
        if ($word === '') {
            return null;
        }
        foreach ([self::WEIGHT_UNITS, self::PORTION_UNITS] as $table) {
            foreach ($table as $unit => $spellings) {
                if (in_array($word, array_map(fn (string $s) => FoodTextNormalizer::normalize($s), $spellings), true)) {
                    return $unit;
                }
            }
        }

        return null;
    }

    private function foodPhrase(string $text): string
    {
        $filler = array_flip(array_map(fn (string $w) => FoodTextNormalizer::normalize($w), self::FILLER));
        $words = array_filter($this->words(FoodTextNormalizer::normalize($text)), fn (string $w) => ! isset($filler[$w]) && ! ctype_digit($w));

        return implode(' ', array_slice(array_values($words), 0, 6));
    }

    /** @return list<string> */
    private function words(string $normalized): array
    {
        return $normalized === '' ? [] : explode(' ', $normalized);
    }
}
