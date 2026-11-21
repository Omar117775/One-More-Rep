<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Paymob migration (plan section 4, item 4). Log of every gateway callback. Idempotency:
 * UNIQUE (gateway, gateway_transaction_id, event_type). The transaction id is stored only for events whose HMAC was
 * valid (a forged payload must never occupy the key of the real event); event_type carries the transaction state
 * (e.g. TRANSACTION:success) so the pending and final callbacks of one transaction are distinct events.
 * The payload holds the callback body only (no keys or secrets; Paymob masks the card number).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_gateway_events', function (Blueprint $table) {
            $table->id();
            $table->string('gateway', 20);
            $table->string('event_type', 40);
            $table->string('gateway_transaction_id', 64)->nullable();
            $table->unsignedBigInteger('payment_id')->nullable();
            $table->boolean('hmac_valid')->default(false);
            $table->string('outcome', 24);
            $table->json('payload')->nullable();
            $table->timestamp('received_at');
            $table->timestamps();

            $table->unique(['gateway', 'gateway_transaction_id', 'event_type'], 'payment_gateway_events_idempotency_unique');
            $table->index('payment_id', 'payment_gateway_events_payment_index');
            $table->index(['outcome', 'received_at'], 'payment_gateway_events_outcome_index');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE payment_gateway_events ADD CONSTRAINT payment_gateway_events_payment_foreign FOREIGN KEY (payment_id) REFERENCES payments (id) ON DELETE RESTRICT');
            DB::statement("ALTER TABLE payment_gateway_events ADD CONSTRAINT payment_gateway_events_outcome_check CHECK (outcome IN ('received', 'applied', 'pending', 'failed', 'duplicate', 'rejected_signature', 'rejected_amount', 'rejected_currency', 'rejected_integration', 'rejected_order', 'unknown_order', 'ignored'))");
            DB::statement("ALTER TABLE payment_gateway_events ADD CONSTRAINT payment_gateway_events_gateway_check CHECK (gateway IN ('paymob'))");
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('payment_gateway_events') && DB::table('payment_gateway_events')->exists()) {
            throw new RuntimeException('Refusing to drop payment_gateway_events: it contains rows.');
        }

        Schema::dropIfExists('payment_gateway_events');
    }
};
