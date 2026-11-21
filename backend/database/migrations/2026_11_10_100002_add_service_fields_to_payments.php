<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Paid per-coach service plans (owner default D-5): a payment may target one coach relationship and
 * service. NEEDS OWNER APPROVAL BEFORE RUNNING: this swaps a unique index on a financial table.
 *
 * Index swap, add-new-then-drop-old inside one migration (a transaction on PostgreSQL), so there is
 * never a moment without duplicate protection:
 *   old: payments_one_open_per_user_plan  UNIQUE (user_id, plan_id) WHERE status = 'submitted'
 *   new: payments_one_open_platform       UNIQUE (user_id, plan_id) WHERE status = 'submitted' AND relationship_id IS NULL
 *        payments_one_open_service        UNIQUE (user_id, plan_id, relationship_id) WHERE status = 'submitted' AND relationship_id IS NOT NULL
 * Every existing payment has relationship_id NULL, so the platform index covers exactly the rows the old
 * one did and cannot fail on existing data. No data is changed.
 *
 * relationship_id and service are set together or not at all (PostgreSQL CHECK, NULL-safe). That they
 * agree with the plan and that the relationship belongs to the payer is enforced by PaymentService.
 */
return new class extends Migration
{
    private const OLD_INDEX = 'payments_one_open_per_user_plan';

    private const PLATFORM_INDEX = 'payments_one_open_platform';

    private const SERVICE_INDEX = 'payments_one_open_service';

    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            // Plain column: on SQLite a constrained column would rebuild the table and drop the partial uniques.
            $table->unsignedBigInteger('relationship_id')->nullable()->after('plan_id');
            $table->string('service', 16)->nullable()->after('relationship_id');
        });

        // Add the new indexes first, then drop the old one.
        DB::statement('CREATE UNIQUE INDEX '.self::PLATFORM_INDEX." ON payments (user_id, plan_id) WHERE status = 'submitted' AND relationship_id IS NULL");
        DB::statement('CREATE UNIQUE INDEX '.self::SERVICE_INDEX." ON payments (user_id, plan_id, relationship_id) WHERE status = 'submitted' AND relationship_id IS NOT NULL");
        DB::statement('DROP INDEX IF EXISTS '.self::OLD_INDEX);

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_relationship_id_foreign FOREIGN KEY (relationship_id) REFERENCES coach_trainee_relationships (id) ON DELETE RESTRICT');
            DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_service_check CHECK (service IS NULL OR (service IN ('workout', 'nutrition') AND account_type = 'trainee'))");
            DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_relationship_service_pair_check CHECK ((relationship_id IS NULL) = (service IS NULL))');
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('payments', 'relationship_id') && DB::table('payments')->whereNotNull('relationship_id')->exists()) {
            throw new RuntimeException('Refusing to drop payments.relationship_id/service: service payments exist. This is financial history; export and handle deliberately (owner action) first.');
        }

        // Restore the old unique first (safe: no service payments exist), then drop the new ones.
        DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS '.self::OLD_INDEX." ON payments (user_id, plan_id) WHERE status = 'submitted'");
        DB::statement('DROP INDEX IF EXISTS '.self::PLATFORM_INDEX);
        DB::statement('DROP INDEX IF EXISTS '.self::SERVICE_INDEX);

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE payments DROP CONSTRAINT IF EXISTS payments_service_check');
            DB::statement('ALTER TABLE payments DROP CONSTRAINT IF EXISTS payments_relationship_service_pair_check');
            DB::statement('ALTER TABLE payments DROP CONSTRAINT IF EXISTS payments_relationship_id_foreign');
        }

        if (Schema::hasColumn('payments', 'relationship_id')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->dropColumn(['relationship_id', 'service']);
            });
        }
    }
};
