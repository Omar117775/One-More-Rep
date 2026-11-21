<?php

namespace App\Support\Text;

/**
 * Cooking / preservation state vocabulary (pure functions). English words are matched in queries and in USDA-style
 * food names; Arabic words are matched in queries only. These are state words, not food aliases: no Arabic food
 * name is translated here.
 *
 * Canonical states: raw, cooked (generic), boiled, grilled, roasted, fried, baked, braised, steamed, stewed,
 * broiled, dried, canned, frozen.
 */
final class FoodState
{
    public const COOKED_FAMILY = ['boiled', 'grilled', 'roasted', 'fried', 'baked', 'braised', 'steamed', 'stewed', 'broiled'];

    public const STATES = ['raw', 'cooked', 'boiled', 'grilled', 'roasted', 'fried', 'baked', 'braised', 'steamed', 'stewed', 'broiled', 'dried', 'canned', 'frozen'];

    /** States that need cooking before eating, or are not a ready-to-eat form. */
    private const NOT_READY = ['raw', 'dried', 'frozen'];

    /** @var array<string, string> normalized English word => state */
    private const EN = [
        'raw' => 'raw', 'uncooked' => 'raw', 'cooked' => 'cooked', 'boiled' => 'boiled', 'hardboiled' => 'boiled',
        'grilled' => 'grilled', 'roasted' => 'roasted', 'fried' => 'fried', 'baked' => 'baked', 'braised' => 'braised',
        'steamed' => 'steamed', 'stewed' => 'stewed', 'broiled' => 'broiled', 'dried' => 'dried', 'dehydrated' => 'dried',
        'canned' => 'canned', 'tinned' => 'canned', 'frozen' => 'frozen',
    ];

    /** @var array<string, string> Arabic words (typed forms, normalized on first use) => state */
    private const AR = [
        'نيء' => 'raw', 'نيئة' => 'raw', 'نيئ' => 'raw', 'ني' => 'raw', 'نيه' => 'raw',
        'مطبوخ' => 'cooked', 'مطبوخة' => 'cooked',
        'مسلوق' => 'boiled', 'مسلوقة' => 'boiled',
        'مشوي' => 'grilled', 'مشوية' => 'grilled',
        'مقلي' => 'fried', 'مقلية' => 'fried',
        'بالفرن' => 'baked', 'فرن' => 'baked',
        'مجفف' => 'dried', 'مجففة' => 'dried', 'ناشف' => 'dried',
        'معلب' => 'canned', 'معلبة' => 'canned',
        'مجمد' => 'frozen', 'مجمدة' => 'frozen', 'فريزر' => 'frozen',
    ];

    private const LABEL_EN = [
        'raw' => 'raw', 'cooked' => 'cooked', 'boiled' => 'boiled', 'grilled' => 'grilled', 'roasted' => 'roasted',
        'fried' => 'fried', 'baked' => 'baked', 'braised' => 'braised', 'steamed' => 'steamed', 'stewed' => 'stewed',
        'broiled' => 'broiled', 'dried' => 'dried', 'canned' => 'canned', 'frozen' => 'frozen',
    ];

    private const LABEL_AR = [
        'raw' => 'نيء', 'cooked' => 'مطبوخ', 'boiled' => 'مسلوق', 'grilled' => 'مشوي', 'roasted' => 'محمر',
        'fried' => 'مقلي', 'baked' => 'بالفرن', 'braised' => 'مطبوخ ببطء', 'steamed' => 'مطبوخ على البخار',
        'stewed' => 'مطبوخ', 'broiled' => 'مشوي', 'dried' => 'مجفف', 'canned' => 'معلب', 'frozen' => 'مجمد',
    ];

    /** @var array<string, string>|null */
    private static ?array $arabic = null;

    /** The state a single normalized word names (English or Arabic), or null. */
    public static function ofWord(string $word): ?string
    {
        return self::EN[$word] ?? (self::arabic()[$word] ?? null);
    }

    /**
     * States named by normalized words, in order of appearance (unique).
     *
     * @param  list<string>  $words
     * @return list<string>
     */
    public static function inWords(array $words): array
    {
        $found = [];
        foreach ($words as $word) {
            $state = self::ofWord($word);
            if ($state !== null && ! in_array($state, $found, true)) {
                $found[] = $state;
            }
        }

        return $found;
    }

    /** The one state a query requests: a specific method wins over generic "cooked". @param list<string> $states */
    public static function requested(array $states): ?string
    {
        foreach ($states as $state) {
            if ($state !== 'cooked') {
                return $state;
            }
        }

        return $states === [] ? null : 'cooked';
    }

    /**
     * States of a food from its normalized English name (whole words, USDA wording).
     *
     * @return list<string>
     */
    public static function ofFoodName(?string $normalizedName): array
    {
        $found = [];
        foreach (explode(' ', (string) $normalizedName) as $word) {
            $state = self::EN[$word] ?? null;
            if ($state !== null && ! in_array($state, $found, true)) {
                $found[] = $state;
            }
        }

        return $found;
    }

    /** @return list<string> states a food may have to satisfy the requested one */
    public static function compatibleStates(string $requested): array
    {
        return $requested === 'cooked' ? ['cooked', ...self::COOKED_FAMILY] : [$requested];
    }

    /**
     * Strict compatibility: same state, or requested "cooked" with any cooked-family food state. A food with no
     * detectable state is "unspecified" and never compatible here (callers decide what to do with it).
     *
     * @param  list<string>  $foodStates
     */
    public static function compatible(?string $requested, array $foodStates): bool
    {
        if ($requested === null) {
            return true;
        }

        return array_intersect(self::compatibleStates($requested), $foodStates) !== [];
    }

    /**
     * True when the food is normally not eaten in its stored state: raw, dried, frozen or unspecified (no ready
     * state such as cooked or canned among its states).
     *
     * @param  list<string>  $foodStates
     */
    public static function notReadyToEat(array $foodStates): bool
    {
        if ($foodStates === []) {
            return true;
        }
        foreach ($foodStates as $state) {
            if (! in_array($state, self::NOT_READY, true)) {
                return false;
            }
        }

        return true;
    }

    /** @return list<string> English food-name words for the given states */
    public static function foodWordsFor(array $states): array
    {
        return array_keys(array_filter(self::EN, fn (string $state) => in_array($state, $states, true)));
    }

    /** @return list<string> */
    public static function allFoodWords(): array
    {
        return array_keys(self::EN);
    }

    public static function isCanonical(?string $state): bool
    {
        return $state !== null && in_array($state, self::STATES, true);
    }

    public static function label(string $state, bool $arabic): string
    {
        return $arabic ? (self::LABEL_AR[$state] ?? $state) : (self::LABEL_EN[$state] ?? $state);
    }

    /**
     * States mentioned anywhere in a free text (used to check a model-reported preparation against the user's own
     * words).
     *
     * @return list<string>
     */
    public static function inText(string $text): array
    {
        $words = [];
        foreach (explode(' ', FoodTextNormalizer::normalize($text)) as $word) {
            $words[] = $word;
            foreach (FoodQuery::lightVariants($word) as $variant) {
                $words[] = $variant;
            }
        }

        return self::inWords($words);
    }

    /** @return array<string, string> */
    private static function arabic(): array
    {
        if (self::$arabic === null) {
            self::$arabic = [];
            foreach (self::AR as $word => $state) {
                self::$arabic[FoodTextNormalizer::normalize($word)] = $state;
            }
        }

        return self::$arabic;
    }
}
