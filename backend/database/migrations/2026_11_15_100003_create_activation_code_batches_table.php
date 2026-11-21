<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A batch of plan-based activation codes (docs/architecture/PLAN_CODES.md, decision 4). One batch belongs to one
 * plan; `expires_at` NULL means the codes never expire. Codes reference the batch through activation_codes.batch_id.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activation_code_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained('subscription_plans')->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->timestamp('expires_at')->nullable();
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['plan_id', 'id'], 'activation_code_batches_plan_index');
        });

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE activation_code_batches ADD CONSTRAINT activation_code_batches_quantity_check CHECK (quantity IS NOT NULL AND quantity BETWEEN 1 AND 5000)');
        DB::statement('ALTER TABLE activation_code_batches ADD CONSTRAINT activation_code_batches_note_check CHECK (note IS NULL OR char_length(note) <= 500)');
    }

    public function down(): void
    {
        if (Schema::hasTable('activation_code_batches') && DB::table('activation_code_batches')->exists()) {
            throw new RuntimeException('Refusing to drop activation_code_batches: it holds issued batches.');
        }

        Schema::dropIfExists('activation_code_batches');
    }
};
