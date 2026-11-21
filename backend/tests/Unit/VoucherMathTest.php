<?php

namespace Tests\Unit;

use App\Support\Payments\PriceCalculator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class VoucherMathTest extends TestCase
{
    /** @return array<string, array{0: int, 1: int, 2: int, 3: int}> price, basis points, discount, final (minor units) */
    public static function cases(): array
    {
        return [
            '500 EGP at 15%' => [50000, 1500, 7500, 42500],
            '500 EGP at 20% is 400' => [50000, 2000, 10000, 40000],
            '500 EGP at 50%' => [50000, 5000, 25000, 25000],
            '500 EGP at 100% is free' => [50000, 10000, 50000, 0],
            'rounds half up (3 at 50%)' => [3, 5000, 2, 1],
            'rounds down below half (1003 at 15%)' => [1003, 1500, 150, 853],
            'zero price stays zero' => [0, 2000, 0, 0],
            'a partial voucher never reaches zero (50 at 99.99%)' => [50, 9999, 49, 1],
            'a 1 minor unit price at 99.99% still pays 1' => [1, 9999, 0, 1],
        ];
    }

    #[DataProvider('cases')]
    public function test_voucher_math_is_integer_and_consistent(int $price, int $bp, int $discount, int $final): void
    {
        $quote = PriceCalculator::quoteVoucher($price, $bp);

        $this->assertSame($discount, $quote['discount_minor']);
        $this->assertSame($final, $quote['final_minor']);
        $this->assertSame($price, $quote['discount_minor'] + $quote['final_minor']);
        $this->assertIsInt($quote['final_minor']);
    }

    public function test_no_voucher_means_no_discount(): void
    {
        $this->assertSame(['discount_minor' => 0, 'final_minor' => 12345], PriceCalculator::quoteVoucher(12345, null));
    }
}
