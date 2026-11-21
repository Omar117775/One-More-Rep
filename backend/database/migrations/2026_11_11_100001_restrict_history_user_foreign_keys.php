<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Training, relationship and achievement history must survive a user delete (audit M-A): the user FKs
 * on these 11 history columns change from ON DELETE CASCADE to RESTRICT, so a raw DELETE FROM users
 * fails (SQLSTATE 23503) instead of wiping history. Account data (user_roles, profiles) stays CASCADE.
 * down() restores CASCADE.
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
        ['coach_trainee_relationships', 'coach_id'],
        ['coach_trainee_relationships', 'trainee_id'],
        ['workout_programs', 'coach_id'],
        ['workout_programs', 'trainee_owner_id'],
        ['workout_assignments', 'trainee_id'],
        ['workout_sessions', 'trainee_id'],
        ['cardio_sessions', 'trainee_id'],
        ['body_measurements', 'trainee_id'],
        ['personal_records', 'trainee_id'],
        ['schedule_entries', 'trainee_id'],
        ['user_achievements', 'user_id'],
    ];

    public function up(): void
    {
        $this->apply('RESTRICT');
    }

    public function down(): void
    {
        $this->apply('CASCADE');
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
