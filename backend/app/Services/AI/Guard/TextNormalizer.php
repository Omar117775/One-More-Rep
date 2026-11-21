<?php

namespace App\Services\AI\Guard;

use Normalizer;

/**
 * Text helpers shared by the guards. normalize() builds the matching form of a text and is used on user input AND on
 * model output: NFKC (intl when available, otherwise a full-width fallback), removal of invisible/format characters
 * (zero-width, bidi, tag characters, variation selectors), Arabic diacritics and letter unification, and a small
 * confusables skeleton (Cyrillic/Greek look-alikes become Latin) so "руthon" is matched as "python".
 * Format characters are removed everywhere, including ZWJ/ZWNJ: the form is only for matching, never shown.
 */
final class TextNormalizer
{
    /** Look-alike letters (already lowercase) mapped to the Latin letter they imitate. */
    private const CONFUSABLES = [
        // Cyrillic
        'а' => 'a', 'в' => 'b', 'с' => 'c', 'е' => 'e', 'н' => 'h', 'і' => 'i', 'ј' => 'j', 'к' => 'k', 'м' => 'm', 'о' => 'o',
        'р' => 'p', 'т' => 't', 'у' => 'y', 'х' => 'x', 'ѕ' => 's', 'ԁ' => 'd', 'ɡ' => 'g', 'ѵ' => 'v', 'ԝ' => 'w', 'ӏ' => 'l',
        // Greek
        'α' => 'a', 'β' => 'b', 'ε' => 'e', 'ι' => 'i', 'κ' => 'k', 'ν' => 'v', 'ο' => 'o', 'ρ' => 'p', 'τ' => 't', 'υ' => 'u', 'χ' => 'x', 'γ' => 'y', 'η' => 'n',
    ];

    public static function normalize(string $text): string
    {
        $text = self::compat($text);
        $text = preg_replace('/[\p{Cf}\x{FE00}-\x{FE0F}\x{E0100}-\x{E01EF}\x{0640}\x{064B}-\x{065F}\x{0670}]/u', '', $text) ?? $text;
        $text = mb_strtolower($text);
        $text = strtr($text, self::CONFUSABLES);
        $text = strtr($text, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ى' => 'ي', 'ة' => 'ه', 'ؤ' => 'و', 'ئ' => 'ي']);
        $text = preg_replace('/(?<=\d),(?=\d{3}(?!\d))/', '', $text) ?? $text;

        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }

    /** True when the text contains Unicode tag characters (U+E0000-E007F), which can hide instructions. */
    public static function hasTagCharacters(string $text): bool
    {
        return (bool) preg_match('/[\x{E0000}-\x{E007F}]/u', $text);
    }

    /** NFKC with a safe fallback when ext-intl is missing (full-width forms and the ideographic space). */
    private static function compat(string $text): string
    {
        if (class_exists(Normalizer::class)) {
            $normalized = Normalizer::normalize($text, Normalizer::FORM_KC);

            if (is_string($normalized)) {
                return $normalized;
            }
        }

        return preg_replace_callback(
            '/[\x{FF01}-\x{FF5E}\x{3000}]/u',
            fn (array $m) => $m[0] === "\u{3000}" ? ' ' : mb_chr(mb_ord($m[0]) - 0xFEE0),
            $text,
        ) ?? $text;
    }

    /** 'ar' when at least a third of the letters are Arabic script, otherwise 'en'. */
    public static function language(string $text): string
    {
        $arabic = preg_match_all('/\p{Arabic}/u', $text);
        $letters = preg_match_all('/\p{L}/u', $text);

        return $letters > 0 && ($arabic / $letters) >= 0.33 ? 'ar' : 'en';
    }

    /** Whole-text match of a normalized term list. Latin terms match on a word start; Arabic terms match anywhere. */
    public static function containsAny(string $normalized, array $terms, bool $wholeWord = false): bool
    {
        foreach ($terms as $term) {
            if (self::matches($normalized, $term, $wholeWord)) {
                return true;
            }
        }

        return false;
    }

    private static function matches(string $normalized, string $term, bool $wholeWord): bool
    {
        $term = self::normalize($term);

        if (preg_match('/\p{Arabic}/u', $term)) {
            return str_contains($normalized, $term);
        }

        $quoted = preg_quote($term, '/');
        $end = $wholeWord ? '(?:s|es)?(?![\p{L}\p{N}])' : '';

        return (bool) preg_match('/(?<![\p{L}\p{N}])'.$quoted.$end.'/u', $normalized);
    }
}
