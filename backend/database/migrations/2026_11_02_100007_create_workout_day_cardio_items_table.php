<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Planned cardio on a program day (PRODUCT_DECISIONS_R1 #4). Holds targets only; actual
     * values live in cardio_sessions.
     */
    public function up(): void
    {
        Schema::create('workout_day_cardio_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workout_program_day_id')->constrained('workout_program_days')->cascadeOnDelete();
            $table->unsignedSmallInteger('sort_order');
            $table->string('activity_type', 24);
            $table->unsignedInteger('target_duration_seconds')->nullable();
            $table->decimal('target_distance_km', 7, 2)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['workout_program_day_id', 'sort_order'], 'workout_day_cardio_items_day_sort_unique');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE workout_day_cardio_items ADD CONSTRAINT workout_day_cardio_items_activity_check CHECK (activity_type IN ('running', 'walking', 'cycling', 'swimming', 'rowing', 'jump_rope', 'elliptical', 'hiit', 'other'))");
            DB::statement('ALTER TABLE workout_day_cardio_items ADD CONSTRAINT workout_day_cardio_items_target_check CHECK (target_duration_seconds IS NOT NULL OR target_distance_km IS NOT NULL)');
            DB::statement('ALTER TABLE workout_day_cardio_items ADD CONSTRAINT workout_day_cardio_items_duration_check CHECK (target_duration_seconds IS NULL OR target_duration_seconds BETWEEN 1 AND 86400)');
            DB::statement('ALTER TABLE workout_day_cardio_items ADD CONSTRAINT workout_day_cardio_items_distance_check CHECK (target_distance_km IS NULL OR (target_distance_km > 0 AND target_distance_km <= 1000))');
            DB::statement('ALTER TABLE workout_day_cardio_items ADD CONSTRAINT workout_day_cardio_items_sort_check CHECK (sort_order BETWEEN 0 AND 50)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('workout_day_cardio_items');
    }
};
