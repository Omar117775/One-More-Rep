<?php

namespace App\Services\Knowledge;

use InvalidArgumentException;

/**
 * Portable embedding storage: base64 of packed little-endian float32 (4 bytes per dimension, about 5.5 KB for 1024
 * dims). Plain text, so the same column works on PostgreSQL and SQLite and survives PDO untouched.
 */
final class EmbeddingCodec
{
    /** @param  list<float|int>  $vector */
    public static function encode(array $vector): string
    {
        if ($vector === []) {
            throw new InvalidArgumentException('Empty embedding.');
        }

        return base64_encode(pack('g*', ...array_map('floatval', $vector)));
    }

    /** @return list<float>|null null when the stored value is missing or malformed */
    public static function decode(?string $stored): ?array
    {
        if ($stored === null || $stored === '') {
            return null;
        }

        $raw = base64_decode($stored, true);

        if ($raw === false || $raw === '' || strlen($raw) % 4 !== 0) {
            return null;
        }

        $values = unpack('g*', $raw);

        return $values === false ? null : array_values($values);
    }

    /**
     * @param  list<float>  $a
     * @param  list<float>  $b
     */
    public static function cosine(array $a, array $b): float
    {
        $n = count($a);

        if ($n === 0 || $n !== count($b)) {
            return 0.0;
        }

        $dot = $na = $nb = 0.0;

        for ($i = 0; $i < $n; $i++) {
            $dot += $a[$i] * $b[$i];
            $na += $a[$i] * $a[$i];
            $nb += $b[$i] * $b[$i];
        }

        return $na > 0 && $nb > 0 ? $dot / (sqrt($na) * sqrt($nb)) : 0.0;
    }
}
