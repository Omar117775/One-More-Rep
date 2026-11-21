<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Paymob migration (docs/architecture/PAYMOB_PAYMENT_MIGRATION_PLAN.md section 4, items 1-2). New tables only.
 *
 * discount_vouchers: code-based percentage vouchers managed by super admins. `code` is stored normalized
 * (upper-case A-Z, 0-9 and "-") and is unique. `redeemed_count` counts reserved plus redeemed redemptions, so a
 * reservation holds a slot and a release gives it back; it is bounded by max_redemptions by a CHECK and by a
 * conditional UPDATE in the service.
 *
 * discount_voucher_redemptions: one row per use. At most one live (reserved or redeemed) row per voucher and user.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discount_vouchers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique('discount_vouchers_code_unique');
            $table->unsignedInteger('percent_bp');
            $table->foreignId('trainee_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('plan_id')->nullable()->constrained('subscription_plans')->restrictOnDelete();
            $table->unsignedInteger('max_redemptions')->default(1);
            $table->unsignedInteger('redeemed_count')->default(0);
            $table->timestamp('valid_from')->nullable();
            $table->timestamp('valid_until')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('deactivated_at')->nullable();
            $table->foreignId('deactivated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('deactivation_reason')->nullable();
            $table->timestamps();

            $table->index(['is_active', 'valid_until'], 'discount_vouchers_active_index');
        });

        Schema::create('discount_voucher_redemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('voucher_id')->constrained('discount_vouchers')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            // Plain column: payments gets its voucher columns in the next migration; FK added on PostgreSQL below.
            $table->unsignedBigInteger('payment_id')->nullable()->unique('discount_voucher_redemptions_payment_unique');
            $table->string('status', 12);
            $table->timestamp('redeemed_at')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->timestamps();

            $table->index(['voucher_id', 'status'], 'discount_voucher_redemptions_voucher_status_index');
        });

        DB::statement("CREATE UNIQUE INDEX discount_voucher_redemptions_live_unique ON discount_voucher_redemptions (voucher_id, user_id) WHERE status IN ('reserved', 'redeemed')");

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE discount_voucher_redemptions ADD CONSTRAINT discount_voucher_redemptions_payment_foreign FOREIGN KEY (payment_id) REFERENCES payments (id) ON DELETE RESTRICT');
            DB::statement("ALTER TABLE discount_vouchers ADD CONSTRAINT discount_vouchers_code_check CHECK (code ~ '^[A-Z0-9-]{8,32}$')");
            DB::statement('ALTER TABLE discount_vouchers ADD CONSTRAINT discount_vouchers_percent_check CHECK (percent_bp BETWEEN 1500 AND 10000)');
            DB::statement('ALTER TABLE discount_vouchers ADD CONSTRAINT discount_vouchers_max_check CHECK (max_redemptions >= 1)');
            DB::statement('ALTER TABLE discount_vouchers ADD CONSTRAINT discount_vouchers_count_check CHECK (redeemed_count >= 0 AND redeemed_count <= max_redemptions)');
            DB::statement('ALTER TABLE discount_vouchers ADD CONSTRAINT discount_vouchers_window_check CHECK (valid_from IS NULL OR valid_until IS NULL OR valid_until > valid_from)');
            DB::statement("ALTER TABLE discount_voucher_redemptions ADD CONSTRAINT discount_voucher_redemptions_status_check CHECK (status IN ('reserved', 'redeemed', 'released'))");
            DB::statement("ALTER TABLE discount_voucher_redemptions ADD CONSTRAINT discount_voucher_redemptions_redeemed_check CHECK (status <> 'redeemed' OR redeemed_at IS NOT NULL)");
        }
    }

    public function down(): void
    {
        foreach (['discount_voucher_redemptions', 'discount_vouchers'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException("Refusing to drop {$table}: it contains rows.");
            }
        }

        Schema::dropIfExists('discount_voucher_redemptions');
        Schema::dropIfExists('discount_vouchers');
    }
};
