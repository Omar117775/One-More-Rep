<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Refund summary on payments. ADDITIVE: two NOT NULL columns with constant defaults (metadata-only in PostgreSQL 11+,
 * no table rewrite). Follows docs/database/MIGRATION_CONVENTIONS.md: the CHECKs are added NOT VALID (brief lock, no
 * scan) and validated afterwards (SHARE UPDATE EXCLUSIVE, reads and writes continue). The migration therefore runs
 * outside a transaction and is re-runnable (guards + DROP CONSTRAINT IF EXISTS).
 *
 *  - refunded_minor: sum of SUCCEEDED refunds (only a verified provider callback raises it); 0..final_minor.
 *  - refund_status: none | partial | full, derived from refunded_minor by the service.
 */
return new class extends Migration
{
    public $withinTransaction = false;

    private const CHECKS = [
        'payments_refunded_range_check' => 'refunded_minor >= 0 AND refunded_minor <= final_minor',
        'payments_refund_status_check' => "refund_status IN ('none', 'partial', 'full') AND (refund_status = 'none') = (refunded_minor = 0) AND (refund_status = 'full') = (refunded_minor = final_minor AND final_minor > 0)",
    ];

    public function up(): void
    {
        if (! Schema::hasColumn('payments', 'refunded_minor')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->unsignedBigInteger('refunded_minor')->default(0);
            });
        }

        if (! Schema::hasColumn('payments', 'refund_status')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->string('refund_status', 10)->default('none');
            });
        }

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach (self::CHECKS as $name => $expression) {
            DB::statement("ALTER TABLE payments DROP CONSTRAINT IF EXISTS {$name}");
            DB::statement("ALTER TABLE payments ADD CONSTRAINT {$name} CHECK ({$expression}) NOT VALID");
            DB::statement("ALTER TABLE payments VALIDATE CONSTRAINT {$name}");
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('payments', 'refunded_minor') && DB::table('payments')->where('refunded_minor', '>', 0)->exists()) {
            throw new RuntimeException('Refusing to drop the refund columns: refunded payments exist. This is financial history.');
        }

        if (DB::getDriverName() === 'pgsql') {
            foreach (array_keys(self::CHECKS) as $name) {
                DB::statement("ALTER TABLE payments DROP CONSTRAINT IF EXISTS {$name}");
            }
        }

        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn(['refunded_minor', 'refund_status']);
        });
    }
};
