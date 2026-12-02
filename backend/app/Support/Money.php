<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Integer money helper (PRODUCT_DECISIONS_R1 I-7). Amounts are integer minor units (piastres,
 * 100 per major unit); percentages are integer basis points (10000 = 100%). Floats are never
 * used for money: the only rounding is half-up in percentOf().
 */
final class Money
{
    public const MINOR_PER_MAJOR = 100;

    public const BASIS_POINTS_FULL = 10_000;

    /**
     * Parse a decimal major-unit string ("650", "650.5", "650.50") to minor units.
     * Returns null for anything that is not a plain non-negative decimal with at most 2 decimals.
     */
    public static function parseMajor(string $value): ?int
    {
        $value = trim($value);

        if (! preg_match('/^(\d{1,15})(?:\.(\d{1,2}))?$/', $value, $m)) {
            return null;
        }

        return ((int) $m[1]) * self::MINOR_PER_MAJOR + (int) str_pad($m[2] ?? '0', 2, '0');
    }

    /** "650.50 EGP" style, locale independent (dot decimal, no thousands separator). */
    public static function format(int $minor, string $currency = 'EGP'): string
    {
        $sign = $minor < 0 ? '-' : '';
        $abs = abs($minor);

        return sprintf('%s%d.%02d %s', $sign, intdiv($abs, self::MINOR_PER_MAJOR), $abs % self::MINOR_PER_MAJOR, $currency);
    }

    /**
     * Human display for dashboards and receipts: thousands separators, two decimals and a translated currency label
     * (EGP renders as ج.م in Arabic). Never parse this back; use format()/parseMajor() for machine values.
     */
    public static function display(int $minor, string $currency = 'EGP'): string
    {
        $sign = $minor < 0 ? '-' : '';
        $abs = abs($minor);
        $number = number_format(intdiv($abs, self::MINOR_PER_MAJOR), 0, '.', ',').'.'.str_pad((string) ($abs % self::MINOR_PER_MAJOR), 2, '0', STR_PAD_LEFT);
        $label = $currency === 'EGP' ? __('EGP') : $currency;

        return $sign.$number.' '.$label;
    }

    /**
     * Percentage of an amount, rounded half-up (away from zero on .5) to a whole minor unit.
     * 12.5% of 1001 minor = 125.125 -> 125; 15% of 1003 = 150.45 -> 150; 50% of 3 = 1.5 -> 2.
     */
    public static function percentOf(int $minor, int $basisPoints): int
    {
        if ($minor < 0) {
            throw new InvalidArgumentException('Amount must not be negative.');
        }

        if ($basisPoints < 0 || $basisPoints > self::BASIS_POINTS_FULL) {
            throw new InvalidArgumentException('Basis points must be between 0 and 10000.');
        }

        return intdiv($minor * $basisPoints + intdiv(self::BASIS_POINTS_FULL, 2), self::BASIS_POINTS_FULL);
    }

    /** Amount after taking a percentage off, never below zero. */
    public static function afterPercentDiscount(int $minor, int $basisPoints): int
    {
        return $minor - self::percentOf($minor, $basisPoints);
    }

    /** Amount after taking a fixed amount off, floored at zero. */
    public static function afterFixedDiscount(int $minor, int $discountMinor): int
    {
        if ($minor < 0 || $discountMinor < 0) {
            throw new InvalidArgumentException('Amounts must not be negative.');
        }

        return max(0, $minor - $discountMinor);
    }
}
