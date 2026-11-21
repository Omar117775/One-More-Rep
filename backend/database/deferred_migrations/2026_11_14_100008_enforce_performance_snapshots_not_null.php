<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * M8 (DEFERRED, NOT run by a plain `php artisan migrate`): enforce the performance snapshots of M6.
 *
 * Run it ONLY after the M6 code (WorkoutSet creating hook, WorkoutSessionService::create/update) is deployed and
 * verified, and after checking that no row is missing a snapshot:
 *
 *   SELECT count(*) FROM workout_sets WHERE trainee_id IS NULL OR exercise_name_snapshot IS NULL OR performed_at IS NULL;
 *   SELECT count(*) FROM workout_sessions WHERE program_name_snapshot IS NULL;
 *
 * Command (owner/main session, after a verified backup):
 *   php artisan migrate --path=database/deferred_migrations --realpath=false
 *
 * PostgreSQL: CHECK ... NOT VALID (enforced on new writes at once) then VALIDATE outside the transaction. If any
 * old row violates it VALIDATE fails and nothing is modified; the NOT VALID constraint stays. NULL-safe: each
 * CHECK states IS NOT NULL explicitly. SQLite (tests only) gets no equivalent: the model hook fills the values.
 */
return new class extends Migration
{
    public $withinTransaction = false;

    /** @return array<int, array{0: string, 1: string, 2: string}> table, name, expression */
    public static function checks(): array
    {
        return [
            ['workout_sets', 'workout_sets_trainee_snapshot_required', 'trainee_id IS NOT NULL'],
            ['workout_sets', 'workout_sets_name_snapshot_required', 'exercise_name_snapshot IS NOT NULL'],
            ['workout_sets', 'workout_sets_performed_at_required', 'performed_at IS NOT NULL'],
            ['workout_sessions', 'workout_sessions_program_snapshot_required', 'program_name_snapshot IS NOT NULL'],
        ];
    }

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach (self::checks() as [$table, $name, $expression]) {
            DB::transaction(function () use ($table, $name, $expression): void {
                DB::statement("ALTER TABLE {$table} DROP CONSTRAINT IF EXISTS {$name}");
                DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$expression}) NOT VALID");
            });

            DB::statement("ALTER TABLE {$table} VALIDATE CONSTRAINT {$name}");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach (self::checks() as [$table, $name]) {
            DB::statement("ALTER TABLE {$table} DROP CONSTRAINT IF EXISTS {$name}");
        }
    }
};
