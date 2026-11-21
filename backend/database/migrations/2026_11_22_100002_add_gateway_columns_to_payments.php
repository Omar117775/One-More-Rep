<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Paymob migration (plan section 4, item 3). ADDITIVE: nullable columns and new indexes only; no existing column,
 * constraint or row is touched here (constraint widening is the separate migration
 * 2026_11_22_100005_widen_checks_for_gateway_payments).
 *
 * Gateway rows never carry manual evidence (method vodafone/bank, payer, reference, reported amount); all those
 * columns are already nullable, so no nullability change is needed. `submitted_at` is set to the creation instant.
 *
 * - reference: our public unique payment reference, sent to Paymob as special_reference (echoed as merchant_order_id).
 * - idempotency_key: client-generated UUID, unique per user.
 * - gateway_transaction_id: unique when present (one Paymob transaction pays one payment).
 * - checkout_url: the Unified Checkout URL of a pending checkout, so an idempotent retry returns the same checkout.
 * - voucher_id/code/percent_bp: snapshot of the voucher discount. discount_id stays NULL for voucher payments.
 * - One pending checkout per user and purchase (platform plan, or plan + relationship).
 *
 * Plain columns, no constrained(): on SQLite that would rebuild the table and drop the existing partial uniques.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->string('reference', 40)->nullable();
            $table->string('gateway', 20)->nullable();
            $table->string('gateway_order_id', 64)->nullable();
            $table->string('gateway_intention_id', 64)->nullable();
            $table->string('gateway_transaction_id', 64)->nullable();
            $table->text('checkout_url')->nullable();
            $table->timestamp('checkout_expires_at')->nullable();
            $table->string('idempotency_key', 36)->nullable();
            $table->unsignedBigInteger('voucher_id')->nullable();
            $table->string('voucher_code', 32)->nullable();
            $table->unsignedInteger('voucher_percent_bp')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->string('failure_reason', 100)->nullable();
        });

        DB::statement('CREATE UNIQUE INDEX payments_reference_public_unique ON payments (reference) WHERE reference IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX payments_gateway_transaction_unique ON payments (gateway, gateway_transaction_id) WHERE gateway_transaction_id IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX payments_gateway_order_unique ON payments (gateway, gateway_order_id) WHERE gateway_order_id IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX payments_idempotency_unique ON payments (user_id, idempotency_key) WHERE idempotency_key IS NOT NULL');
        DB::statement("CREATE UNIQUE INDEX payments_one_pending_platform ON payments (user_id, plan_id) WHERE status = 'pending' AND relationship_id IS NULL");
        DB::statement("CREATE UNIQUE INDEX payments_one_pending_service ON payments (user_id, plan_id, relationship_id) WHERE status = 'pending' AND relationship_id IS NOT NULL");
        DB::statement("CREATE INDEX payments_pending_expiry_index ON payments (checkout_expires_at) WHERE status = 'pending'");
        DB::statement('CREATE INDEX payments_voucher_index ON payments (voucher_id) WHERE voucher_id IS NOT NULL');

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_voucher_id_foreign FOREIGN KEY (voucher_id) REFERENCES discount_vouchers (id) ON DELETE RESTRICT');
            DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_gateway_check CHECK (gateway IS NULL OR gateway IN ('paymob'))");
            DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_voucher_snapshot_check CHECK ((voucher_id IS NULL) = (voucher_code IS NULL) AND (voucher_id IS NULL) = (voucher_percent_bp IS NULL) AND (voucher_percent_bp IS NULL OR voucher_percent_bp BETWEEN 1500 AND 10000))');
            DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_coach_no_voucher_check CHECK (account_type = 'trainee' OR voucher_id IS NULL)");
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('payments', 'gateway') && DB::table('payments')->where(fn ($q) => $q->whereNotNull('gateway')->orWhereNotNull('reference'))->exists()) {
            throw new RuntimeException('Refusing to drop the payments gateway columns: gateway payments exist. This is financial history.');
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE payments DROP CONSTRAINT IF EXISTS payments_coach_no_voucher_check');
            DB::statement('ALTER TABLE payments DROP CONSTRAINT IF EXISTS payments_voucher_snapshot_check');
            DB::statement('ALTER TABLE payments DROP CONSTRAINT IF EXISTS payments_gateway_check');
            DB::statement('ALTER TABLE payments DROP CONSTRAINT IF EXISTS payments_voucher_id_foreign');
        }

        foreach (['payments_reference_public_unique', 'payments_gateway_transaction_unique', 'payments_gateway_order_unique', 'payments_idempotency_unique', 'payments_one_pending_platform', 'payments_one_pending_service', 'payments_pending_expiry_index', 'payments_voucher_index'] as $index) {
            DB::statement("DROP INDEX IF EXISTS {$index}");
        }

        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn(['reference', 'gateway', 'gateway_order_id', 'gateway_intention_id', 'gateway_transaction_id', 'checkout_url', 'checkout_expires_at', 'idempotency_key', 'voucher_id', 'voucher_code', 'voucher_percent_bp', 'paid_at', 'failure_reason']);
        });
    }
};
