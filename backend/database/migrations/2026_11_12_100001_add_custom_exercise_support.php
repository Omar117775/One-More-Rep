<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Independent workouts (P5): trainee-owned private exercises live in `exercises`
 * (created_by = trainee, is_public = false). Additive only.
 *
 * - exercises.archived_at: soft-retire for a custom exercise that history still references (workout
 *   sets and program rows keep their RESTRICT foreign key, so it can never be hard-deleted then).
 *   A retired exercise is never public.
 * - workout_day_exercises.notes: optional per-exercise note ("tempo 3-1-1", "use the left rack").
 * - lookup index for per-trainee name de-duplication (non-unique: legacy private coach exercises may
 *   already repeat names; uniqueness of custom names is enforced under the trainee row lock).
 *
 * muscle_group stays NOT NULL; custom exercises store 'full_body', which the existing CHECK allows.
 * New CHECKs are NULL-safe (explicit IS NULL branch). CHECKs are PostgreSQL only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exercises', function (Blueprint $table) {
            $table->timestamp('archived_at')->nullable();
        });

        Schema::table('workout_day_exercises', function (Blueprint $table) {
            $table->text('notes')->nullable();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE exercises ADD CONSTRAINT exercises_archived_private_check CHECK (archived_at IS NULL OR is_public = false)');
            DB::statement('ALTER TABLE workout_day_exercises ADD CONSTRAINT workout_day_exercises_notes_check CHECK (notes IS NULL OR char_length(notes) <= 500)');
            DB::statement('CREATE INDEX IF NOT EXISTS exercises_private_owner_name_index ON exercises (created_by, lower(btrim(name))) WHERE is_public = false');
        } else {
            Schema::table('exercises', function (Blueprint $table) {
                $table->index(['created_by', 'archived_at']);
            });
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS exercises_private_owner_name_index');
            DB::statement('ALTER TABLE workout_day_exercises DROP CONSTRAINT IF EXISTS workout_day_exercises_notes_check');
            DB::statement('ALTER TABLE exercises DROP CONSTRAINT IF EXISTS exercises_archived_private_check');
        } else {
            Schema::table('exercises', function (Blueprint $table) {
                $table->dropIndex(['created_by', 'archived_at']);
            });
        }

        Schema::table('workout_day_exercises', function (Blueprint $table) {
            $table->dropColumn('notes');
        });

        Schema::table('exercises', function (Blueprint $table) {
            $table->dropColumn('archived_at');
        });
    }
};
