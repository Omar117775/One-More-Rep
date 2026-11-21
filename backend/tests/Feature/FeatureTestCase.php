<?php

namespace Tests\Feature;

use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Tests\Support\TestDatabaseGuard;
use Tests\TestCase;

abstract class FeatureTestCase extends TestCase
{
    use RefreshDatabase;

    /**
     * Runs inside parent::setUp() before RefreshDatabase migrates or wipes anything.
     */
    protected function beforeRefreshingDatabase(): void
    {
        $default = Config::get('database.default');

        TestDatabaseGuard::assertSqliteMemory(Config::get("database.connections.{$default}"));
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        // The retired manual flows (Paymob migration) stay switchable so their legacy approve/redeem coverage keeps
        // running. Tests of the retirement itself turn the flags off (PaymobLegacyRetirementTest).
        config(['paymob.legacy_manual_payments' => true, 'paymob.legacy_code_issuance' => true]);
    }
}
