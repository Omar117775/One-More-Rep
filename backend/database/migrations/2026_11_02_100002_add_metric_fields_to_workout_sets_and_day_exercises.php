<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $pgsql = DB::getDriverName() === 'pgsql';

        if ($pgsql) {
            DB::statement('ALTER TABLE workout_sets DROP CONSTRAINT IF EXISTS workout_sets_reps_check');
            DB::statement('ALTER TABLE workout_day_exercises DROP CONSTRAINT IF EXISTS workout_day_exercises_reps_check');
        }

        Schema::table('workout_sets', function (Blueprint $table) {
            // Snapshot of the exercise metric type at logging time, so history stays interpretable.
            $table->string('metric_type', 24)->default('weight_reps');
            $table->decimal('added_load_kg', 6, 2)->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->decimal('distance_km', 7, 2)->nullable();
        });

        Schema::table('workout_sets', function (Blueprint $table) {
            $table->unsignedSmallInteger('reps')->nullable()->change();
        });

        Schema::table('workout_day_exercises', function (Blueprint $table) {
            $table->unsignedInteger('target_duration_seconds')->nullable();
            $table->decimal('target_distance_km', 7, 2)->nullable();
        });

        Schema::table('workout_day_exercises', function (Blueprint $table) {
            $table->unsignedSmallInteger('target_reps_min')->nullable()->change();
            $table->unsignedSmallInteger('target_reps_max')->nullable()->change();
        });

        // Portable correlated subquery (SQLite and PostgreSQL).
        DB::statement('UPDATE workout_sets SET metric_type = (SELECT exercises.metric_type FROM exercises WHERE exercises.id = workout_sets.exercise_id)');

        if ($pgsql) {
            DB::statement('ALTER TABLE workout_sets ADD CONSTRAINT workout_sets_reps_check CHECK (reps IS NULL OR reps BETWEEN 1 AND 1000)');
            DB::statement("ALTER TABLE workout_sets ADD CONSTRAINT workout_sets_metric_type_check CHECK (metric_type IN ('weight_reps', 'bodyweight_reps', 'duration', 'distance_duration'))");
            DB::statement("ALTER TABLE workout_sets ADD CONSTRAINT workout_sets_weight_reps_check CHECK (metric_type <> 'weight_reps' OR (reps IS NOT NULL AND duration_seconds IS NULL AND distance_km IS NULL))");
            DB::statement("ALTER TABLE workout_sets ADD CONSTRAINT workout_sets_bodyweight_reps_check CHECK (metric_type <> 'bodyweight_reps' OR (reps IS NOT NULL AND (added_load_kg IS NULL OR added_load_kg BETWEEN 0 AND 1000) AND duration_seconds IS NULL AND distance_km IS NULL))");
            DB::statement("ALTER TABLE workout_sets ADD CONSTRAINT workout_sets_duration_check CHECK (metric_type <> 'duration' OR (duration_seconds BETWEEN 1 AND 86400 AND reps IS NULL))");
            DB::statement("ALTER TABLE workout_sets ADD CONSTRAINT workout_sets_distance_duration_check CHECK (metric_type <> 'distance_duration' OR (duration_seconds BETWEEN 1 AND 86400 AND distance_km BETWEEN 0 AND 1000 AND reps IS NULL))");

            DB::statement('ALTER TABLE workout_day_exercises ADD CONSTRAINT workout_day_exercises_reps_check CHECK ((target_reps_min IS NULL AND target_reps_max IS NULL) OR (target_reps_min BETWEEN 1 AND 100 AND target_reps_max BETWEEN 1 AND 100 AND target_reps_min <= target_reps_max))');
            DB::statement('ALTER TABLE workout_day_exercises ADD CONSTRAINT workout_day_exercises_duration_check CHECK (target_duration_seconds IS NULL OR target_duration_seconds BETWEEN 1 AND 86400)');
            DB::statement('ALTER TABLE workout_day_exercises ADD CONSTRAINT workout_day_exercises_distance_check CHECK (target_distance_km IS NULL OR target_distance_km BETWEEN 0 AND 1000)');
        }
    }

    public function down(): void
    {
        $pgsql = DB::getDriverName() === 'pgsql';

        // Restoring NOT NULL is only safe when no row relies on the new nullability.
        $nullTargets = DB::table('workout_day_exercises')
            ->where(fn ($query) => $query->whereNull('target_reps_min')->orWhereNull('target_reps_max'))
            ->exists();

        if ($nullTargets || DB::table('workout_sets')->whereNull('reps')->exists()) {
            throw new RuntimeException('Cannot roll back: rows with NULL reps or NULL target reps exist.');
        }

        if ($pgsql) {
            foreach (['reps', 'metric_type', 'weight_reps', 'bodyweight_reps', 'duration', 'distance_duration'] as $name) {
                DB::statement("ALTER TABLE workout_sets DROP CONSTRAINT IF EXISTS workout_sets_{$name}_check");
            }

            foreach (['reps', 'duration', 'distance'] as $name) {
                DB::statement("ALTER TABLE workout_day_exercises DROP CONSTRAINT IF EXISTS workout_day_exercises_{$name}_check");
            }
        }

        Schema::table('workout_day_exercises', function (Blueprint $table) {
            $table->unsignedSmallInteger('target_reps_min')->nullable(false)->change();
            $table->unsignedSmallInteger('target_reps_max')->nullable(false)->change();
        });

        Schema::table('workout_sets', function (Blueprint $table) {
            $table->unsignedSmallInteger('reps')->nullable(false)->change();
        });

        Schema::table('workout_day_exercises', function (Blueprint $table) {
            $table->dropColumn(['target_duration_seconds', 'target_distance_km']);
        });

        Schema::table('workout_sets', function (Blueprint $table) {
            $table->dropColumn(['metric_type', 'added_load_kg', 'duration_seconds', 'distance_km']);
        });

        if ($pgsql) {
            DB::statement('ALTER TABLE workout_sets ADD CONSTRAINT workout_sets_reps_check CHECK (reps BETWEEN 1 AND 1000)');
            DB::statement('ALTER TABLE workout_day_exercises ADD CONSTRAINT workout_day_exercises_reps_check CHECK (target_reps_min BETWEEN 1 AND 100 AND target_reps_max BETWEEN 1 AND 100 AND target_reps_min <= target_reps_max)');
        }
    }
};
