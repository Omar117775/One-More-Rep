<?php

namespace Tests\Feature;

class LocalizationApiTest extends FeatureTestCase
{
    private function loginErrors(array $headers = []): array
    {
        $response = $this->postJson('/api/v1/auth/login', ['email' => 'not-an-email', 'password' => ''], $headers);
        $response->assertStatus(422);

        return [$response->json('errors.email.0'), $response];
    }

    public function test_accept_language_ar_returns_arabic_validation_messages(): void
    {
        [$message, $response] = $this->loginErrors(['Accept-Language' => 'ar']);

        $this->assertStringContainsString('البريد الإلكتروني', $message);
        $response->assertHeader('Content-Language', 'ar');
        $this->assertStringContainsString('Accept-Language', (string) $response->headers->get('Vary'));
    }

    public function test_the_validation_summary_suffix_is_arabic_too(): void
    {
        $response = $this->withHeader('Accept-Language', 'ar')->postJson('/api/v1/auth/login', [])->assertUnprocessable();

        $message = (string) $response->json('message');
        $this->assertStringNotContainsString('more error', $message, 'no English "(and N more error)" suffix');
        $this->assertStringContainsString('(و1 خطأ آخر)', $message);
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', (string) $response->json('errors.email.0'));
    }

    public function test_regional_and_quality_values_are_respected(): void
    {
        [$message] = $this->loginErrors(['Accept-Language' => 'fr;q=0.9, ar-EG;q=0.8, en;q=0.4']);
        $this->assertStringContainsString('البريد الإلكتروني', $message);

        [$message] = $this->loginErrors(['Accept-Language' => 'ar;q=0.3, en;q=0.9']);
        $this->assertStringContainsString('email', $message);
    }

    public function test_missing_header_returns_english(): void
    {
        [$message, $response] = $this->loginErrors();

        $this->assertStringContainsString('email', $message);
        $this->assertStringNotContainsString('البريد', $message);
        $response->assertHeader('Content-Language', 'en');
    }

    public function test_unsupported_language_falls_back_to_english(): void
    {
        [$message, $response] = $this->loginErrors(['Accept-Language' => 'fr-FR,de;q=0.8']);

        $this->assertStringContainsString('email', $message);
        $response->assertHeader('Content-Language', 'en');
    }

    public function test_domain_error_message_is_arabic_for_ar(): void
    {
        $response = $this->getJson('/api/v1/auth/me', ['Accept-Language' => 'ar']);

        $response->assertStatus(401);
        $this->assertSame('غير مسجّل الدخول.', $response->json('message'));
        $this->assertSame('unauthenticated', $response->json('code'));
    }
}
