<?php

namespace Tests\Feature;

use App\Support\Localization\Label;
use App\Support\Money;
use Tests\Concerns\CreatesUsers;

class LocalizationWebTest extends FeatureTestCase
{
    use CreatesUsers;

    public function test_dashboard_defaults_to_arabic_rtl_when_configured_for_coach_and_admin(): void
    {
        config(['app.dashboard_locale' => 'ar']);

        $this->actingAs($this->createSuperAdmin())->get('/admin/dashboard')
            ->assertOk()
            ->assertSee('<html lang="ar" dir="rtl">', false)
            ->assertSee('التحليلات العامة')
            ->assertSee('سجل التدقيق')
            ->assertHeader('Content-Language', 'ar');

        auth()->logout();

        $this->actingAs($this->createCoach())->get('/coach/dashboard')
            ->assertOk()
            ->assertSee('<html lang="ar" dir="rtl">', false)
            ->assertSee('نظرة عامة للمدرب')
            ->assertSee('برامج التمرين');
    }

    public function test_locale_switch_sets_cookie_and_renders_english_ltr(): void
    {
        config(['app.dashboard_locale' => 'ar']);
        $admin = $this->createSuperAdmin();

        $response = $this->actingAs($admin)->from('/admin/dashboard')->post('/locale', ['locale' => 'en']);
        $response->assertRedirect('/admin/dashboard');
        $response->assertCookie('omr_locale', 'en', false);

        $cookie = collect($response->headers->getCookies())->first(fn ($c) => $c->getName() === 'omr_locale');
        $this->assertSame('lax', $cookie->getSameSite());
        $this->assertGreaterThanOrEqual(60 * 60 * 24 * 364, $cookie->getExpiresTime() - time());

        $this->actingAs($admin)->withUnencryptedCookie('omr_locale', 'en')->get('/admin/dashboard')
            ->assertOk()
            ->assertSee('<html lang="en" dir="ltr">', false)
            ->assertSee('Global System Analytics');
    }

    public function test_arabic_cookie_wins_over_english_default(): void
    {
        config(['app.dashboard_locale' => 'en']);

        $this->withUnencryptedCookie('omr_locale', 'ar')->get('/login')
            ->assertOk()
            ->assertSee('dir="rtl"', false)
            ->assertSee('تسجيل الدخول');
    }

    public function test_invalid_locale_is_rejected_and_sets_no_cookie(): void
    {
        $response = $this->from('/login')->post('/locale', ['locale' => 'fr']);

        $response->assertRedirect('/login');
        $response->assertSessionHasErrors('locale');
        $response->assertCookieMissing('omr_locale');
    }

    public function test_locale_switch_never_redirects_to_another_host(): void
    {
        $response = $this->withHeader('Referer', 'https://evil.example/phish')->post('/locale', ['locale' => 'ar']);

        $this->assertStringStartsWith('http://localhost', (string) $response->headers->get('Location'));

        // A look-alike host that merely starts with this host is foreign too (prefix check bypass).
        $lookAlike = $this->withHeader('Referer', 'http://localhost.evil.example/phish')->post('/locale', ['locale' => 'en']);
        $this->assertStringNotContainsString('evil.example', (string) $lookAlike->headers->get('Location'));
        $this->assertSame(url('/'), $lookAlike->headers->get('Location'));

        // The same origin is honoured.
        $same = $this->withHeader('Referer', url('/coach/trainees?page=2'))->post('/locale', ['locale' => 'en']);
        $this->assertSame(url('/coach/trainees?page=2'), $same->headers->get('Location'));
    }

    public function test_bad_locale_cookie_values_fall_back_and_are_never_reflected(): void
    {
        config(['app.dashboard_locale' => 'ar']);

        foreach (['fr', '../en', 'en<script>', str_repeat('x', 300), 'eyJpdiI6IkV4YW1wbGUifQ=='] as $bad) {
            $response = $this->withUnencryptedCookie('omr_locale', $bad)->get('/login')->assertOk();

            $this->assertStringContainsString('<html lang="ar" dir="rtl"', $response->getContent(), $bad);
            $this->assertSame('ar', $response->headers->get('Content-Language'), $bad);
            $this->assertStringNotContainsString($bad, (string) $response->headers->get('Content-Language'));
        }
    }

    public function test_locale_switch_redirects_are_same_origin_only_in_every_branch(): void
    {
        foreach ([
            'https://evil.example\\@localhost:8000/x',  // browsers read "\" as "/" (parse_url disagrees)
            'http://user:pass@localhost:8000/x',       // user-info is never followed
            'https://evil.example/phish',
        ] as $referer) {
            $valid = $this->withHeader('Referer', $referer)->post('/locale', ['locale' => 'en']);
            $this->assertSame(url('/'), $valid->headers->get('Location'), $referer);

            // A rejected locale must not fall back to the framework's raw-Referer redirect either.
            $invalid = $this->withHeader('Referer', $referer)->post('/locale', ['locale' => 'fr']);
            $this->assertSame(url('/'), $invalid->headers->get('Location'), $referer);
            $invalid->assertSessionHasErrors('locale')->assertCookieMissing('omr_locale');
        }
    }

