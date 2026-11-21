<?php

namespace App\Support\Text;

/**
 * Deterministic quantity extraction from a food description (English, Arabic, Egyptian Arabic). It is the guard
 * against model hallucination: a quantity the model reports is accepted only when the text itself contains it.
 *
 * Understands Western and Arabic-Indic digits, decimals (1.5, 1,5, ١٫٥), fractions (1/2), number words (one..ten,
 * واحد..عشرة incl. Egyptian اتنين / تلاتة / تمانية), dual forms that imply a count (سندوتشين = 2 sandwiches),
 * half / نص / نصف (0.5), quarter / ربع (0.25) and "and a half" / ونص, and attaches adjacent measure words
 * (g, kg, ml, l and their Arabic forms) to the number they follow.
 */
final class QuantityExtractor
{
    /** @var array<string, float|int> */
    private const WORDS = [
        'واحد' => 1, 'واحده' => 1, 'وحده' => 1, 'one' => 1,
        'اتنين' => 2, 'اثنين' => 2, 'اثنان' => 2, 'اتنتين' => 2, 'two' => 2,
        'تلاته' => 3, 'ثلاثه' => 3, 'تلات' => 3, 'ثلاث' => 3, 'three' => 3,
        'اربعه' => 4, 'اربع' => 4, 'four' => 4,
        'خمسه' => 5, 'خمس' => 5, 'five' => 5,
        'سته' => 6, 'ست' => 6, 'six' => 6,
        'سبعه' => 7, 'سبع' => 7, 'seven' => 7,
        'تمانيه' => 8, 'ثمانيه' => 8, 'تمن' => 8, 'ثمان' => 8, 'eight' => 8,
        'تسعه' => 9, 'تسع' => 9, 'nine' => 9,
        'عشره' => 10, 'عشر' => 10, 'ten' => 10,
        'نص' => 0.5, 'نصف' => 0.5, 'half' => 0.5,
        'ربع' => 0.25, 'quarter' => 0.25,
    ];

    /** Dual forms: the count is 2 and the noun names the unit. @var array<string, string> */
    private const DUALS = [
        'سندوتشين' => 'sandwich', 'ساندويتشين' => 'sandwich', 'ساندوتشين' => 'sandwich', 'سندويتشين' => 'sandwich',
        'رغيفين' => 'loaf', 'بيضتين' => 'piece', 'حتتين' => 'piece', 'قطعتين' => 'piece',
        'طبقين' => 'plate', 'كوبين' => 'cup', 'كوبايتين' => 'cup', 'كبايتين' => 'cup',
        'شريحتين' => 'slice', 'معلقتين' => 'spoon', 'ملعقتين' => 'spoon',
    ];

    /** @var array<string, string> measure words */
    private const MEASURES = [
        'جرام' => 'g', 'جم' => 'g', 'غرام' => 'g', 'جرامات' => 'g', 'غم' => 'g', 'g' => 'g', 'gm' => 'g', 'gms' => 'g', 'gr' => 'g', 'gram' => 'g', 'grams' => 'g',
        'كيلو' => 'kg', 'كجم' => 'kg', 'كيلوجرام' => 'kg', 'كغ' => 'kg', 'kg' => 'kg', 'kgs' => 'kg', 'kilo' => 'kg', 'kilos' => 'kg', 'kilogram' => 'kg', 'kilograms' => 'kg',
        'مل' => 'ml', 'ملل' => 'ml', 'ml' => 'ml', 'milliliter' => 'ml', 'milliliters' => 'ml',
        'لتر' => 'l', 'l' => 'l', 'liter' => 'l', 'litre' => 'l', 'liters' => 'l', 'litres' => 'l',
    ];

