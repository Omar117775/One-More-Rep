<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M2: a trainee's request to be activated (reviewed by the Super Admin in the dashboard). One pending
 * request per user (a repeat request is idempotent). The reference is a non-secret identifier, never a code.
 * CHECKs are NULL-safe: the compared columns are NOT NULL or tested with IS [NOT] NULL explicitly.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activation_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('reference', 16)->unique();
            $table->foreignId('requested_plan_id')->nullable()->constrained('subscription_plans')->restrictOnDelete();
            $table->string('note', 500)->nullable();
            $table->string('status', 16)->default('pending');
            $table->foreignId('handled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('handled_at')->nullable();
            $table->string('resolution_note', 500)->nullable();
            $table->foreignId('fulfilled_code_id')->nullable()->constrained('activation_codes')->restrictOnDelete();
            $table->timestamps();

            $table->index(['status', 'created_at'], 'activation_requests_queue_index');
            $table->index(['user_id', 'created_at'], 'activation_requests_user_index');
        });

        DB::statement("CREATE UNIQUE INDEX activation_requests_one_pending_per_user ON activation_requests (user_id) WHERE status = 'pending'");

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $checks = [
            'status_check' => "status IS NOT NULL AND status IN ('pending', 'fulfilled', 'canceled')",
            'reference_check' => "reference IS NOT NULL AND reference ~ '^AR-[0-9A-Z]{6}$'",
            'pending_check' => "status IS NOT NULL AND ((status = 'pending') = (handled_at IS NULL))",
            'fulfilled_check' => "status IS NOT NULL AND ((status = 'fulfilled') = (fulfilled_code_id IS NOT NULL))",
            'canceled_check' => "status IS NOT NULL AND (status <> 'canceled' OR (resolution_note IS NOT NULL AND handled_by IS NOT NULL))",
            'note_check' => 'note IS NULL OR char_length(note) <= 500',
        ];

        foreach ($checks as $name => $expression) {
            DB::statement("ALTER TABLE activation_requests ADD CONSTRAINT activation_requests_{$name} CHECK ({$expression})");
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('activation_requests') && DB::table('activation_requests')->exists()) {
            throw new RuntimeException('Refusing to drop activation_requests: it holds request history.');
        }

        Schema::dropIfExists('activation_requests');
    }
};
