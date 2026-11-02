<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Immutable receipt lines: a positive price line and an optional separate negative discount line. */
    public function up(): void
    {
        Schema::create('receipt_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('receipt_id')->constrained('receipts')->restrictOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('kind', 12);
            $table->string('description', 255);
            $table->bigInteger('amount_minor');

            $table->unique(['receipt_id', 'position'], 'receipt_lines_position_unique');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE receipt_lines ADD CONSTRAINT receipt_lines_kind_check CHECK ((kind = 'price' AND amount_minor >= 0) OR (kind = 'discount' AND amount_minor < 0))");
            DB::statement('CREATE TRIGGER receipt_lines_immutable BEFORE UPDATE OR DELETE ON receipt_lines FOR EACH ROW EXECUTE FUNCTION omr_forbid_modification()');
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('receipt_lines') && DB::table('receipt_lines')->exists()) {
            throw new RuntimeException('Refusing to drop receipt_lines: it contains rows.');
        }

        Schema::dropIfExists('receipt_lines');
    }
};
