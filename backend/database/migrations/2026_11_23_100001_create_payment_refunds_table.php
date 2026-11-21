<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Refunds and voids of gateway payments (docs/architecture/PAYMENTS.md, "Refunds and voids"). NEW table only.
 *
 * A row is created `requested` under the payment row lock (the service keeps SUM(requested+pending+succeeded)
 * <= payments.final_minor there), becomes `pending` when the provider accepted the request and `succeeded` ONLY on a
 * verified provider callback. provider_response is a summary (status, ids, flags): never secrets or personal data.
 * idempotency_key makes a repeated admin request a replay. The provider refund transaction id is unique per gateway.
 * The table is new, so its CHECKs are created with it (PostgreSQL only; SQLite has no ALTER ... ADD CONSTRAINT).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_refunds', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('payment_id');
            $table->unsignedBigInteger('amount_minor');
            $table->string('currency', 3);
            $table->string('kind', 10);
            $table->string('status', 12);
            $table->string('gateway', 20);
            $table->string('gateway_refund_transaction_id', 64)->nullable();
            $table->string('idempotency_key', 64)->nullable();
            $table->string('reason', 1000);
            $table->unsignedBigInteger('requested_by');
            $table->json('provider_response')->nullable();
            $table->string('failure_reason', 100)->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();

            $table->index(['payment_id', 'status'], 'payment_refunds_payment_status_index');
            $table->index(['status', 'created_at'], 'payment_refunds_status_index');
        });

        DB::statement('CREATE UNIQUE INDEX payment_refunds_gateway_refund_unique ON payment_refunds (gateway, gateway_refund_transaction_id) WHERE gateway_refund_transaction_id IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX payment_refunds_idempotency_unique ON payment_refunds (payment_id, idempotency_key) WHERE idempotency_key IS NOT NULL');

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE payment_refunds ADD CONSTRAINT payment_refunds_payment_foreign FOREIGN KEY (payment_id) REFERENCES payments (id) ON DELETE RESTRICT');
            DB::statement('ALTER TABLE payment_refunds ADD CONSTRAINT payment_refunds_requested_by_foreign FOREIGN KEY (requested_by) REFERENCES users (id) ON DELETE RESTRICT');
            DB::statement('ALTER TABLE payment_refunds ADD CONSTRAINT payment_refunds_amount_check CHECK (amount_minor > 0)');
            DB::statement("ALTER TABLE payment_refunds ADD CONSTRAINT payment_refunds_kind_check CHECK (kind IN ('refund', 'void'))");
            DB::statement("ALTER TABLE payment_refunds ADD CONSTRAINT payment_refunds_status_check CHECK (status IN ('requested', 'pending', 'succeeded', 'failed'))");
            DB::statement("ALTER TABLE payment_refunds ADD CONSTRAINT payment_refunds_gateway_check CHECK (gateway IN ('paymob'))");
            DB::statement('ALTER TABLE payment_refunds ADD CONSTRAINT payment_refunds_reason_check CHECK (length(btrim(reason)) > 0)');
            DB::statement("ALTER TABLE payment_refunds ADD CONSTRAINT payment_refunds_confirmed_check CHECK ((status = 'succeeded') = (confirmed_at IS NOT NULL))");
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('payment_refunds') && DB::table('payment_refunds')->exists()) {
            throw new RuntimeException('Refusing to drop payment_refunds: it contains rows. This is financial history.');
        }

        Schema::dropIfExists('payment_refunds');
    }
};
