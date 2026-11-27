<?php

namespace Tests\Feature;

use Tests\TestCase;

class LegalPagesTest extends TestCase
{
    public function test_pages_render_in_english_with_key_sections_and_links(): void
    {
        $this->withUnencryptedCookie('omr_locale', 'en')->get('/privacy')
            ->assertOk()->assertSee('<html lang="en" dir="ltr">', false)
            ->assertSee('Data we collect')->assertSee('AI assistant')->assertSee('Retention and deletion')
            ->assertSee('2026-11-27')->assertSee('Available on the store listing.')
            ->assertSee(route('account.delete'), false)->assertSee(route('legal.terms'), false);

        $this->withUnencryptedCookie('omr_locale', 'en')->get('/terms')
            ->assertOk()->assertSee('Not medical advice')->assertSee(route('legal.privacy'), false);

        $this->withUnencryptedCookie('omr_locale', 'en')->get('/account/delete')
            ->assertOk()->assertSee(route('legal.privacy'), false)->assertSee(route('legal.terms'), false);
    }

    public function test_pages_default_to_arabic_rtl(): void
    {
        config(['app.dashboard_locale' => 'ar']);

        $this->get('/privacy')->assertOk()->assertSee('<html lang="ar" dir="rtl">', false)->assertSee('البيانات التي نجمعها')->assertSee('سياسة الخصوصية');
        $this->get('/terms')->assertOk()->assertSee('ليست نصيحة طبية');
    }

    public function test_support_email_comes_from_config(): void
    {
        config(['app.support_email' => 'help@example.com']);

        $this->withUnencryptedCookie('omr_locale', 'en')->get('/privacy')->assertOk()->assertSee('mailto:help@example.com', false);
    }

    public function test_pages_send_a_csp_header_and_have_no_inline_script(): void
    {
        foreach (['/privacy', '/terms'] as $path) {
            $response = $this->get($path)->assertOk();
            $this->assertNotEmpty($response->headers->get('Content-Security-Policy') ?? $response->headers->get('Content-Security-Policy-Report-Only'));
            $this->assertStringNotContainsString('<script', $response->getContent());
        }
    }
}
