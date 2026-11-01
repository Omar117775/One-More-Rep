<?php

namespace Tests\Unit;

use App\Support\Money;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_parse_major_converts_decimal_strings_to_minor_units(): void
    {
        $this->assertSame(65000, Money::parseMajor('650'));
        $this->assertSame(65050, Money::parseMajor('650.5'));
        $this->assertSame(65005, Money::parseMajor('650.05'));
        $this->assertSame(0, Money::parseMajor('0.00'));
        $this->assertSame(12345, Money::parseMajor(' 123.45 '));
    }

    public function test_parse_major_rejects_invalid_input(): void
    {
        foreach (['', '-1', '1.234', '1,50', 'abc', '1e3', '.5', '5.', '1 2', '1234567890123456'] as $value) {
            $this->assertNull(Money::parseMajor($value), "Expected [{$value}] to be rejected");
        }
    }

    public function test_format_uses_two_decimals_and_currency(): void
    {
        $this->assertSame('650.00 EGP', Money::format(65000));
        $this->assertSame('0.05 EGP', Money::format(5));
        $this->assertSame('1234.56 USD', Money::format(123456, 'USD'));
        $this->assertSame('-0.99 EGP', Money::format(-99));
    }

    public function test_percent_of_rounds_half_up(): void
    {
        $this->assertSame(2, Money::percentOf(3, 5000));      // 1.5 -> 2
        $this->assertSame(1, Money::percentOf(1, 5000));      // 0.5 -> 1
        $this->assertSame(0, Money::percentOf(1, 4999));      // 0.4999 -> 0
        $this->assertSame(125, Money::percentOf(1001, 1250)); // 125.125 -> 125
        $this->assertSame(150, Money::percentOf(1003, 1500)); // 150.45 -> 150
        $this->assertSame(151, Money::percentOf(1004, 1500)); // 150.6 -> 151
        $this->assertSame(65000, Money::percentOf(65000, 10000));
        $this->assertSame(0, Money::percentOf(65000, 0));
    }

    public function test_percent_of_rejects_out_of_range_input(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Money::percentOf(100, 10001);
    }

    public function test_percent_of_rejects_negative_amounts(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Money::percentOf(-1, 100);
    }

    public function test_discount_helpers_never_go_below_zero(): void
    {
        $this->assertSame(32500, Money::afterPercentDiscount(65000, 5000));
        $this->assertSame(0, Money::afterPercentDiscount(65000, 10000));
        $this->assertSame(55000, Money::afterFixedDiscount(65000, 10000));
        $this->assertSame(0, Money::afterFixedDiscount(5000, 10000));
    }
}
