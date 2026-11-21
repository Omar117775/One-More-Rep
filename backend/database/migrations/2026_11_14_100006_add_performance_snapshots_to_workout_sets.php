<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M6: performance snapshots (owner decision J). A logged set carries the exercise name, the trainee and the
 * time it was performed, so history is never rewritten by plan or exercise edits. Sessions snapshot the
 * program name. History is backfilled in id chunks (performed_at is approximated by the session start).
 * The columns stay nullable here; M8 (database/deferred_migrations) makes them NOT NULL once the code that
 * writes the snapshots is deployed and verified. All CHECKs are NULL-safe.
 */
return new class extends Migration
{
    private const CHUNK = 5000;

    public function up(): void
    {
        Schema::table('workout_sets', function (Blueprint $table) {
            // Plain column: a constrained column would rebuild the table on SQLite (FK added with raw SQL on PostgreSQL).
            $table->unsignedBigInteger('trainee_id')->nullable();
            $table->string('exercise_name_snapshot', 255)->nullable();
            $table->timestamp('performed_at')->nullable();
            $table->string('notes', 500)->nullable();
            $table->unsignedInteger('revision_count')->default(0);
        });

        Schema::table('workout_sessions', function (Blueprint $table) {
            $table->string('program_name_snapshot', 255)->nullable();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE workout_sets ADD CONSTRAINT workout_sets_trainee_id_foreign FOREIGN KEY (trainee_id) REFERENCES users (id) ON DELETE RESTRICT');
            DB::statement('ALTER TABLE workout_sets ADD CONSTRAINT workout_sets_notes_check CHECK (notes IS NULL OR char_length(notes) <= 500)');
            DB::statement('ALTER TABLE workout_sets ADD CONSTRAINT workout_sets_revision_count_check CHECK (revision_count IS NOT NULL AND revision_count >= 0)');
            DB::statement('ALTER TABLE workout_sets ADD CONSTRAINT workout_sets_name_snapshot_check CHECK (exercise_name_snapshot IS NULL OR char_length(btrim(exercise_name_snapshot)) > 0)');
            DB::statement('ALTER TABLE workout_sessions ADD CONSTRAINT workout_sessions_program_name_snapshot_check CHECK (program_name_snapshot IS NULL OR char_length(btrim(program_name_snapshot)) > 0)');
        }

        $this->backfill();

        DB::statement('CREATE INDEX workout_sets_history_index ON workout_sets (trainee_id, exercise_id, performed_at DESC) WHERE is_completed');
        DB::statement('CREATE INDEX workout_sets_comparison_index ON workout_sets (trainee_id, exercise_id, metric_type, weight_kg, performed_at) WHERE is_completed');
    }

    /** Chunked by primary key so a large history never runs as one long statement. */
    private function backfill(): void
    {
        $bounds = DB::table('workout_sets')->selectRaw('MIN(id) as low, MAX(id) as high')->first();

        if ($bounds !== null && $bounds->low !== null) {
            for ($from = (int) $bounds->low; $from <= (int) $bounds->high; $from += self::CHUNK) {
                DB::update(
                    'UPDATE workout_sets SET
                        exercise_name_snapshot = (SELECT exercises.name FROM exercises WHERE exercises.id = workout_sets.exercise_id),
                        trainee_id = (SELECT workout_sessions.trainee_id FROM workout_sessions WHERE workout_sessions.id = workout_sets.workout_session_id),
                        performed_at = (SELECT workout_sessions.started_at FROM workout_sessions WHERE workout_sessions.id = workout_sets.workout_session_id)
                    WHERE id >= ? AND id < ? AND exercise_name_snapshot IS NULL',
                    [$from, $from + self::CHUNK],
                );
            }
        }

        $bounds = DB::table('workout_sessions')->selectRaw('MIN(id) as low, MAX(id) as high')->first();

        if ($bounds !== null && $bounds->low !== null) {
            for ($from = (int) $bounds->low; $from <= (int) $bounds->high; $from += self::CHUNK) {
                DB::update(
                    'UPDATE workout_sessions SET program_name_snapshot = (
                        SELECT workout_programs.name FROM workout_assignments
                        JOIN workout_programs ON workout_programs.id = workout_assignments.workout_program_id
                        WHERE workout_assignments.id = workout_sessions.workout_assignment_id
                    ) WHERE id >= ? AND id < ? AND program_name_snapshot IS NULL',
                    [$from, $from + self::CHUNK],
                );
            }
        }
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS workout_sets_comparison_index');
        DB::statement('DROP INDEX IF EXISTS workout_sets_history_index');

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE workout_sessions DROP CONSTRAINT IF EXISTS workout_sessions_program_name_snapshot_check');
            foreach (['name_snapshot_check', 'revision_count_check', 'notes_check', 'trainee_id_foreign'] as $name) {
                DB::statement("ALTER TABLE workout_sets DROP CONSTRAINT IF EXISTS workout_sets_{$name}");
            }
        }

        Schema::table('workout_sessions', function (Blueprint $table) {
            $table->dropColumn('program_name_snapshot');
        });

        Schema::table('workout_sets', function (Blueprint $table) {
            $table->dropColumn(['trainee_id', 'exercise_name_snapshot', 'performed_at', 'notes', 'revision_count']);
        });
    }
};
