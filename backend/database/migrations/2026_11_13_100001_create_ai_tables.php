<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Spartan AI (P7-P9), additive only: conversations, messages and plan adoptions.
 *
 * - ai_conversations / ai_messages hold the user's own chat history (soft-deleted conversations keep their rows).
 * - ai_plan_adoptions records that an assistant plan message was saved as the trainee's own program or nutrition plan;
 *   UNIQUE (message, type) makes adoption idempotent.
 * All user and history foreign keys are RESTRICT (accounts are deactivated, never deleted). New CHECKs are NULL-safe
 * (explicit IS NOT NULL / IS NULL branches) and PostgreSQL only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('title', 120)->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['user_id', 'deleted_at', 'updated_at'], 'ai_conversations_user_recent_index');
        });

        Schema::create('ai_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_conversation_id')->constrained('ai_conversations')->restrictOnDelete();
            $table->string('role', 16);
            $table->text('content');
            $table->string('kind', 16)->default('text');
            $table->jsonb('structured')->nullable();
            $table->string('language', 2)->nullable();
            $table->string('model', 100)->nullable();
            $table->unsignedInteger('tokens')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['ai_conversation_id', 'id'], 'ai_messages_conversation_order_index');
        });

        Schema::create('ai_plan_adoptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_message_id')->constrained('ai_messages')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('plan_type', 16);
            $table->foreignId('workout_program_id')->nullable()->constrained('workout_programs')->restrictOnDelete();
            $table->foreignId('nutrition_plan_id')->nullable()->constrained('nutrition_plans')->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['ai_message_id', 'plan_type'], 'ai_plan_adoptions_message_type_unique');
            $table->index('user_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE ai_messages ADD CONSTRAINT ai_messages_role_check CHECK (role IS NOT NULL AND role IN ('user', 'assistant'))");
            DB::statement("ALTER TABLE ai_messages ADD CONSTRAINT ai_messages_kind_check CHECK (kind IS NOT NULL AND kind IN ('text', 'workout_plan', 'nutrition_plan', 'refusal'))");
            DB::statement("ALTER TABLE ai_messages ADD CONSTRAINT ai_messages_shape_check CHECK ((role = 'user' AND kind = 'text' AND structured IS NULL) OR (role = 'assistant' AND kind IN ('workout_plan', 'nutrition_plan') AND structured IS NOT NULL) OR (role = 'assistant' AND kind IN ('text', 'refusal') AND structured IS NULL))");
            DB::statement("ALTER TABLE ai_messages ADD CONSTRAINT ai_messages_language_check CHECK (language IS NULL OR language IN ('en', 'ar'))");
            DB::statement('ALTER TABLE ai_messages ADD CONSTRAINT ai_messages_content_check CHECK (content IS NOT NULL AND char_length(content) BETWEEN 1 AND 20000)');
            DB::statement("ALTER TABLE ai_plan_adoptions ADD CONSTRAINT ai_plan_adoptions_type_check CHECK (plan_type IS NOT NULL AND plan_type IN ('workout', 'nutrition'))");
            DB::statement("ALTER TABLE ai_plan_adoptions ADD CONSTRAINT ai_plan_adoptions_target_check CHECK ((plan_type = 'workout' AND workout_program_id IS NOT NULL AND nutrition_plan_id IS NULL) OR (plan_type = 'nutrition' AND nutrition_plan_id IS NOT NULL AND workout_program_id IS NULL))");
        }
    }

    public function down(): void
    {
        foreach (['ai_plan_adoptions', 'ai_messages', 'ai_conversations'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException("Refusing to drop {$table}: it holds rows.");
            }
        }

        Schema::dropIfExists('ai_plan_adoptions');
        Schema::dropIfExists('ai_messages');
        Schema::dropIfExists('ai_conversations');
    }
};