    /** Count-style unit words (normalized) to a canonical unit. @var array<string, string> */
    private const COUNT_UNITS = [
        'حته' => 'piece', 'حتت' => 'piece', 'بيضه' => 'piece', 'قطعه' => 'piece', 'قطع' => 'piece', 'piece' => 'piece', 'pieces' => 'piece', 'pc' => 'piece', 'pcs' => 'piece',
        'رغيف' => 'loaf', 'ارغفه' => 'loaf', 'loaf' => 'loaf', 'loaves' => 'loaf',
        'طبق' => 'plate', 'اطباق' => 'plate', 'plate' => 'plate', 'plates' => 'plate',
        'سندوتش' => 'sandwich', 'ساندويتش' => 'sandwich', 'ساندوتش' => 'sandwich', 'سندويتش' => 'sandwich', 'sandwich' => 'sandwich', 'sandwiches' => 'sandwich',
        'كوب' => 'cup', 'كوبايه' => 'cup', 'كبايه' => 'cup', 'كاس' => 'cup', 'cup' => 'cup', 'cups' => 'cup', 'glass' => 'cup', 'glasses' => 'cup',
        'شريحه' => 'slice', 'شرايح' => 'slice', 'slice' => 'slice', 'slices' => 'slice',
        'معلقه' => 'spoon', 'معالق' => 'spoon', 'ملعقه' => 'spoon', 'spoon' => 'spoon', 'spoons' => 'spoon',
        'tablespoon' => 'tbsp', 'tablespoons' => 'tbsp', 'tbsp' => 'tbsp',
        'teaspoon' => 'tsp', 'teaspoons' => 'tsp', 'tsp' => 'tsp',
    ];

    /** A singular count word with no number in front of it means one ("رغيف عيش", "a cup of rice"). */
    private const IMPLICIT_ONE = [
        'حته', 'بيضه', 'قطعه', 'piece', 'رغيف', 'loaf', 'طبق', 'plate', 'سندوتش', 'ساندويتش', 'ساندوتش', 'سندويتش', 'sandwich',
        'كوب', 'كوبايه', 'كبايه', 'كاس', 'cup', 'glass', 'شريحه', 'slice', 'معلقه', 'ملعقه', 'spoon', 'tablespoon', 'tbsp', 'teaspoon', 'tsp',
    ];

    private const DECIMAL = 'xdotx';

    private const SLASH = 'xslashx';

    /**
     * `unit` is the adjacent measure (g, kg, ml, l); `hint` is the unit implied by a dual form.
     *
     * @return list<array{value: float, unit: string|null, hint: string|null}> in text order
     */
    public static function extract(string $text): array
    {
        $tokens = self::tokens($text);
        $mentions = [];
        $count = count($tokens);
        $lastEnd = -2;

        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];
            $unit = null;
            $hint = null;

            if (preg_match('/^(\d+(?:'.self::DECIMAL.'\d+)?)(?:'.self::SLASH.'(\d+))?(\p{L}+)?$/u', $token, $m)) {
                $value = (float) str_replace(self::DECIMAL, '.', $m[1]);
                if (($m[2] ?? '') !== '' && (float) $m[2] > 0) {
                    $value /= (float) $m[2];
                }
                $unit = ($m[3] ?? '') !== '' ? (self::MEASURES[$m[3]] ?? null) : null;
            } elseif (($word = self::word($token)) !== null) {
                $value = (float) self::WORDS[$word];
            } elseif (($dual = self::dual($token)) !== null) {
                $value = 2.0;
                $hint = self::DUALS[$dual];
            } else {
                $implicit = in_array($token, self::IMPLICIT_ONE, true) ? $token : self::stripConjunction($token);
                if ($lastEnd !== $i - 1 && $implicit !== null && in_array($implicit, self::IMPLICIT_ONE, true)) {
                    $mentions[] = ['value' => 1.0, 'unit' => null, 'hint' => self::COUNT_UNITS[$implicit]];
                    $lastEnd = $i;
                }

                continue;
            }

            // "one and a half", "اتنين ونص": a following half / quarter adds to a whole number.
            if ($hint === null && $value >= 1) {
                $j = $i + 1;
                while (isset($tokens[$j]) && in_array($tokens[$j], ['and', 'a', 'و'], true)) {
                    $j++;
                }
                $fraction = isset($tokens[$j]) ? self::fraction($tokens[$j]) : null;
                if ($fraction !== null) {
                    $value += $fraction;
                    $i = $j;
                }
            }

