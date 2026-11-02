<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Manual payments (PRODUCT_DECISIONS_R1 #10, I-2). Plan, discount and amounts are server-computed
     * snapshots. The reported amount is only what the payer claims to have paid. The normalized
     * transaction reference is unique while a payment is submitted or approved, so a rejected
     * payment's reference can be reused. A final amount of 0 needs no method/payer/reference.
     */
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('account_type', 16);
            $table->foreignId('plan_id')->constrained('subscription_plans')->restrictOnDelete();

            // Plan and price snapshot.
            $table->string('plan_name', 120);
            $table->string('duration_unit', 8);
            $table->unsignedInteger('duration_value');
            $table->bigInteger('price_minor');

            // Discount snapshot (trainee payments only).
            $table->foreignId('discount_id')->nullable()->constrained('discounts')->restrictOnDelete();
            $table->string('discount_type', 8)->nullable();
            $table->bigInteger('discount_amount_minor')->nullable();
            $table->unsignedInteger('discount_percent_bp')->nullable();
            $table->bigInteger('discount_minor')->default(0);
            $table->bigInteger('final_minor');
            $table->char('currency', 3);

            // Payer evidence.
            $table->string('method', 20)->nullable();
            $table->string('payer_identifier', 64)->nullable();
            $table->string('transaction_reference', 100)->nullable();
            $table->string('transaction_reference_normalized', 100)->nullable();
            $table->bigInteger('reported_amount_minor')->nullable();
            $table->date('transaction_date')->nullable();
            $table->string('evidence_path', 255)->nullable();
            $table->string('evidence_mime', 100)->nullable();
            $table->unsignedInteger('evidence_size')->nullable();

            $table->string('status', 12);
            $table->timestamp('submitted_at');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at'], 'payments_user_created_index');
            $table->index(['status', 'created_at'], 'payments_status_created_index');
        });

        DB::statement("CREATE UNIQUE INDEX payments_reference_unique ON payments (transaction_reference_normalized) WHERE transaction_reference_normalized IS NOT NULL AND status IN ('submitted', 'approved')");
        DB::statement("CREATE UNIQUE INDEX payments_one_open_per_user_plan ON payments (user_id, plan_id) WHERE status = 'submitted'");
        DB::statement("CREATE UNIQUE INDEX payments_discount_reserved_unique ON payments (discount_id) WHERE discount_id IS NOT NULL AND status IN ('submitted', 'approved')");

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_status_check CHECK (status IN ('submitted', 'approved', 'rejected'))");
            DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_account_type_check CHECK (account_type IN ('coach', 'trainee'))");
            DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_method_check CHECK (method IS NULL OR method IN ('vodafone_cash', 'bank_transfer'))");
            DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_discount_type_check CHECK (discount_type IS NULL OR discount_type IN ('fixed', 'percent'))");
            DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_amounts_check CHECK (price_minor >= 0 AND discount_minor >= 0 AND final_minor >= 0 AND final_minor = price_minor - discount_minor)');
            DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_discount_snapshot_check CHECK ((discount_id IS NULL) = (discount_type IS NULL) AND (discount_id IS NOT NULL OR discount_minor = 0))');
            DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_coach_no_discount_check CHECK (account_type = 'trainee' OR discount_id IS NULL)");
            DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_evidence_required_check CHECK (final_minor = 0 OR (method IS NOT NULL AND payer_identifier IS NOT NULL AND transaction_reference IS NOT NULL AND transaction_reference_normalized IS NOT NULL AND reported_amount_minor IS NOT NULL AND transaction_date IS NOT NULL))');
            DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_review_check CHECK (status = 'submitted' OR (reviewed_by IS NOT NULL AND reviewed_at IS NOT NULL))");
            DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_rejection_reason_check CHECK (status <> 'rejected' OR rejection_reason IS NOT NULL)");
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('payments') && DB::table('payments')->exists()) {
            throw new RuntimeException('Refusing to drop payments: it contains rows.');
        }

        Schema::dropIfExists('payments');
    }
};
