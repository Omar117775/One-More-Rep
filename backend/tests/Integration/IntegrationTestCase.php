<?php

namespace Tests\Integration;

use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Tests\Support\TestDatabaseGuard;
use Tests\TestCase;

abstract class IntegrationTestCase extends TestCase
{
    use RefreshDatabase;

    /**
     * Runs inside parent::setUp() before RefreshDatabase runs migrate:fresh, so a
     * misconfigured connection is rejected before any table is dropped.
     */
    protected function beforeRefreshingDatabase(): void
    {
        $default = Config::get('database.default');

        TestDatabaseGuard::assertPostgresTestDatabase(Config::get("database.connections.{$default}"));
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        // Same as FeatureTestCase: the retired manual flows stay switchable so these tests keep covering the legacy
        // approve, redeem and history paths (the retirement itself is tested in LegacyRetirementTest).
        config(['payments.legacy_manual_payments' => true, 'payments.legacy_code_issuance' => true]);
    }
}
