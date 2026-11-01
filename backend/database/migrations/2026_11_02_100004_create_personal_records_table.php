<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Derived personal records (PRODUCT_DECISIONS_R1 #5). One row per trainee, exercise and type;
     * rows are recalculated from completed, non-deleted sessions and carry the source references.
     */
    public function up(): void
    {
        Schema::create('personal_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trainee_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('exercise_id')->constrained('exercises')->restrictOnDelete();
            $table->string('record_type', 24);
            $table->decimal('value', 8, 2);
            $table->unsignedSmallInteger('reps')->nullable();
            $table->foreignId('workout_session_id')->constrained('workout_sessions')->cascadeOnDelete();
            $table->foreignId('workout_set_id')->constrained('workout_sets')->cascadeOnDelete();
            $table->timestamp('achieved_at');
            $table->timestamps();

            $table->unique(['trainee_id', 'exercise_id', 'record_type']);
            $table->index(['trainee_id', 'achieved_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE personal_records ADD CONSTRAINT personal_records_type_check CHECK (record_type IN ('max_weight', 'estimated_1rm', 'max_bodyweight_reps'))");
            DB::statement('ALTER TABLE personal_records ADD CONSTRAINT personal_records_value_check CHECK (value > 0)');
            DB::statement('ALTER TABLE personal_records ADD CONSTRAINT personal_records_reps_check CHECK (reps IS NULL OR reps BETWEEN 1 AND 1000)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('personal_records');
    }
};
