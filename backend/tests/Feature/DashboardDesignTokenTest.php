<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Blade;
use PHPUnit\Framework\ExpectationFailedException;

class DashboardDesignTokenTest extends FeatureTestCase
{
    /** Pages rendered by the guard; parameterised pages are covered by their own feature tests. */
    private const ADMIN_PAGES = [
        '/admin/dashboard', '/admin/users', '/admin/users/create', '/admin/exercise-requests',
        '/admin/relationships', '/admin/exercises', '/admin/exercises/create', '/admin/audit',
        '/admin/subscription-plans', '/admin/subscription-plans/create', '/admin/payments',
        '/admin/discounts', '/admin/receipts', '/admin/activation-codes',
    ];

    private const COACH_PAGES = [
        '/coach/dashboard', '/coach/trainees', '/coach/programs', '/coach/programs/create', '/coach/exercises',
    ];

    /**
     * Justified hex colors outside the token block. Keep empty unless a case is truly unavoidable.
     *
     * @var list<string>
     */
    private const HEX_ALLOW_LIST = [];

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->roles()->attach(Role::firstOrCreate(['name' => $role])->id);

        return $user;
    }

    /** Remove the single block where hex colors are allowed. */
    private function withoutTokenBlock(string $html): string
    {
        return preg_replace('#<style id="design-tokens"[^>]*>.*?</style>#s', '', $html) ?? $html;
    }

    private function assertTokenOnly(string $html, string $page): void
    {
        $body = $this->withoutTokenBlock($html);

        $this->assertStringContainsString('id="design-tokens"', $html, "{$page}: token block missing");
        $this->assertDoesNotMatchRegularExpression('/\sstyle\s*=\s*"[^"]*color\s*:/i', $body, "{$page}: inline color style");
        $this->assertDoesNotMatchRegularExpression('/\sstyle\s*=/i', $body, "{$page}: inline style attribute");

        // (?<!&): HTML numeric entities such as &#039; (an escaped apostrophe in a Faker name like
        // "O'Keefe") are not colors; matching them made this test flaky (QA run r1118).
        preg_match_all('/(?<!&)#[0-9a-fA-F]{3,8}\b/', $body, $matches);
        // Anchors such as href="#main-content" are not colors; keep only hex-only strings.
        $hex = array_values(array_filter(
            array_unique($matches[0]),
            fn (string $m): bool => ctype_xdigit(substr($m, 1)) && ! in_array($m, self::HEX_ALLOW_LIST, true),
        ));
        $this->assertSame([], $hex, "{$page}: hardcoded hex colors outside the token block");
    }

    public function test_html_entities_are_not_treated_as_hex_colors_but_real_colors_are(): void
    {
        $tokens = '<style id="design-tokens">:root{--x:#fff}</style>';

        // An escaped apostrophe in user content must not trip the check.
        $this->assertTokenOnly($tokens.'<p>Kassandra O&#039;Keefe &#x27; &#39;</p>', 'entity-fixture');

        // A real hardcoded color outside the token block must still be caught.
        try {
            $this->assertTokenOnly($tokens.'<p class="a">#ff0000</p>', 'color-fixture');
            $this->fail('A hardcoded hex color was not detected.');
        } catch (ExpectationFailedException $e) {
            $this->assertStringContainsString('hardcoded hex colors', $e->getMessage());
        }
    }

    public function test_admin_pages_use_tokens_only(): void
    {
        $admin = $this->userWithRole('super_admin');

        foreach (self::ADMIN_PAGES as $page) {
            $response = $this->actingAs($admin)->get($page);
            $response->assertOk();
            $this->assertTokenOnly($response->getContent(), $page);
        }
    }

    public function test_coach_pages_use_tokens_only(): void
    {
        $coach = $this->userWithRole('coach');

        foreach (self::COACH_PAGES as $page) {
            $response = $this->actingAs($coach)->get($page);
            $response->assertOk();
            $this->assertTokenOnly($response->getContent(), $page);
        }
    }

    public function test_layout_ships_accessibility_foundations(): void
    {
        $html = $this->actingAs($this->userWithRole('super_admin'))->get('/admin/dashboard')->getContent();

        $this->assertStringContainsString('prefers-reduced-motion: reduce', $html);
        $this->assertStringContainsString(':focus-visible', $html);
        $this->assertStringContainsString('class="skip-link"', $html);
        $this->assertStringContainsString('id="main-content"', $html);
        $this->assertStringContainsString('dir="ltr"', $html);
        // The web dashboards own their identity (light, navy sidebar, indigo primary); they do not mirror the mobile gold theme.
        foreach (['--color-primary:', '--color-nav:', '--color-surface:', '--color-text:', '--color-danger:', '--color-success:',
            '--space-4:', '--radius-md:', '--shadow-md:', '--text-base:', '--z-sidebar:', '--duration-base:'] as $token) {
            $this->assertStringContainsString($token, $html, "token {$token} missing");
        }
        $this->assertStringNotContainsString('--color-gold', $html);
    }

    public function test_layout_ships_navigation_drawer_user_menu_and_logout_form(): void
    {
        $html = $this->actingAs($this->userWithRole('super_admin'))->get('/admin/users')->getContent();

        $this->assertStringContainsString('id="nav-toggle"', $html);
        $this->assertStringContainsString('aria-controls="sidebar"', $html);
        $this->assertStringContainsString('aria-current="page"', $html);
        $this->assertMatchesRegularExpression('#<form action="[^"]*/logout" method="POST">\s*<input type="hidden" name="_token"#', $html);
    }

    public function test_standalone_pages_share_the_token_block_without_hex_or_inline_styles(): void
    {
        foreach (['/login', '/forgot-password', '/reset-password/sample-token', '/account/delete', '/does-not-exist'] as $page) {
            $response = $this->get($page);
            $this->assertContains($response->getStatusCode(), [200, 404], $page);
            $this->assertTokenOnly($response->getContent(), $page);
        }
    }

    public function test_layout_switches_to_rtl_for_arabic(): void
    {
        app()->setLocale('ar');

        $html = $this->actingAs($this->userWithRole('coach'))->get('/coach/dashboard')->getContent();

        $this->assertStringContainsString('dir="rtl"', $html);
        $this->assertStringContainsString('lang="ar"', $html);
    }

    public function test_dashboard_css_uses_logical_properties_for_direction(): void
    {
        $html = $this->actingAs($this->userWithRole('coach'))->get('/coach/dashboard')->getContent();

        $this->assertDoesNotMatchRegularExpression('/\b(margin|padding)-(left|right)\s*:/', $html);
        $this->assertDoesNotMatchRegularExpression('/(?<![-\w])(left|right)\s*:\s*[\d-]/', $html);
    }

    public function test_pager_component_renders_dashboard_pagination_without_inline_styles(): void
    {
        $paginator = new LengthAwarePaginator(range(1, 5), 45, 5, 2, ['path' => '/admin/users']);

        $html = Blade::render('<x-pager :paginator="$paginator" />', ['paginator' => $paginator]);

        $this->assertStringContainsString('aria-current="page"', $html);
        $this->assertStringContainsString('rel="next"', $html);
        $this->assertStringNotContainsString('style=', $html);
    }
}
