<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;

/** GET /api/v1/health: the mobile connectivity probe (public, fixed body, no database work). */
class HealthEndpointTest extends FeatureTestCase
{
    public function test_health_is_public_and_returns_the_fixed_marker_body(): void
    {
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertExactJson(['status' => 'ok', 'service' => 'one-more-rep', 'api' => 'v1'])
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_health_runs_no_database_queries(): void
    {
        $queries = 0;
        DB::listen(function () use (&$queries) {
            $queries++;
        });

        $this->getJson('/api/v1/health')->assertOk();

        $this->assertSame(0, $queries);
    }

    public function test_health_exposes_no_server_internals(): void
    {
        $body = $this->getJson('/api/v1/health')->getContent();

        foreach (['php', 'laravel', 'version', 'database', 'env', 'debug', 'host'] as $needle) {
            $this->assertStringNotContainsStringIgnoringCase($needle, $body);
        }
    }
}
