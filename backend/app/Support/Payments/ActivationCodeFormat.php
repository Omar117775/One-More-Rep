<?php

namespace App\Support\Payments;

use RuntimeException;

/**
 * Activation code format: OMR- followed by 26 Crockford base32 characters (128 random bits, last
 * character carries 3 bits), grouped for reading: OMR-XXXX-XXXX-XXXX-XXXX-XXXX-XXXX-XX.
 * Input is normalised (case, separators, I/L -> 1, O -> 0) before hashing so typing slips of
 * look-alike characters do not matter. Only the HMAC of the canonical form is stored.
 */
final class ActivationCodeFormat
{
    private const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    private const BODY_LENGTH = 26;

    public static function generate(): string
    {
        $bits = '';
        foreach (str_split(random_bytes(16)) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }
        $bits .= '00'; // 128 -> 130 bits = 26 groups of 5

        $body = '';
        foreach (str_split($bits, 5) as $chunk) {
            $body .= self::ALPHABET[bindec($chunk)];
        }

        return self::canonical($body);
    }

    /** Canonical display/hash form for a 26-character body, or null if the input is not a valid code shape. */
    public static function normalize(string $input): ?string
    {
        $value = strtoupper(preg_replace('/[\s\-]+/', '', $input) ?? '');

        if (str_starts_with($value, 'OMR')) {
            $value = substr($value, 3);
        }

        $value = strtr($value, ['I' => '1', 'L' => '1', 'O' => '0']);

        if (strlen($value) !== self::BODY_LENGTH || ! preg_match('/^['.self::ALPHABET.']+$/', $value)) {
            return null;
        }

        return self::canonical($value);
    }

    public static function prefix(string $canonical): string
    {
        return substr($canonical, 4, 4);
    }

    public static function hash(string $canonical): string
    {
        return hash_hmac('sha256', $canonical, self::key());
    }

    /**
     * HMAC key. Production must set ACTIVATION_CODE_PEPPER; the APP_KEY fallback is only for
     * local/testing. An empty resolved key is always an error.
     */
    private static function key(): string
    {
        $pepper = (string) config('activation_codes.pepper');

        if ($pepper === '' && app()->environment('production')) {
            throw new RuntimeException('ACTIVATION_CODE_PEPPER must be set in production.');
        }

        $key = $pepper !== '' ? $pepper : (string) config('app.key');

        if ($key === '') {
            throw new RuntimeException('No key available for hashing activation codes.');
        }

        return $key;
    }

    private static function canonical(string $body): string
    {
        return 'OMR-'.implode('-', str_split($body, 4));
    }
}
