<?php

namespace Tests\Feature;

use App\Http\Middleware\TrustHostsFromConfig;
use App\Models\User;
use App\Support\TrustedNetworks;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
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
        Request::setTrustedHosts([]);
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

    public function test_private_subnets_trust_uses_the_ip_appended_by_the_platform_proxy(): void
    {
        // Hosted staging: TRUSTED_PROXIES=PRIVATE_SUBNETS. A client-forged leftmost X-Forwarded-For entry must
        // never become the client IP (it would bypass every per-IP rate limiter). Security review 2026-11-23.
        config(['security.trusted_proxies' => 'PRIVATE_SUBNETS']);
        foreach (['198.51.100.66', '198.51.100.67'] as $forged) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.5'])
                ->get('/_test/ip', ['X-Forwarded-For' => $forged.', 203.0.113.9'])
                ->assertSeeText('203.0.113.9');
        }
    }

    public function test_forwarded_host_is_never_trusted_even_from_a_trusted_proxy(): void
    {
        config(['security.trusted_proxies' => 'PRIVATE_SUBNETS']);
        Route::middleware('web')->get('/_test/host', fn (Request $r) => response($r->getHost()));
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.5'])
            ->get('http://localhost/_test/host', ['X-Forwarded-Host' => 'evil.example'])
            ->assertSeeText('localhost')
            ->assertDontSeeText('evil.example');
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
            'queue.default' => 'database', 'cache.default' => 'database', 'session.secure' => true, 'session.http_only' => true,
            'sanctum.expiration' => 10080, 'logging.channels.single.level' => 'warning',
            'session.driver' => 'database', 'hashing.bcrypt.rounds' => 12,
            'cors.allowed_origins' => [], 'cors.allowed_origins_patterns' => [], 'uploads.enabled' => false,
        ]);
        config(['security.trusted_proxies' => '10.0.0.1', 'security.trusted_hosts' => 'api.example.com', 'security.csp_mode' => 'enforce']);

        $code = Artisan::call('app:production-check');

        $this->assertSame(0, $code, Artisan::output());
        $this->assertStringNotContainsString('WARN', Artisan::output());
    }

    /** Regression P3-01 (QA-20261118-0215): a wildcard CORS origin must fail the production check. */
    public function test_production_check_fails_on_wildcard_cors_origin(): void
    {
        foreach ([
            ['cors.allowed_origins' => ['*'], 'cors.allowed_origins_patterns' => []],
            ['cors.allowed_origins' => [], 'cors.allowed_origins_patterns' => ['#.*#']],
        ] as $unsafe) {
            config($unsafe);
            Artisan::call('app:production-check');
            $this->assertMatchesRegularExpression('/FAIL.*CORS does not allow every origin/i', Artisan::output());
        }
    }

    public function test_production_check_fails_when_bcrypt_rounds_differ_from_the_dummy_hash_cost(): void
    {
        config(['hashing.bcrypt.rounds' => 10]);
        Artisan::call('app:production-check');
        $this->assertStringContainsString('[FAIL] BCRYPT_ROUNDS matches the constant dummy hash cost', Artisan::output());

        config(['hashing.bcrypt.rounds' => 12]);
        Artisan::call('app:production-check');
        $this->assertStringContainsString('[PASS] BCRYPT_ROUNDS matches the constant dummy hash cost', Artisan::output());
    }

    /** PM-12: the retired manual flows must be closed in production. */
    public function test_production_check_fails_when_a_legacy_payment_flag_is_enabled(): void
    {
        foreach (['payments.legacy_manual_payments' => 'LEGACY_MANUAL_PAYMENTS_ENABLED', 'payments.legacy_code_issuance' => 'LEGACY_CODE_ISSUANCE_ENABLED'] as $key => $label) {
            config([$key => false]);
            Artisan::call('app:production-check');
            $this->assertStringContainsString("[PASS] {$label} is false", Artisan::output());

            config([$key => true]);
            $this->assertSame(1, Artisan::call('app:production-check'));
            $this->assertStringContainsString("[FAIL] {$label} is false", Artisan::output());
            config([$key => false]);
        }
    }

    public function test_production_check_requires_the_payment_scheduler_commands(): void
    {
        Artisan::call('app:production-check');
        $this->assertStringContainsString('[PASS] Payment scheduler command registered', Artisan::output());
    }

    public function test_production_check_warns_when_the_session_driver_is_not_database(): void
    {
        config(['session.driver' => 'file']);
        Artisan::call('app:production-check');
        $this->assertStringContainsString('[WARN] Session driver is database', Artisan::output());
    }

    /** PM-10: rate limits and voucher counters need a cache every instance sees. */
    public function test_production_check_fails_when_the_cache_store_is_not_shared(): void
    {
        $this->app['env'] = 'production';

        foreach (['array', 'null', 'file'] as $store) {
            config(['cache.default' => $store]);
            $this->assertSame(1, Artisan::call('app:production-check'));
            $this->assertStringContainsString('[FAIL] Cache store is shared', Artisan::output(), $store);
        }

        config(['cache.default' => 'redis']);
        Artisan::call('app:production-check');
        $this->assertStringContainsString('[PASS] Cache store is shared', Artisan::output());
    }

    /** The staging/test instance keeps its file cache on purpose (the database must be able to sleep): a warning, not a failure. */
    public function test_production_check_only_warns_about_the_file_cache_outside_production(): void
    {
        $this->app['env'] = 'staging';

        config(['cache.default' => 'file']);
        Artisan::call('app:production-check');
        $this->assertStringContainsString('[WARN] Cache store is shared', Artisan::output());

        foreach (['array', 'null'] as $store) {
            config(['cache.default' => $store]);
            Artisan::call('app:production-check');
            $this->assertStringContainsString('[FAIL] Cache store is shared', Artisan::output(), $store);
        }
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

    public function test_health_check_answers_a_platform_probe_whose_host_is_outside_the_allow_list(): void
    {
        // A platform health checker calls the container by its internal address (Host `localhost:10000` or an internal
        // host:port), never the public host in TRUSTED_HOSTS. Laravel's TrustProxies resolves the Host on every request,
        // so without the exemption the health check got 400 and the first deploy could never go live.
        $this->forceTrustedHostsCheck();
        config(['security.trusted_hosts' => 'api.example.com']);

        foreach (['http://localhost:10000', 'http://10.214.3.7:10000', 'https://api.example.com'] as $origin) {
            $this->getJson($origin.TrustHostsFromConfig::HEALTH_PATH)
                ->assertOk()
                ->assertExactJson(['status' => 'ok', 'service' => 'one-more-rep', 'api' => 'v1']);
        }
        $this->call('HEAD', 'http://localhost:10000'.TrustHostsFromConfig::HEALTH_PATH)->assertOk();
    }

    public function test_every_other_request_keeps_the_strict_host_allow_list(): void
    {
        $this->forceTrustedHostsCheck();
        config(['security.trusted_hosts' => 'api.example.com']);

        $this->getJson('https://api.example.com/api/_test/json')->assertOk();
        foreach (['http://localhost:10000/api/_test/json', 'https://evil.example/api/_test/json', 'https://evil.example/login'] as $url) {
            $this->get($url)->assertStatus(400);
        }
        // Only the real GET/HEAD verb on the exact path is exempt: a method override or a near-miss path is not.
        $this->post('http://localhost:10000'.TrustHostsFromConfig::HEALTH_PATH, ['_method' => 'GET'])->assertStatus(400);
        $this->post('http://localhost:10000'.TrustHostsFromConfig::HEALTH_PATH, [], ['X-HTTP-Method-Override' => 'GET'])->assertStatus(400);
        // Sent straight to the kernel: the test client's URL helper would trim the trailing slash.
        foreach (['/api/v1/health/x', '/api/v1/health/', '/api/v1/%68ealth', '/API/v1/health', '//api/v1/health'] as $nearMiss) {
            $response = $this->app->make(HttpKernel::class)->handle(Request::create('http://localhost:10000'.$nearMiss));
            $this->assertSame(400, $response->getStatusCode(), $nearMiss);
        }
        // The exemption does not leak into the next request handled by the same process.
        $this->getJson('http://localhost:10000'.TrustHostsFromConfig::HEALTH_PATH)->assertOk();
        $this->getJson('https://evil.example/api/_test/json')->assertStatus(400);
    }

    public function test_health_route_keeps_its_minimal_middleware_because_it_skips_the_host_list(): void
    {
        // TrustHostsFromConfig exempts this exact path from TRUSTED_HOSTS, so whatever runs here runs for any Host.
        // Adding middleware or a handler that builds URLs, reads input or authenticates needs a review of the exemption.
        $route = app('router')->getRoutes()->match(Request::create(TrustHostsFromConfig::HEALTH_PATH, 'GET'));

        $this->assertSame(['api', 'throttle:api'], $route->gatherMiddleware());
        $this->assertSame(['GET', 'HEAD'], $route->methods());
    }

    /** TrustHosts skips itself under unit tests; force it on (Request::setTrustedHosts is reset in tearDown). */
    private function forceTrustedHostsCheck(): void
    {
        $this->app->bind(TrustHostsFromConfig::class, fn ($app) => new class($app) extends TrustHostsFromConfig
        {
            protected function shouldSpecifyTrustedHosts()
            {
                return true;
            }
        });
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

    public function test_production_check_fails_on_the_mock_payment_gateway_in_production_and_only_warns_elsewhere(): void
    {
        config(['payments.gateway' => 'none']);
        Artisan::call('app:production-check');
        $this->assertStringContainsString('[PASS] PAYMENTS_GATEWAY is not mock', Artisan::output());

        config(['payments.gateway' => 'mock']);

        $this->app['env'] = 'production';
        $this->assertSame(1, Artisan::call('app:production-check'));
        $this->assertStringContainsString('[FAIL] PAYMENTS_GATEWAY is not mock', Artisan::output());

        $this->app['env'] = 'staging';
        Artisan::call('app:production-check');
        $this->assertStringContainsString('[WARN] PAYMENTS_GATEWAY is not mock', Artisan::output());
    }

    public function test_production_check_requires_tls_for_a_remote_postgres_host(): void
    {
        config(['database.default' => 'pgsql', 'database.connections.pgsql.host' => 'ep-xxxx-pooler.eu-central-1.aws.neon.tech', 'database.connections.pgsql.sslmode' => 'prefer']);
        $this->assertSame(1, Artisan::call('app:production-check'));
        $this->assertStringContainsString('[FAIL] DB_SSLMODE is require', Artisan::output());

        foreach (['require', 'verify-full'] as $mode) {
            config(['database.connections.pgsql.sslmode' => $mode]);
            Artisan::call('app:production-check');
            $this->assertStringContainsString('[PASS] DB_SSLMODE is require', Artisan::output());
        }

        // A local host (or a non-PostgreSQL connection) needs no TLS.
        config(['database.connections.pgsql.host' => '127.0.0.1', 'database.connections.pgsql.sslmode' => 'prefer']);
        Artisan::call('app:production-check');
        $this->assertStringContainsString('[PASS] DB_SSLMODE is require', Artisan::output());
    }

    public function test_production_check_warns_when_uploads_are_enabled_because_the_disk_must_be_persistent(): void
    {
        config(['uploads.enabled' => true]);
        Artisan::call('app:production-check');
        $this->assertStringContainsString('[WARN] UPLOADS_ENABLED=true needs a persistent disk', Artisan::output());

        config(['uploads.enabled' => false]);
        Artisan::call('app:production-check');
        $this->assertStringContainsString('[PASS] UPLOADS_ENABLED=true needs a persistent disk', Artisan::output());
    }
}
