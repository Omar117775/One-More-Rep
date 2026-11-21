<?php

namespace App\Support\Text;

/**
 * A parsed food search phrase (pure): normalized with the one FoodTextNormalizer, split into words, with
 * stop-words and cooking-state words (FoodState) removed from the FOOD tokens. Each food token carries its match
 * variants (first = primary): English tokens get safe singular stems, Arabic tokens get the light prefix strip
 * (و, ال, وال, بال, لل); the typed word is always kept as a variant so names that really start that way still match.
 */
final class FoodQuery
{
    private const STOP_WORDS = ['and', 'with', 'of', 'the', 'a', 'an', 'in', 'on', 'for', 'و', 'مع'];

    private const ARABIC_PREFIXES = ['وال', 'بال', 'لل', 'ال', 'و'];

    /**
     * @param  list<string>  $words  every normalized word of the phrase
     * @param  list<list<string>>  $tokens  food tokens, each a list of variants (primary first)
     */
    private function __construct(
        public readonly string $normalized,
        public readonly array $words,
        public readonly array $tokens,
        public readonly ?string $state,
    ) {}

    /** @param  string|null  $stateOverride  a canonical state used only when the phrase names none */
    public static function parse(?string $text, ?string $stateOverride = null): self
    {
        $normalized = FoodTextNormalizer::normalize($text);
        $words = $normalized === '' ? [] : explode(' ', $normalized);

        $stateWords = [];
        $food = [];
        foreach ($words as $word) {
            $state = null;
            foreach ([$word, ...self::lightVariants($word)] as $form) {
                $state ??= FoodState::ofWord($form);
            }
            if ($state !== null) {
                $stateWords[] = $state;

                continue;
            }
            if (! in_array($word, self::STOP_WORDS, true)) {
                $food[] = $word;
            }
        }

        if (in_array('boiled', $stateWords, true)) {
            $food = array_values(array_diff($food, ['hard']));
        }

        $state = FoodState::requested(array_values(array_unique($stateWords)));
        if ($food === []) {
            // Only state or filler words: search for the words themselves.
            $food = $words;
            $state = null;
        }
        $state ??= FoodState::isCanonical($stateOverride) ? $stateOverride : null;

        $max = max(1, (int) config('food_search.max_tokens', 8));
        $tokens = array_map(fn (string $word) => self::variants($word), array_slice($food, 0, $max));

        return new self($normalized, $words, $tokens, $state);
    }

    /** Typed words that make the query's exact tier: the whole phrase, or (when it names no state) the food words alone. @return list<string> */
    public function exactTerms(): array
    {
        if ($this->tokens === []) {
            return [];
        }
        if ($this->state !== null) {
            return [$this->normalized];
        }

        return array_values(array_unique([
            $this->normalized,
            implode(' ', array_map(fn (array $v) => $v[0], $this->tokens)),
            implode(' ', array_map(fn (array $v) => $v[count($v) - 1], $this->tokens)),
        ]));
    }

    /** The food words (primary variants) joined, used for trigram similarity. */
    public function foodText(): string
    {
        return implode(' ', array_map(fn (array $v) => $v[0], $this->tokens));
    }

    /** @return list<string> configured processed-form words that rank low, minus the ones the query itself asks for */
    public function processedWords(): array
    {
        $asked = $this->words;
        foreach ($this->tokens as $variants) {
            array_push($asked, ...$variants);
        }

        $words = [];
        foreach ((array) config('food_search.processed_words', []) as $word) {
            $word = (string) $word;
            $sameState = $this->state !== null && FoodState::ofWord($word) === $this->state;
            if (! $sameState && ! in_array($word, $asked, true) && ! str_contains(' '.$this->normalized.' ', ' '.$word.' ')) {
                $words[] = $word;
            }
        }

        return $words;
    }

    /** Whether a normalized English food name is a processed form this query did not ask for. */
    public function isProcessed(?string $normalizedName): bool
    {
        $name = ' '.$normalizedName.' ';
        foreach ($this->processedWords() as $word) {
            if (str_contains($name, ' '.$word.' ')) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> Arabic light-normalized forms of a word (empty when nothing is stripped) */
    public static function lightVariants(string $word): array
    {
        if (preg_match('/^\p{Arabic}+$/u', $word) !== 1) {
            return [];
        }
        foreach (self::ARABIC_PREFIXES as $prefix) {
            if (str_starts_with($word, $prefix) && mb_strlen($word) - mb_strlen($prefix) >= 2) {
                return [mb_substr($word, mb_strlen($prefix))];
            }
        }

        return [];
    }

    /** @return list<string> primary (stemmed / stripped) first, the typed word last */
    private static function variants(string $word): array
    {
        $light = self::lightVariants($word);
        if ($light !== []) {
            return [$light[0], $word];
        }

        if (preg_match('/^[a-z]+$/', $word) !== 1 || strlen($word) <= 3 || preg_match('/(ss|us|is)$/', $word) === 1 || ! str_ends_with($word, 's')) {
            return [$word];
        }

        $variants = [];
        if (str_ends_with($word, 'ies') && strlen($word) > 4) {
            $variants[] = substr($word, 0, -3).'y';
            $variants[] = substr($word, 0, -1);
        } elseif (preg_match('/(oes|ches|shes|xes|sses|zes)$/', $word) === 1) {
            $variants[] = substr($word, 0, -2);
            $variants[] = substr($word, 0, -1);
        } else {
            $variants[] = substr($word, 0, -1);
        }
        $variants[] = $word;

        return array_values(array_unique($variants));
    }
}
