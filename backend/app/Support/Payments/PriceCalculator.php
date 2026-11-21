<?php

namespace App\Support\Payments;

use App\Enums\Enums\DiscountType;
use App\Models\Discount;
use App\Support\Money;

/**
 * Server-side purchase math (PRODUCT_DECISIONS_R1 #9, #12). Integer minor units only; percentages are
 * basis points rounded half-up in Money. The final amount is never below zero and always equals
 * price minus discount.
 */
final class PriceCalculator
{
    /** @return array{discount_minor: int, final_minor: int} */
    public static function quote(int $priceMinor, ?Discount $discount): array
    {
        if ($discount === null) {
            return ['discount_minor' => 0, 'final_minor' => $priceMinor];
        }

        $final = match ($discount->type) {
            DiscountType::FIXED => Money::afterFixedDiscount($priceMinor, (int) $discount->amount_minor),
            DiscountType::PERCENT => Money::afterPercentDiscount($priceMinor, (int) $discount->percent_bp),
        };

        return ['discount_minor' => $priceMinor - $final, 'final_minor' => $final];
    }

    /**
     * Voucher math: a percentage in basis points (1500..10000) off the price, half-up, never below zero.
     * 500.00 EGP (50000) at 20 % -> 40000; at 100 % -> 0.
     *
     * @return array{discount_minor: int, final_minor: int}
     */
    public static function quoteVoucher(int $priceMinor, ?int $percentBp): array
    {
        if ($percentBp === null) {
            return ['discount_minor' => 0, 'final_minor' => $priceMinor];
        }

        $final = Money::afterPercentDiscount($priceMinor, $percentBp);

        // Rounding must never turn a partial voucher into a free purchase: only exactly 100 % (or a free plan)
        // reaches zero, anything else pays at least the smallest unit through the gateway.
        if ($final === 0 && $percentBp < Money::BASIS_POINTS_FULL && $priceMinor > 0) {
            $final = 1;
        }

        return ['discount_minor' => $priceMinor - $final, 'final_minor' => $final];
    }
}
