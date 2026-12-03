<?php

namespace Tests\Feature;

use App\Enums\Enums\PaymentStatus;
use App\Support\Localization\Label;
use Tests\Concerns\CreatesUsers;

/** E2E 2026-12-03: the "submitted" payment status read "تاريخ التقديم" (submission date) because it shared the column header's key. */
class PaymentStatusLabelTest extends FeatureTestCase
{
    use CreatesUsers;

    public function test_the_submitted_status_and_the_submitted_at_header_have_distinct_arabic_text(): void
    {
        app()->setLocale('ar');

        $this->assertSame('مقدَّم', Label::of(PaymentStatus::SUBMITTED->value));
        $this->assertSame('تاريخ التقديم', __('Submitted at'));
    }

    public function test_the_payments_page_filter_shows_the_status_word_and_the_header_shows_the_date_label(): void
    {
        $html = $this->actingAs($this->createSuperAdmin())->withUnencryptedCookie('omr_locale', 'ar')->get('/admin/payments')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<option value="submitted"[^>]*>\s*مقدَّم\s*<\/option>/u', $html);
        $this->assertStringContainsString('<th>تاريخ التقديم</th>', $html);
    }
}
