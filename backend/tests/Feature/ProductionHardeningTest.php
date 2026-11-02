<?php

namespace Tests\Feature;

use App\Http\Middleware\TrustHostsFromConfig;
use App\Models\User;
use App\Support\TrustedNetworks;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ProductionHardeningTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Route::middleware('web')->get('/_test/ip', fn (Request $r) => response($r->ip()));
        Route::middleware('api')->get('/api/_test/json', fn () => response()->json(['ok' => true]));
    }

    protected function tearDown(): void
    {
        TrustProxies::flushState();
        parent::tearDown();
    }

    public function test_forwarded_for_is_ignored_when_no_proxy_is_trusted(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.5'])
            ->get('/_test/ip', ['X-Forwarded-For' => '203.0.113.9'])
            ->assertSee('10.0.0.5');
    }

    public function test_forwarded_for_is_honoured_only_from_a_trusted_proxy(): void
    {
        TrustProxies::at(['10.0.0.5']);

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.5'])
            ->get('/_test/ip', ['X-Forwarded-For' => '203.0.113.9'])
            ->assertSee('203.0.113.9');

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.99'])
            ->get('/_test/ip', ['X-Forwarded-For' => '203.0.113.9'])
            ->assertSee('10.0.0.99');
    }

    public function test_trusted_network_parsing(): void
    {
        $this->assertNull(TrustedNetworks::proxies(''));
        $this->assertSame('*', TrustedNetworks::proxies(' * '));
        $this->assertSame(['10.0.0.1', '10.0.0.0/8'], TrustedNetworks::proxies('10.0.0.1, 10.0.0.0/8,'));
        $this->assertNull(TrustedNetworks::hosts(null));
        $this->assertSame(['^api\.example\.com$'], TrustedNetworks::hosts('api.example.com'));
    }

    public function test_baseline_headers_on_web_and_api(): void
    {
        foreach (['/_test/ip', '/api/_test/json'] as $url) {
            $this->get($url)
                ->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
                ->assertHeader('X-Frame-Options', 'DENY')
                ->assertHeader('Cross-Origin-Opener-Policy', 'same-origin')
                ->assertHeaderMissing('Strict-Transport-Security');
        }
    }

    public function test_hsts_only_for_secure_requests_in_production(): void
    {
        $this->get('https://localhost/_test/ip')->assertHeaderMissing('Strict-Transport-Security');

        $this->app['env'] = 'production';
        $this->get('http://localhost/_test/ip')->assertHeaderMissing('Strict-Transport-Security');
        $this->get('https://localhost/_test/ip')->assertHeader('Strict-Transport-Security');
    }

    public function test_csp_has_nonce_on_dashboard_pages_and_views_use_it(): void
    {
        $response = $this->get('/login');
        $csp = (string) $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
        $this->assertStringNotContainsString("'unsafe-inline'", $csp);
        preg_match("/'nonce-([^']+)'/", $csp, $m);
        $this->assertNotEmpty($m[1] ?? null);
        $response->assertSee('nonce="'.$m[1].'"', false);
    }

    public function test_csp_report_only_and_off_modes(): void
    {
        config(['security.csp_mode' => 'report-only']);
        $this->get('/login')->assertHeaderMissing('Content-Security-Policy')->assertHeader('Content-Security-Policy-Report-Only');

        config(['security.csp_mode' => 'off']);
        $this->get('/login')->assertHeaderMissing('Content-Security-Policy')->assertHeaderMissing('Content-Security-Policy-Report-Only');
    }

    public function test_api_has_no_csp_and_authenticated_json_is_no_store(): void
    {
        $this->getJson('/api/_test/json')->assertHeaderMissing('Content-Security-Policy')->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_production_check_fails_on_unsafe_config_without_leaking_values(): void
    {
        config(['app.debug' => true, 'activation_codes.pepper' => 'super-secret-pepper-value', 'app.url' => 'http://x.test']);

        $this->assertSame(1, Artisan::call('app:production-check'));
        $out = Artisan::output();
        $this->assertStringContainsString('[FAIL] APP_DEBUG is false', $out);
        $this->assertStringContainsString('[PASS] ACTIVATION_CODE_PEPPER is set', $out);
        $this->assertStringNotContainsString('super-secret-pepper-value', $out);
        $this->assertStringNotContainsString((string) config('app.key'), $out);
    }

    public function test_production_check_passes_with_safe_config(): void
    {
        config([
            'app.debug' => false, 'app.key' => 'base64:'.base64_encode(str_repeat('a', 32)), 'app.url' => 'https://api.example.com',
            'activation_codes.pepper' => 'pepper', 'subscriptions.enforce' => true, 'mail.default' => 'smtp',
            'queue.default' => 'database', 'session.secure' => true, 'session.http_only' => true,
            'sanctum.expiration' => 10080, 'logging.channels.single.level' => 'warning',
        ]);
        config(['security.trusted_proxies' => '10.0.0.1', 'security.trusted_hosts' => 'api.example.com', 'security.csp_mode' => 'enforce']);

        $code = Artisan::call('app:production-check');

        $this->assertSame(0, $code, Artisan::output());
        $this->assertStringNotContainsString('WARN', Artisan::output());
    }

    public function test_production_check_warns_on_wildcard_proxies_empty_hosts_and_non_enforced_csp(): void
    {
        config(['security.trusted_proxies' => '*', 'security.trusted_hosts' => '', 'security.csp_mode' => 'report-only']);

        Artisan::call('app:production-check');
        $out = Artisan::output();
        $this->assertStringContainsString('[FAIL] Trusted proxies configured as an explicit', $out);
        $this->assertStringContainsString('[WARN] TRUSTED_HOSTS configured', $out);
        $this->assertStringContainsString('[WARN] CSP mode is enforce', $out);
    }

    public function test_config_provided_proxy_list_reaches_the_http_kernel(): void
    {
        config(['security.trusted_proxies' => '10.0.0.5']);

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.5'])
            ->get('/_test/ip', ['X-Forwarded-For' => '203.0.113.9'])
            ->assertSee('203.0.113.9');
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.77'])
            ->get('/_test/ip', ['X-Forwarded-For' => '203.0.113.9'])
            ->assertSee('10.0.0.77');
    }

    public function test_wildcard_trusts_forwarded_for_from_any_direct_client(): void
    {
        config(['security.trusted_proxies' => '*']);

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.1'])
            ->get('/_test/ip', ['X-Forwarded-For' => '203.0.113.9'])
            ->assertSee('203.0.113.9');
    }

    private function loginBurst(): int
    {
        $limited = 0;
        for ($i = 0; $i < 22; $i++) {
            $status = $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.5'])
                ->postJson('/api/v1/auth/login', ['email' => "u{$i}@example.com", 'password' => 'x'], ['X-Forwarded-For' => "203.0.113.{$i}"])
                ->getStatusCode();
            $limited += $status === 429 ? 1 : 0;
        }

        return $limited;
    }

    public function test_per_ip_limiter_keys_on_forwarded_ip_only_via_trusted_proxy(): void
    {
        $this->assertGreaterThan(0, $this->loginBurst(), 'untrusted XFF must not evade the per-IP limit');
    }

    public function test_per_ip_limiter_follows_forwarded_ip_when_proxy_is_trusted(): void
    {
        config(['security.trusted_proxies' => '10.0.0.5']);

        $this->assertSame(0, $this->loginBurst(), 'each forwarded client has its own bucket');
    }

    public function test_hosts_come_from_config_and_empty_means_unrestricted(): void
    {
        $mw = new TrustHostsFromConfig($this->app);
        $this->assertSame([], $mw->hosts());

        config(['security.trusted_hosts' => 'api.example.com, app.example.com']);
        $this->assertSame(['^api\.example\.com$', '^app\.example\.com$'], $mw->hosts());
    }

    public function test_hsts_subdomains_and_csp_report_uri_are_configurable(): void
    {
        $this->app['env'] = 'production';
        $this->get('https://localhost/_test/ip')->assertHeader('Strict-Transport-Security', 'max-age=31536000');

        config(['security.hsts_include_subdomains' => true, 'security.csp_report_uri' => '/csp-report']);
        $r = $this->get('https://localhost/login');
        $r->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        $this->assertStringContainsString('report-uri /csp-report', (string) $r->headers->get('Content-Security-Policy'));
    }

    public function test_web_responses_are_no_store_only_when_authenticated(): void
    {
        $this->assertStringNotContainsString('no-store', (string) $this->get('/_test/ip')->headers->get('Cache-Control'));

        $this->actingAs(User::factory()->make(['id' => 1]))
            ->get('/_test/ip')->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_every_api_response_is_no_store_and_error_pages_render_with_nonce(): void
    {
        $this->postJson('/api/v1/auth/login', ['email' => 'a@b.test', 'password' => 'x'])->assertHeader('Cache-Control', 'no-store, private');

        $response = $this->get('/definitely-missing');
        $response->assertNotFound();
        $csp = (string) $response->headers->get('Content-Security-Policy');
        preg_match("/'nonce-([^']+)'/", $csp, $m);
        $response->assertSee('nonce="'.($m[1] ?? 'x').'"', false);
    }

    public function test_no_log_call_references_sensitive_request_data(): void
    {
        $offenders = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path())) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            foreach (file($file->getPathname()) as $i => $line) {
                if (preg_match('/(Log::|logger\().*(request\(\)|\$request|->all\(\)|bearerToken|Authorization|password|evidence_path|activation_code|\$code\b)/i', $line)) {
                    $offenders[] = $file->getFilename().':'.($i + 1);
                }
            }
        }

        $this->assertSame([], $offenders, 'Log calls referencing sensitive request data');
    }
}
