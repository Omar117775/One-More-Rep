<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Insert-only void records (PRODUCT_DECISIONS_R1 #14). At most one void per receipt. */
    public function up(): void
    {
        Schema::create('receipt_voids', function (Blueprint $table) {
            $table->id();
            $table->foreignId('receipt_id')->unique()->constrained('receipts')->restrictOnDelete();
            $table->foreignId('voided_by')->constrained('users')->restrictOnDelete();
            $table->text('reason');
            $table->timestamp('voided_at');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE receipt_voids ADD CONSTRAINT receipt_voids_reason_check CHECK (length(btrim(reason)) > 0)');
            DB::statement('CREATE TRIGGER receipt_voids_immutable BEFORE UPDATE OR DELETE ON receipt_voids FOR EACH ROW EXECUTE FUNCTION omr_forbid_modification()');
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('receipt_voids') && DB::table('receipt_voids')->exists()) {
            throw new RuntimeException('Refusing to drop receipt_voids: it contains rows.');
        }

        Schema::dropIfExists('receipt_voids');

        // The shared trigger function goes once the last immutable table is gone (down() runs newest first).
        if (DB::getDriverName() === 'pgsql' && ! Schema::hasTable('receipts') && ! Schema::hasTable('receipt_lines')) {
            DB::statement('DROP FUNCTION IF EXISTS omr_forbid_modification()');
        }
    }
};
