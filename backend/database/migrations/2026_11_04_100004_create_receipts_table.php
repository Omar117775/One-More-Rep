<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Immutable receipts, numbered OMR-YYYY-NNNNNN on payment approval. Customer and plan are
     * snapshots. Voiding adds a receipt_voids row; the receipt itself never changes. On PostgreSQL a
     * trigger rejects every UPDATE and DELETE.
     */
    public function up(): void
    {
        Schema::create('receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->unique()->constrained('payments')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedBigInteger('sequence');
            $table->string('number', 20)->unique();
            $table->foreignId('issued_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('issued_at');
            $table->string('customer_name', 255);
            $table->string('customer_email', 255);
            $table->string('plan_name', 120);
            $table->string('duration_unit', 8);
            $table->unsignedInteger('duration_value');
            $table->string('method', 20)->nullable();
            $table->char('currency', 3);
            $table->bigInteger('total_minor');

            $table->unique(['year', 'sequence'], 'receipts_year_sequence_unique');
            $table->index(['user_id', 'issued_at'], 'receipts_user_issued_index');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE receipts ADD CONSTRAINT receipts_sequence_check CHECK (sequence >= 1 AND total_minor >= 0)');
            DB::statement("ALTER TABLE receipts ADD CONSTRAINT receipts_number_check CHECK (number = 'OMR-' || year || '-' || lpad(sequence::text, 6, '0'))");

            DB::statement(<<<'SQL'
CREATE OR REPLACE FUNCTION omr_forbid_modification() RETURNS trigger AS $$
BEGIN
    RAISE EXCEPTION '% rows are immutable (% not allowed)', TG_TABLE_NAME, TG_OP USING ERRCODE = 'integrity_constraint_violation';
END;
$$ LANGUAGE plpgsql
SQL);
            DB::statement('CREATE TRIGGER receipts_immutable BEFORE UPDATE OR DELETE ON receipts FOR EACH ROW EXECUTE FUNCTION omr_forbid_modification()');
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('receipts') && DB::table('receipts')->exists()) {
            throw new RuntimeException('Refusing to drop receipts: it contains rows.');
        }

        Schema::dropIfExists('receipts');
    }
};
