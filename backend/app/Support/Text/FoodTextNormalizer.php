<?php

namespace App\Support\Text;

/**
 * The ONE normalizer for food names, aliases and search queries (storage and search must agree).
 *
 * Arabic: strips diacritics (tashkeel, Quranic marks, superscript alef), tatweel and zero-width characters, maps
 * alef variants (أ إ آ ٱ) to bare alef, alef maksura (ى) to ya, ta marbuta (ة) to ha and hamza-carriers (ؤ ئ) to
 * their base letters, and folds Arabic-Indic and Persian digits to ASCII. Latin text is lowercased and accents are
 * kept as typed. Punctuation becomes a space and runs of whitespace collapse to one space.
 */
final class FoodTextNormalizer
{
    /** @var array<string, string> */
    private const MAP = [
        'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا',
        'ى' => 'ي', 'ئ' => 'ي', 'ؤ' => 'و', 'ة' => 'ه', 'ی' => 'ي', 'ک' => 'ك',
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
    ];

    public static function normalize(?string $text): string
    {
        if ($text === null) {
            return '';
        }

        if (class_exists(\Normalizer::class)) {
            $text = \Normalizer::normalize($text, \Normalizer::FORM_C) ?: $text;
        }
        // Diacritics (U+064B..U+065F, U+0670, U+06D6..U+06ED), tatweel (U+0640), zero-width and bidi marks.
        $text = (string) preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{06D6}-\x{06ED}\x{0640}\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}\x{FEFF}]/u', '', $text);
        $text = strtr(mb_strtolower($text, 'UTF-8'), self::MAP);
        $text = (string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text);

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}
