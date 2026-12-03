<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Lets the mock test gateway write payments on PostgreSQL.
 *
 * The gateway CHECKs were created for Paymob only, so every mock checkout failed with a CHECK violation on PostgreSQL
 * (SQLite has none of these CHECKs, which is why the test suite never saw it). Strictly WIDER: 'paymob' stays allowed
 * for history, 'mock' is added. No data changes. PostgreSQL only.
 *
 * Whether the mock gateway may run at all is still decided by PAYMENTS_GATEWAY and app:production-check, not here.
 */
return new class extends Migration
{
    /** constraint name => [table, new expression, old expression] */
    private const CHECKS = [
        'payments_gateway_check' => ['payments', "gateway IS NULL OR gateway IN ('paymob', 'mock')", "gateway IS NULL OR gateway IN ('paymob')"],
        'payment_gateway_events_gateway_check' => ['payment_gateway_events', "gateway IN ('paymob', 'mock')", "gateway IN ('paymob')"],
        'payment_refunds_gateway_check' => ['payment_refunds', "gateway IN ('paymob', 'mock')", "gateway IN ('paymob')"],
    ];

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach (self::CHECKS as $name => [$table, $new]) {
            DB::statement("ALTER TABLE {$table} DROP CONSTRAINT IF EXISTS {$name}");
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$new})");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach (self::CHECKS as [$table]) {
            if (DB::table($table)->where('gateway', 'mock')->exists()) {
                throw new RuntimeException("Refusing to narrow {$table}: mock gateway rows exist. This is payment history.");
            }
        }

        foreach (self::CHECKS as $name => [$table, , $old]) {
            DB::statement("ALTER TABLE {$table} DROP CONSTRAINT IF EXISTS {$name}");
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$old})");
        }
    }
};
