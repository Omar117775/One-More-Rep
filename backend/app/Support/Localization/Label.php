<?php

namespace App\Support\Localization;

use BackedEnum;
use Illuminate\Support\Str;

/**
 * Localised display text for enum / status / vocabulary values that reach the UI as data (for example
 * `pending`, `bank_transfer`). The English text derived from the value is the translation key, so
 * lang/ar.json carries one entry per value; an untranslated value renders as its English text.
 */
final class Label
{
    /** "bank_transfer" => translated "Bank transfer". */
    public static function of(mixed $value): string
    {
        $text = self::normalize($value);

        return $text === '' ? '' : self::translate(ucfirst($text));
    }

    /**
     * Muscle group ("back") => translated muscle name. A muscle value can collide with an interface word that
     * shares the English text ("Back" is also the navigation button), so a "Muscle group: X" key is tried first
     * and the plain label is the fallback (English needs no entry).
     */
    public static function muscle(mixed $value): string
    {
        $text = self::normalize($value);
        if ($text === '') {
            return '';
        }

        $key = 'Muscle group: '.ucfirst($text);
        $translated = self::translate($key);

        return $translated === $key ? self::of($value) : $translated;
    }

    /** "bank_transfer" => translated "Bank Transfer" (title case, like ucwords). */
    public static function words(mixed $value): string
    {
        $text = self::normalize($value);

        return $text === '' ? '' : self::translate(ucwords($text));
    }

    /** "curated_list" => translated "curated list" (original case preserved, underscores to spaces). */
    public static function lower(mixed $value): string
    {
        $text = self::normalize($value);

        return $text === '' ? '' : self::translate($text);
    }

    /**
     * Audit / activity entity type ("App\Models\NutritionPlan", "user") => translated "Nutrition plan" / "User".
     * Every model in app/Models has an Arabic entry (LocalizationCompletenessTest); unknown types render in English.
     */
    public static function entity(?string $type): string
    {
        $base = class_basename(trim((string) $type));

        return $base === '' ? __('Entity') : self::of(Str::snake($base));
    }

    /**
     * Audit action identifier ("payment.refund_confirmed" or an AuditAction case) => translated "Payment refund
     * confirmed". Filtering and storage keep the raw value; only the display is localised. Unknown ids render in English.
     */
    public static function action(mixed $value): string
    {
        $text = trim(str_replace(['.', '_'], ' ', self::rawValue($value)));

        return $text === '' ? '' : self::translate(ucfirst($text));
    }

    /** UI language code ("ar", "en") => translated language name. */
    public static function locale(mixed $value): string
    {
        $code = strtolower(self::rawValue($value));

        return match ($code) {
            'ar' => __('Arabic'),
            'en' => __('English'),
            default => $code,
        };
    }

    private static function rawValue(mixed $value): string
    {
        return $value instanceof BackedEnum ? (string) $value->value : trim((string) $value);
    }

    /** A value that happens to name a PHP lang group ("validation") would translate to an array: keep the text. */
    private static function translate(string $text): string
    {
        $translated = __($text);

        return is_string($translated) ? $translated : $text;
    }

    private static function normalize(mixed $value): string
    {
        if ($value instanceof BackedEnum) {
            $value = $value->value;
        }

        return str_replace('_', ' ', trim((string) $value));
    }
}
