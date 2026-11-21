<?php

namespace Tests\Feature;

/**
 * Regression P3-01 (QA-20261118-0215): the API answered every browser origin with
 * Access-Control-Allow-Origin: *. Origins are now an explicit allow-list.
 */
class CorsConfigurationTest extends FeatureTestCase
{
    private function preflight(string $origin)
    {
        return $this->call('OPTIONS', '/api/v1/auth/login', [], [], [], [
            'HTTP_ORIGIN' => $origin,
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
            'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'content-type,authorization',
        ]);
    }

    public function test_config_has_no_wildcard_origin_methods_or_headers(): void
    {
        $this->assertNotContains('*', config('cors.allowed_origins'));
        $this->assertNotContains('*', config('cors.allowed_methods'));
        $this->assertNotContains('*', config('cors.allowed_headers'));
        $this->assertFalse(config('cors.supports_credentials'));
    }

    public function test_unknown_origin_gets_no_allow_origin_header(): void
    {
        $response = $this->preflight('https://evil.example');
        $this->assertNull($response->headers->get('Access-Control-Allow-Origin'));

        $get = $this->withHeaders(['Origin' => 'https://evil.example', 'Accept' => 'application/json'])->get('/api/v1/health');
        $get->assertOk(); // CORS is not authorization: the server still answers, browsers cannot read it.
        $this->assertNull($get->headers->get('Access-Control-Allow-Origin'));
    }

    public function test_configured_origin_is_allowed_exactly_and_others_are_not(): void
    {
        config(['cors.allowed_origins' => ['https://staging.example.com'], 'cors.allowed_origins_patterns' => []]);

        $ok = $this->preflight('https://staging.example.com');
        $this->assertSame('https://staging.example.com', $ok->headers->get('Access-Control-Allow-Origin'));
        $this->assertStringContainsStringIgnoringCase('authorization', (string) $ok->headers->get('Access-Control-Allow-Headers'));

        // With a single allowed origin the header is that fixed origin; browsers block any other requesting origin.
        foreach (['https://staging.example.com.evil.example', 'http://staging.example.com', 'https://evil.example'] as $foreign) {
            $allow = $this->preflight($foreign)->headers->get('Access-Control-Allow-Origin');
            $this->assertNotSame($foreign, $allow, "{$foreign} must not be echoed");
            $this->assertNotSame('*', $allow);
        }
    }

    public function test_local_and_testing_allow_localhost_only(): void
    {
        $this->assertSame('http://localhost:5173', $this->preflight('http://localhost:5173')->headers->get('Access-Control-Allow-Origin'));
        $this->assertSame('http://127.0.0.1:8080', $this->preflight('http://127.0.0.1:8080')->headers->get('Access-Control-Allow-Origin'));
        $this->assertNull($this->preflight('http://localhost.evil.example')->headers->get('Access-Control-Allow-Origin'));
    }

    public function test_production_defaults_allow_no_cross_origin_browser(): void
    {
        // Simulate the production config file evaluation: no env list, non-local env.
        $cfg = (function () {
            $saved = [$_SERVER['APP_ENV'] ?? null, $_ENV['APP_ENV'] ?? null, getenv('APP_ENV')];
            foreach (['CORS_ALLOWED_ORIGINS'] as $k) {
                unset($_SERVER[$k], $_ENV[$k]);
                putenv($k);
            }
            $_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = 'production';
            putenv('APP_ENV=production');
            try {
                return require base_path('config/cors.php');
            } finally {
                [$_SERVER['APP_ENV'], $_ENV['APP_ENV']] = [$saved[0], $saved[1]];
                putenv('APP_ENV='.($saved[2] === false ? 'testing' : $saved[2]));
            }
        })();
        $this->assertSame([], $cfg['allowed_origins']);
        $this->assertSame([], $cfg['allowed_origins_patterns']);
    }

    public function test_mobile_style_request_without_origin_is_unaffected(): void
    {
        $this->getJson('/api/v1/health')->assertOk();
        $this->postJson('/api/v1/auth/login', ['email' => 'nobody@example.com', 'password' => 'x', 'device_name' => 'android'])->assertStatus(422);
    }
}
