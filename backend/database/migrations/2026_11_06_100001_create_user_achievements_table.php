<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Earned achievements (PRODUCT_DECISIONS_R1 #17). Additive. Each achievement is earned once
     * per user (unique user_id + achievement_key); awarding uses insert-or-ignore so reruns and
     * concurrent evaluations cannot duplicate. Rows are history: they are never revoked when the
     * source record is later soft-deleted, so source_type/source_id are soft references (no FK).
     */
    public function up(): void
    {
        Schema::create('user_achievements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('achievement_key', 32);
            $table->timestamp('earned_at');
            $table->string('source_type', 32)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'achievement_key']);
            $table->index(['user_id', 'earned_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE user_achievements ADD CONSTRAINT user_achievements_key_check CHECK (achievement_key IN ('first_workout', 'workouts_10', 'workouts_50', 'workouts_100', 'streak_4_weeks', 'first_pr', 'prs_10'))");
            DB::statement("ALTER TABLE user_achievements ADD CONSTRAINT user_achievements_source_type_check CHECK (source_type IS NULL OR source_type IN ('workout_session', 'personal_record'))");
            DB::statement('ALTER TABLE user_achievements ADD CONSTRAINT user_achievements_source_pair_check CHECK ((source_type IS NULL) = (source_id IS NULL))');
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('user_achievements') && DB::table('user_achievements')->exists()) {
            throw new RuntimeException('Refusing to drop user_achievements: earned achievement history exists.');
        }

        Schema::dropIfExists('user_achievements');
    }
};
