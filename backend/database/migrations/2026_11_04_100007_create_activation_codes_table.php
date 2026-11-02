<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Activation codes (PRODUCT_DECISIONS_R1 #13). Only an HMAC-SHA256 hash and a 4-character display
     * prefix are stored, never the plaintext. A code is tied to one trainee, one plan and one approved
     * payment; at most one non-revoked code exists per payment (a replacement requires revoking first).
     */
    public function up(): void
    {
        Schema::create('activation_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained('payments')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('plan_id')->constrained('subscription_plans')->restrictOnDelete();
            $table->char('code_hash', 64)->unique();
            $table->string('prefix', 4);
            $table->foreignId('issued_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('expires_at');
            $table->timestamp('redeemed_at')->nullable();
            $table->foreignId('redeemed_subscription_id')->nullable()->constrained('subscriptions')->restrictOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('revoke_reason')->nullable();
            $table->unsignedBigInteger('replaced_by_id')->nullable();
            $table->timestamps();

            $table->foreign('replaced_by_id')->references('id')->on('activation_codes')->restrictOnDelete();
            $table->index(['user_id', 'redeemed_at'], 'activation_codes_user_state_index');
        });

        DB::statement('CREATE UNIQUE INDEX activation_codes_one_live_per_payment ON activation_codes (payment_id) WHERE revoked_at IS NULL');

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE activation_codes ADD CONSTRAINT activation_codes_hash_check CHECK (code_hash ~ '^[0-9a-f]{64}$')");
            DB::statement('ALTER TABLE activation_codes ADD CONSTRAINT activation_codes_state_check CHECK (NOT (redeemed_at IS NOT NULL AND revoked_at IS NOT NULL))');
            DB::statement('ALTER TABLE activation_codes ADD CONSTRAINT activation_codes_revoked_check CHECK ((revoked_at IS NULL) = (revoked_by IS NULL) AND (revoked_at IS NULL) = (revoke_reason IS NULL))');
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('activation_codes') && DB::table('activation_codes')->exists()) {
            throw new RuntimeException('Refusing to drop activation_codes: it contains rows.');
        }

        Schema::dropIfExists('activation_codes');
    }
};
