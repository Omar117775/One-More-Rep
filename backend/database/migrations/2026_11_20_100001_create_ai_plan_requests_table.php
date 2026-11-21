<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Asynchronous Spartan AI plan generation (docs/architecture/AI_PLAN_ASYNC_PROPOSAL.md). Additive: one new table.
 * A row is one queued generation; the worker (job GenerateAiPlan) fills in the result message. The partial unique
 * index allows ONE open (queued or running) request per user. The status CHECK is PostgreSQL only (like the other
 * CHECKs in this repo); the partial unique index works on PostgreSQL and SQLite.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_plan_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('conversation_id')->constrained('ai_conversations')->restrictOnDelete();
            $table->string('intent', 20);
            $table->string('status', 12);
            $table->text('content');
            $table->json('context')->nullable();
            $table->foreignId('result_message_id')->nullable()->constrained('ai_messages')->nullOnDelete();
            $table->string('error_code', 40)->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->unsignedInteger('tokens')->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status'], 'ai_plan_requests_user_status_index');
            $table->index(['status', 'created_at'], 'ai_plan_requests_status_created_index');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE ai_plan_requests ADD CONSTRAINT ai_plan_requests_status_check CHECK (status IS NOT NULL AND status IN ('queued', 'running', 'succeeded', 'failed', 'canceled'))");
            DB::statement("ALTER TABLE ai_plan_requests ADD CONSTRAINT ai_plan_requests_intent_check CHECK (intent IS NOT NULL AND intent IN ('workout_plan', 'nutrition_plan'))");
        }

        DB::statement("CREATE UNIQUE INDEX ai_plan_requests_one_open_per_user ON ai_plan_requests (user_id) WHERE status IN ('queued', 'running')");
    }

    public function down(): void
    {
        if (Schema::hasTable('ai_plan_requests') && DB::table('ai_plan_requests')->exists()) {
            throw new RuntimeException('Refusing to drop ai_plan_requests: rows hold data.');
        }

        Schema::dropIfExists('ai_plan_requests');
    }
};
