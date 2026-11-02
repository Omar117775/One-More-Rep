<?php

namespace App\Support;

/** Parses TRUSTED_PROXIES / TRUSTED_HOSTS env lists. Empty means "trust nothing". */
class TrustedNetworks
{
    /** @return array<int, string>|string|null  '*' string, a list, or null when unset */
    public static function proxies(?string $value): array|string|null
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        if ($value === '*' || $value === '**') {
            return '*';
        }

        return self::list($value);
    }

    /** @return array<int, string>|null anchored, regex-quoted host patterns */
    public static function hosts(?string $value): ?array
    {
        $hosts = self::list((string) $value);

        return $hosts === [] ? null : array_map(fn (string $h) => '^'.preg_quote($h, '/').'$', $hosts);
    }

    /** @return array<int, string> */
    private static function list(string $value): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $value)), fn ($v) => $v !== ''));
    }
}
