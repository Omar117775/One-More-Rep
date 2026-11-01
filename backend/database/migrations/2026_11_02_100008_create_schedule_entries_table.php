<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Per-trainee schedule (PRODUCT_DECISIONS_R1 #1). scheduled_date is a trainee-local calendar date.
     */
    public function up(): void
    {
        Schema::create('schedule_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trainee_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('workout_assignment_id')->nullable()->constrained('workout_assignments')->restrictOnDelete();
            $table->foreignId('workout_program_day_id')->nullable()->constrained('workout_program_days')->nullOnDelete();
            $table->date('scheduled_date');
            $table->string('status', 16)->default('scheduled');
            $table->foreignId('workout_session_id')->nullable()->constrained('workout_sessions')->nullOnDelete();
            $table->timestamp('status_changed_at')->nullable();
            $table->timestamps();

            $table->index(['trainee_id', 'scheduled_date'], 'schedule_entries_trainee_date_index');
        });

        DB::statement("CREATE INDEX schedule_entries_pending_index ON schedule_entries (scheduled_date, trainee_id) WHERE status = 'scheduled'");
        DB::statement("CREATE UNIQUE INDEX schedule_entries_day_unique ON schedule_entries (trainee_id, workout_assignment_id, workout_program_day_id, scheduled_date) WHERE workout_program_day_id IS NOT NULL AND status <> 'canceled'");
        DB::statement("CREATE UNIQUE INDEX schedule_entries_rest_day_unique ON schedule_entries (trainee_id, workout_assignment_id, scheduled_date) WHERE status = 'rest_day'");
        DB::statement('CREATE UNIQUE INDEX schedule_entries_session_unique ON schedule_entries (workout_session_id) WHERE workout_session_id IS NOT NULL');

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE schedule_entries ADD CONSTRAINT schedule_entries_status_check CHECK (status IN ('scheduled', 'completed', 'rest_day', 'missed', 'canceled'))");
            DB::statement("ALTER TABLE schedule_entries ADD CONSTRAINT schedule_entries_rest_day_check CHECK (status <> 'rest_day' OR (workout_program_day_id IS NULL AND workout_session_id IS NULL))");
            DB::statement("ALTER TABLE schedule_entries ADD CONSTRAINT schedule_entries_session_status_check CHECK (workout_session_id IS NULL OR status = 'completed')");
        }
    }

    public function down(): void
    {
        if (DB::table('schedule_entries')->exists()) {
            throw new RuntimeException('Refusing to drop schedule_entries: it contains rows.');
        }

        Schema::dropIfExists('schedule_entries');
    }
};