    public function test_audit_entity_labels_and_units_follow_the_dashboard_language(): void
    {
        app()->setLocale('ar');
        $this->assertSame('خطة التغذية', Label::entity('App\Models\NutritionPlan'));
        $this->assertSame('المستخدم', Label::entity('user'));
        $this->assertSame('الكيان', Label::entity(null));
        $this->assertSame('— سم', __(':value cm', ['value' => '—']));
        $this->assertSame('72.5 كجم', __(':value kg', ['value' => 72.5]));
        app()->setLocale('en');
        $this->assertSame('Nutrition plan', Label::entity('App\Models\NutritionPlan'));
        $this->assertSame('— cm', __(':value cm', ['value' => '—']));
    }

    public function test_guest_login_page_is_localized_in_both_languages(): void
    {
        config(['app.dashboard_locale' => 'ar']);

        $this->get('/login')
            ->assertOk()
            ->assertSee('<html lang="ar" dir="rtl">', false)
            ->assertSee('تسجيل الدخول')
            ->assertSee('البريد الإلكتروني')
            ->assertSee('العربية')
            ->assertSee('English');

        $this->withUnencryptedCookie('omr_locale', 'en')->get('/login')
            ->assertOk()
            ->assertSee('<html lang="en" dir="ltr">', false)
            ->assertSee('Sign In')
            ->assertSee('Email Address');
    }

    public function test_error_pages_and_account_deletion_are_localized(): void
    {
        config(['app.dashboard_locale' => 'ar']);

        $this->get('/account/delete')->assertOk()->assertSee('احذف حسابك');
        $this->get('/does-not-exist')->assertNotFound();
    }

    public function test_key_pages_render_in_both_locales(): void
    {
        $admin = $this->createSuperAdmin();

        foreach (['ar', 'en'] as $locale) {
            config(['app.dashboard_locale' => $locale]);

            foreach (['/admin/dashboard', '/admin/foods', '/admin/vouchers', '/admin/payments', '/admin/users', '/admin/audit'] as $page) {
                $this->actingAs($admin)->get($page)->assertOk()->assertSee('lang="'.$locale.'"', false);
            }

            auth()->logout();
        }
    }

    public function test_root_redirects_to_login_and_dashboards_keep_the_language(): void
    {
        $this->get('/')->assertRedirect(route('login'));

        // A signed-in coach or admin who opens "/" is forwarded to their own dashboard (no redirect loop with the guest middleware).
        $this->actingAs($this->createCoach())->get('/')->assertRedirect('/coach/dashboard');
        auth()->logout();
        $this->actingAs($this->createSuperAdmin())->get('/')->assertRedirect('/admin/dashboard');
    }

    public function test_language_switch_works_from_every_layout_and_keeps_the_page(): void
    {
        $admin = $this->createSuperAdmin();

        foreach (['/login', '/account/delete', '/admin/dashboard', '/admin/payments'] as $page) {
            $this->actingAs($admin)->from($page)->post('/locale', ['locale' => 'en'])
                ->assertRedirect(url($page))->assertCookie('omr_locale', 'en', false);
        }
        auth()->logout();

        $this->actingAs($this->createCoach())->from('/coach/trainees')->post('/locale', ['locale' => 'ar'])
            ->assertRedirect(url('/coach/trainees'))->assertCookie('omr_locale', 'ar', false);
    }

    public function test_audit_actions_and_money_render_localized(): void
    {
        app()->setLocale('ar');
        $this->assertSame('تأكيد استرداد دفعة', Label::action('payment.refund_confirmed'));
        $this->assertSame('1,234.50 ج.م', Money::display(123450));
        $this->assertSame('1,234.50 USD', Money::display(123450, 'USD'));
        $this->assertSame('العربية', Label::locale('ar'));
        app()->setLocale('en');
        $this->assertSame('Payment refund confirmed', Label::action('payment.refund_confirmed'));
        $this->assertSame('1,234.50 EGP', Money::display(123450));
        $this->assertSame('-0.05 EGP', Money::display(-5));
        $this->assertSame('Some future action', Label::action('some.future_action'));
    }

    public function test_arabic_dashboards_show_no_common_english_ui_words(): void
    {
        config(['app.dashboard_locale' => 'ar']);
        $words = ['Dashboard', 'Trainees', 'Save', 'Cancel', 'Search', 'Payments', 'Filter', 'Actions', 'Delete', 'Edit', 'Status'];

        $pages = [
            [$this->createSuperAdmin(), ['/admin/dashboard', '/admin/users', '/admin/payments', '/admin/audit', '/admin/vouchers', '/admin/foods', '/admin/subscription-plans', '/admin/receipts']],
            [$this->createCoach(), ['/coach/dashboard', '/coach/trainees', '/coach/programs', '/coach/exercises', '/coach/subscription']],
        ];

        foreach ($pages as [$user, $urls]) {
            foreach ($urls as $url) {
                $response = $this->actingAs($user)->get($url)->assertOk();
                // Only visible text: drop tags (attributes, class names, URLs) and scripts/styles.
                $html = (string) preg_replace(['/<script\b.*?<\/script>/is', '/<style\b.*?<\/style>/is'], '', $response->getContent());
                $visible = html_entity_decode(strip_tags($html));

                foreach ($words as $word) {
                    $this->assertDoesNotMatchRegularExpression('/\b'.$word.'\b/', $visible, "English \"{$word}\" shown on {$url} in Arabic");
                }
            }
            auth()->logout();
        }
    }
}
