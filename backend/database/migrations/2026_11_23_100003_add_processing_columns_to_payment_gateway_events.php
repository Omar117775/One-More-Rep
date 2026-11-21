<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Retry / reconciliation state and rejected-callback de-duplication for payment_gateway_events. ADDITIVE columns
 * (docs/database/MIGRATION_CONVENTIONS.md: CHECK added NOT VALID then validated; index built CONCURRENTLY on
 * PostgreSQL; therefore no wrapping transaction and re-runnable).
 *
 *  - processing_status: received | processed | retry | failed | ignored. Default 'processed': every row written before
 *    this migration was handled inline. New code sets it explicitly.
 *  - attempts / next_attempt_at / last_error: retry bookkeeping (last_error is a bounded class name, never a message).
 *  - dedupe_key / occurrences: a verified-but-rejected (or bad-signature) callback is stored once per
 *    (signed transaction id, outcome) or (ip hash, minute); repeats only increment `occurrences` (PM-04).
 */
return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        if (! Schema::hasColumn('payment_gateway_events', 'processing_status')) {
            Schema::table('payment_gateway_events', function (Blueprint $table) {
                $table->string('processing_status', 10)->default('processed');
                $table->unsignedSmallInteger('attempts')->default(0);
                $table->timestamp('next_attempt_at')->nullable();
                $table->string('last_error', 200)->nullable();
                $table->string('dedupe_key', 64)->nullable();
                $table->unsignedInteger('occurrences')->default(1);
            });
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE payment_gateway_events DROP CONSTRAINT IF EXISTS payment_gateway_events_processing_check');
            DB::statement("ALTER TABLE payment_gateway_events ADD CONSTRAINT payment_gateway_events_processing_check CHECK (processing_status IN ('received', 'processed', 'retry', 'failed', 'ignored') AND attempts >= 0 AND occurrences >= 1) NOT VALID");
            DB::statement('ALTER TABLE payment_gateway_events VALIDATE CONSTRAINT payment_gateway_events_processing_check');
            $this->createIndexConcurrently('payment_gateway_events_dedupe_unique', 'CREATE UNIQUE INDEX CONCURRENTLY IF NOT EXISTS payment_gateway_events_dedupe_unique ON payment_gateway_events (dedupe_key) WHERE dedupe_key IS NOT NULL');
            $this->createIndexConcurrently('payment_gateway_events_retry_index', "CREATE INDEX CONCURRENTLY IF NOT EXISTS payment_gateway_events_retry_index ON payment_gateway_events (next_attempt_at) WHERE processing_status = 'retry'");

            return;
        }

        DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS payment_gateway_events_dedupe_unique ON payment_gateway_events (dedupe_key) WHERE dedupe_key IS NOT NULL');
        DB::statement("CREATE INDEX IF NOT EXISTS payment_gateway_events_retry_index ON payment_gateway_events (next_attempt_at) WHERE processing_status = 'retry'");
    }

    /**
     * A failed CREATE INDEX CONCURRENTLY leaves an INVALID index under the same name, which a re-run with
     * IF NOT EXISTS would silently keep (the dedupe uniqueness would then be unenforced). Drop an invalid
     * leftover first, build, and verify the index is valid afterwards (database review M-1).
     */
    private function createIndexConcurrently(string $name, string $createSql): void
    {
        $isInvalid = fn (): bool => (bool) DB::selectOne(
            'SELECT 1 AS x FROM pg_index i JOIN pg_class c ON c.oid = i.indexrelid WHERE c.relname = ? AND NOT i.indisvalid',
            [$name],
        );

        if ($isInvalid()) {
            DB::statement("DROP INDEX CONCURRENTLY IF EXISTS {$name}");
        }

        DB::statement($createSql);

        $exists = DB::selectOne('SELECT i.indisvalid AS valid FROM pg_index i JOIN pg_class c ON c.oid = i.indexrelid WHERE c.relname = ?', [$name]);
        if ($exists === null || ! $exists->valid) {
            throw new RuntimeException("Index {$name} is missing or invalid after a concurrent build; re-run the migration.");
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('payment_gateway_events', 'processing_status') && DB::table('payment_gateway_events')->whereIn('processing_status', ['retry', 'failed'])->exists()) {
            throw new RuntimeException('Refusing to drop the processing columns: unresolved gateway events exist.');
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE payment_gateway_events DROP CONSTRAINT IF EXISTS payment_gateway_events_processing_check');
        }

        DB::statement('DROP INDEX IF EXISTS payment_gateway_events_dedupe_unique');
        DB::statement('DROP INDEX IF EXISTS payment_gateway_events_retry_index');

        Schema::table('payment_gateway_events', function (Blueprint $table) {
            $table->dropColumn(['processing_status', 'attempts', 'next_attempt_at', 'last_error', 'dedupe_key', 'occurrences']);
        });
    }
};
