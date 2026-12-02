<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use Illuminate\Cache\RateLimiter;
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

    /** Neon must be able to sleep: the 10-minute probe may not wake the database when the cache store is not the database. */
    public function test_health_runs_zero_queries_with_the_file_and_array_cache_stores_and_the_body_is_unchanged(): void
    {
        $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'omr_health_'.uniqid();

        foreach (['file', 'array'] as $store) {
            config(['cache.default' => $store, 'cache.stores.file.path' => $dir]);
            app('cache')->forgetDriver($store);
            // The throttle limiter binds to the default cache store when it is first resolved: rebuild it (and its
            // named limiters, registered by the app service provider) for the store under test.
            app()->forgetInstance(RateLimiter::class);
            \Illuminate\Support\Facades\RateLimiter::clearResolvedInstance(RateLimiter::class);
            app()->getProvider(AppServiceProvider::class)->boot();

            $queries = [];
            DB::listen(function ($query) use (&$queries) {
                $queries[] = $query->sql;
            });

            $this->getJson('/api/v1/health')
                ->assertOk()
                ->assertExactJson(['status' => 'ok', 'service' => 'one-more-rep', 'api' => 'v1']);

            $this->assertSame([], $queries, "health queried the database with the {$store} cache store");
        }
    }

    public function test_health_exposes_no_server_internals(): void
    {
        $body = $this->getJson('/api/v1/health')->getContent();

        foreach (['php', 'laravel', 'version', 'database', 'env', 'debug', 'host'] as $needle) {
            $this->assertStringNotContainsStringIgnoringCase($needle, $body);
        }
    }
}
