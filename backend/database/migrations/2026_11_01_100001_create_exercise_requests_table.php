<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Coach requests for missing global-library exercises. Only a super admin
     * approves (creating the public exercise) or rejects a request.
     */
    public function up(): void
    {
        Schema::create('exercise_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->string('name', 120);
            $table->string('muscle_group', 32);
            $table->string('equipment', 32)->nullable();
            $table->text('instructions')->nullable();
            $table->text('justification')->nullable();
            $table->string('status', 16)->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->foreignId('approved_exercise_id')->nullable()->constrained('exercises')->restrictOnDelete();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['requested_by', 'status']);
        });

        // One pending request per coach per (case-insensitive) name, enforced by the database so
        // concurrent identical submissions cannot both succeed. Supported by pgsql and sqlite.
        DB::statement("CREATE UNIQUE INDEX exercise_requests_one_pending_name_per_coach ON exercise_requests (requested_by, lower(name)) WHERE status = 'pending'");

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE exercise_requests ADD CONSTRAINT exercise_requests_status_check CHECK (status IN ('pending', 'approved', 'rejected'))");
            DB::statement("ALTER TABLE exercise_requests ADD CONSTRAINT exercise_requests_muscle_group_check CHECK (muscle_group IN ('chest', 'back', 'shoulders', 'biceps', 'triceps', 'legs', 'glutes', 'core', 'full_body', 'cardio'))");
            DB::statement("ALTER TABLE exercise_requests ADD CONSTRAINT exercise_requests_equipment_check CHECK (equipment IS NULL OR equipment IN ('barbell', 'dumbbell', 'machine', 'cable', 'bodyweight', 'kettlebell', 'resistance_band', 'other'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('exercise_requests');
    }
};
