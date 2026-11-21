<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Paymob migration (plan section 4, item 6). ADDITIVE nullable snapshot columns on receipts (legacy rows stay NULL):
 * payment_method (card | wallet | fully_discounted), gateway_reference (Paymob transaction id) and paid_at.
 * The legacy `method` column (vodafone_cash | bank_transfer, with its CHECK) is left untouched and stays NULL on
 * gateway receipts. Receipts are immutable on PostgreSQL (trigger); adding a nullable column does not fire it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('receipts', function (Blueprint $table) {
            $table->string('payment_method', 20)->nullable();
            $table->string('gateway_reference', 64)->nullable();
            $table->timestamp('paid_at')->nullable();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE receipts ADD CONSTRAINT receipts_payment_method_check CHECK (payment_method IS NULL OR payment_method IN ('card', 'wallet', 'fully_discounted'))");
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('receipts', 'payment_method') && DB::table('receipts')->whereNotNull('payment_method')->exists()) {
            throw new RuntimeException('Refusing to drop receipts.payment_method: gateway receipts exist. This is financial history.');
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE receipts DROP CONSTRAINT IF EXISTS receipts_payment_method_check');
        }

        Schema::table('receipts', function (Blueprint $table) {
            $table->dropColumn(['payment_method', 'gateway_reference', 'paid_at']);
        });
    }
};