            if ($unit === null && $hint === null && isset($tokens[$i + 1], self::MEASURES[$tokens[$i + 1]])) {
                $unit = self::MEASURES[$tokens[$i + 1]];
                $i++;
            }

            $mentions[] = ['value' => $value, 'unit' => $unit, 'hint' => $hint];
            $lastEnd = $i;
        }

        return $mentions;
    }

    /**
     * The mention that explains `$quantity` (same number, or the same amount in grams for a kg mention), or null.
     * When several qualify, the one whose unit is `$preferUnit` (the model unit) wins.
     *
     * @param  list<array{value: float, unit: string|null, hint: string|null}>  $mentions
     * @return array{value: float, unit: string|null, hint: string|null}|null
     */
    public static function supporting(array $mentions, float $quantity, ?string $preferUnit = null): ?array
    {
        $matches = array_values(array_filter($mentions, fn (array $m) => abs($m['value'] - $quantity) < 0.0001
            || ($m['unit'] === 'kg' && abs($m['value'] * 1000 - $quantity) < 0.0001)));

        foreach ($matches as $mention) {
            if ($preferUnit !== null && ($mention['unit'] === $preferUnit || $mention['hint'] === $preferUnit)) {
                return $mention;
            }
        }

        return $matches[0] ?? null;
    }

    /** Canonical unit of a free-text unit (g, kg, ml, l, piece, loaf, plate, sandwich, cup, slice, spoon, tbsp, tsp) or null. */
    public static function canonicalUnit(?string $unit): ?string
    {
        $normalized = FoodTextNormalizer::normalize($unit);
        if ($normalized === '') {
            return null;
        }

        return self::MEASURES[$normalized] ?? self::COUNT_UNITS[$normalized] ?? null;
    }

    /**
     * Canonical units the text itself mentions (measure words, count-unit words and dual forms).
     *
     * @return list<string>
     */
    public static function unitsIn(string $text): array
    {
        $units = [];
        foreach (self::tokens($text) as $token) {
            $stripped = preg_replace('/^\d+(?:'.self::DECIMAL.'\d+)?(?:'.self::SLASH.'\d+)?/u', '', $token);
            foreach (array_unique([$token, (string) $stripped, (string) self::stripConjunction($token)]) as $candidate) {
                $unit = self::MEASURES[$candidate] ?? self::COUNT_UNITS[$candidate] ?? self::DUALS[$candidate] ?? null;
                if ($unit !== null) {
                    $units[$unit] = true;
                }
            }
        }

        return array_keys($units);
    }

    /** @return list<string> normalized tokens; decimals and fractions are protected from the normalizer. */
    private static function tokens(string $text): array
    {
        $text = strtr($text, ['٫' => '.', '٬' => '', '،' => ',']);
        $text = strtr($text, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']);
        $text = (string) preg_replace('/(\d)[.,](\d)/', '$1'.self::DECIMAL.'$2', $text);
        $text = (string) preg_replace('/(\d)\s*\/\s*(\d)/', '$1'.self::SLASH.'$2', $text);
        $normalized = FoodTextNormalizer::normalize($text);

        return $normalized === '' ? [] : explode(' ', $normalized);
    }

    /** A number or fraction word, also with the Arabic conjunction prefix (وتلاته). */
    private static function word(string $token): ?string
    {
        if (isset(self::WORDS[$token])) {
            return $token;
        }
        $stripped = self::stripConjunction($token);

        return $stripped !== null && isset(self::WORDS[$stripped]) ? $stripped : null;
    }

    private static function dual(string $token): ?string
    {
        if (isset(self::DUALS[$token])) {
            return $token;
        }
        $stripped = self::stripConjunction($token);

        return $stripped !== null && isset(self::DUALS[$stripped]) ? $stripped : null;
    }

    private static function fraction(string $token): ?float
    {
        $word = self::word($token);

        return $word !== null && self::WORDS[$word] < 1 ? (float) self::WORDS[$word] : null;
    }

    private static function stripConjunction(string $token): ?string
    {
        return str_starts_with($token, 'و') && mb_strlen($token) > 2 ? mb_substr($token, 1) : null;
    }
}
