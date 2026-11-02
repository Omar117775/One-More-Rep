<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Admin-issued, single-use discounts for one specific trainee (PRODUCT_DECISIONS_R1 #12, I-3).
     * A discount is reserved by a submitted/approved payment (see payments) and consumed on approval.
     */
    public function up(): void
    {
        Schema::create('discounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trainee_id')->constrained('users')->restrictOnDelete();
            $table->string('type', 8);
            $table->bigInteger('amount_minor')->nullable();
            $table->char('currency', 3)->nullable();
            $table->unsignedInteger('percent_bp')->nullable();
            $table->foreignId('plan_id')->nullable()->constrained('subscription_plans')->restrictOnDelete();
            $table->timestamp('valid_from')->nullable();
            $table->timestamp('valid_until')->nullable();
            $table->timestamp('consumed_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('revoke_reason')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['trainee_id', 'revoked_at', 'consumed_at'], 'discounts_trainee_state_index');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE discounts ADD CONSTRAINT discounts_type_check CHECK (type IN ('fixed', 'percent'))");
            DB::statement("ALTER TABLE discounts ADD CONSTRAINT discounts_value_check CHECK ((type = 'fixed' AND amount_minor > 0 AND currency ~ '^[A-Z]{3}$' AND percent_bp IS NULL) OR (type = 'percent' AND percent_bp BETWEEN 1 AND 10000 AND amount_minor IS NULL AND currency IS NULL))");
            DB::statement('ALTER TABLE discounts ADD CONSTRAINT discounts_window_check CHECK (valid_from IS NULL OR valid_until IS NULL OR valid_until > valid_from)');
            DB::statement('ALTER TABLE discounts ADD CONSTRAINT discounts_revoked_check CHECK ((revoked_at IS NULL) = (revoked_by IS NULL) AND (revoked_at IS NULL) = (revoke_reason IS NULL))');
            DB::statement('ALTER TABLE discounts ADD CONSTRAINT discounts_not_consumed_and_revoked_check CHECK (consumed_at IS NULL OR revoked_at IS NULL)');
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('discounts') && DB::table('discounts')->exists()) {
            throw new RuntimeException('Refusing to drop discounts: it contains rows.');
        }

        Schema::dropIfExists('discounts');
    }
};
