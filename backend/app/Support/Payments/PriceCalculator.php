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
}
