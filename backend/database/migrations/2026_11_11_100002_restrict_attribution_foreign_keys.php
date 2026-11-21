<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Attribution columns must not lose the "who" (audit M-B): ON DELETE SET NULL becomes RESTRICT on
 * audit_logs.actor_user_id, exercise_requests.reviewed_by, workout_assignments.assigned_by and deleted_by
 * on the soft-deletable training and nutrition tables. exercises.created_by stays SET NULL (library
 * content outlives its author). No audit_logs trigger is added here. down() restores SET NULL.
 *
 * The constraint name is looked up in pg_constraint (never assumed). Each FK is dropped and re-added
 * with the same name NOT VALID inside one transaction (no window without the FK), then VALIDATEd
 * outside it. Existing rows already satisfy the FK, so VALIDATE cannot fail on data. No-op on SQLite.
 */
return new class extends Migration
{
    public $withinTransaction = false;

    /** @var array<int, array{0: string, 1: string}> table, column */
    private const COLUMNS = [
        ['audit_logs', 'actor_user_id'],
        ['exercise_requests', 'reviewed_by'],
        ['workout_assignments', 'assigned_by'],
        ['workout_sessions', 'deleted_by'],
        ['cardio_sessions', 'deleted_by'],
        ['body_measurements', 'deleted_by'],
        ['nutrition_plans', 'deleted_by'],
        ['nutrition_plan_days', 'deleted_by'],
        ['nutrition_meals', 'deleted_by'],
        ['nutrition_items', 'deleted_by'],
    ];

    public function up(): void
    {
        $this->apply('RESTRICT');
    }

    public function down(): void
    {
        $this->apply('SET NULL');
    }

    private function apply(string $rule): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $changed = [];

        foreach (self::COLUMNS as [$table, $column]) {
            $name = $this->constraintName($table, $column);

            DB::transaction(function () use ($table, $column, $name, $rule): void {
                DB::statement("ALTER TABLE {$table} DROP CONSTRAINT {$name}");
                DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} FOREIGN KEY ({$column}) REFERENCES users (id) ON DELETE {$rule} NOT VALID");
            });

            $changed[] = [$table, $name];
        }

        foreach ($changed as [$table, $name]) {
            DB::statement("ALTER TABLE {$table} VALIDATE CONSTRAINT {$name}");
        }
    }

    private function constraintName(string $table, string $column): string
    {
        $row = DB::selectOne(
            "SELECT c.conname FROM pg_constraint c
             JOIN pg_attribute a ON a.attrelid = c.conrelid AND a.attnum = c.conkey[1]
             WHERE c.contype = 'f' AND c.conrelid = ?::regclass AND c.confrelid = 'users'::regclass
               AND array_length(c.conkey, 1) = 1 AND a.attname = ?",
            [$table, $column]
        );

        if ($row === null) {
            throw new RuntimeException("No foreign key from {$table}.{$column} to users was found.");
        }

        return $row->conname;
    }
};
