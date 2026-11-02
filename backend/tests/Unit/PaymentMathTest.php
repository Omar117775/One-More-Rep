<?php

namespace Tests\Unit;

use App\Enums\Enums\DiscountType;
use App\Models\Discount;
use App\Support\Money;
use App\Support\Payments\ActivationCodeFormat;
use App\Support\Payments\PriceCalculator;
use Tests\TestCase;

class PaymentMathTest extends TestCase
{
    public function test_percent_rounds_half_up(): void
    {
        $this->assertSame(2, Money::percentOf(3, 5000));      // 1.5 -> 2
        $this->assertSame(125, Money::percentOf(1001, 1250)); // 125.125 -> 125
        $this->assertSame(150, Money::percentOf(1003, 1500)); // 150.45 -> 150
        $this->assertSame(151, Money::percentOf(1005, 1500)); // 150.75 -> 151
        $this->assertSame(0, Money::percentOf(1, 4999));      // 0.4999 -> 0
        $this->assertSame(1, Money::percentOf(1, 5000));      // 0.5 -> 1
    }

    public function test_discount_math_final_is_price_minus_discount_and_never_negative(): void
    {
        $percent = new Discount;
        $percent->type = DiscountType::PERCENT;
        $percent->percent_bp = 1500;
        $this->assertSame(['discount_minor' => 9750, 'final_minor' => 55250], PriceCalculator::quote(65000, $percent));

        $full = new Discount;
        $full->type = DiscountType::PERCENT;
        $full->percent_bp = 10000;
        $this->assertSame(['discount_minor' => 65000, 'final_minor' => 0], PriceCalculator::quote(65000, $full));

        $fixed = new Discount;
        $fixed->type = DiscountType::FIXED;
        $fixed->amount_minor = 10000;
        $this->assertSame(['discount_minor' => 10000, 'final_minor' => 55000], PriceCalculator::quote(65000, $fixed));

        $fixed->amount_minor = 999999;
        $this->assertSame(['discount_minor' => 65000, 'final_minor' => 0], PriceCalculator::quote(65000, $fixed));

        $this->assertSame(['discount_minor' => 0, 'final_minor' => 65000], PriceCalculator::quote(65000, null));
    }

    public function test_activation_code_format_roundtrip_and_normalisation(): void
    {
        $code = ActivationCodeFormat::generate();

        $this->assertMatchesRegularExpression('/^OMR-[0-9A-HJKMNP-TV-Z]{4}(-[0-9A-HJKMNP-TV-Z]{4}){5}-[0-9A-HJKMNP-TV-Z]{2}$/', $code);
        $this->assertSame(substr($code, 4, 4), ActivationCodeFormat::prefix($code));
        $this->assertSame($code, ActivationCodeFormat::normalize($code));
        $this->assertSame($code, ActivationCodeFormat::normalize(strtolower(str_replace('-', ' ', $code))));
        $this->assertNull(ActivationCodeFormat::normalize('OMR-TOO-SHORT'));
        $this->assertNull(ActivationCodeFormat::normalize(str_replace('OMR-', 'OMR-U', $code)));
        $this->assertNotSame($code, ActivationCodeFormat::generate());
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', ActivationCodeFormat::hash($code));
    }

    public function test_hash_depends_on_the_pepper(): void
    {
        $code = ActivationCodeFormat::generate();
        config(['activation_codes.pepper' => 'pepper-one']);
        $one = ActivationCodeFormat::hash($code);
        config(['activation_codes.pepper' => 'pepper-two']);

        $this->assertNotSame($one, ActivationCodeFormat::hash($code));
    }
}
