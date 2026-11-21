<?php

namespace App\Services\AI\Parsers;

/** Cleans model-supplied strings before they are validated, stored or shown. */
final class PlanText
{
    /** Strips tags and control characters and collapses whitespace. Multi-line text keeps single newlines when $multiline. */
    public static function clean(mixed $value, bool $multiline = false): string
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return '';
        }

        $text = strip_tags((string) $value);
        $text = preg_replace('/[\x{0000}-\x{0008}\x{000B}\x{000C}\x{000E}-\x{001F}\x{007F}\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}\x{FEFF}]/u', '', $text) ?? '';

        if ($multiline) {
            $text = preg_replace("/[ \t]+/u", ' ', $text) ?? '';
            $text = preg_replace("/\s*\n\s*/u", "\n", $text) ?? '';
        } else {
            $text = preg_replace('/\s+/u', ' ', $text) ?? '';
        }

        return trim($text);
    }

    public static function nullable(mixed $value, int $max, bool $multiline = true): ?string
    {
        $text = self::clean($value, $multiline);

        return $text === '' ? null : mb_substr($text, 0, $max);
    }
}
