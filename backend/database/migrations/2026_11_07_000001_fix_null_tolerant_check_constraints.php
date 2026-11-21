<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Tightens four PostgreSQL CHECK constraints that let NULLs through.
 *
 * `col BETWEEN a AND b` on a NULL column evaluates to NULL, and a CHECK that evaluates to NULL passes,
 * so intended-invalid rows (duration set without duration, distance set without distance, a rep range
 * with only one bound, a discount without amount/percent) were accepted. Found by the PostgreSQL
 * integration suite on 2026-11-02.
 *
 * Additive and data-preserving: each constraint is re-created NOT VALID (enforced on new writes
 * immediately, no table scan) and then VALIDATEd (full scan under SHARE UPDATE EXCLUSIVE; reads and
 * writes continue). If VALIDATE fails because existing rows violate the rule, the migration stops,
 * the NOT VALID constraint remains enforced for new rows, and nothing is modified — fix the data
 * (see docs/database/CHECK_CONSTRAINT_NULL_FIX.md) and re-run. down() restores the previous, weaker
 * definitions, which can never fail validation. No-op on SQLite.
 */
return new class extends Migration
{
    public $withinTransaction = false;

    /** @return array<int, array{table: string, name: string, new: string, old: string}> */
    private function constraints(): array
    {
        return [
            [
                'table' => 'workout_sets',
                'name' => 'workout_sets_duration_check',
                'new' => "metric_type <> 'duration' OR (duration_seconds IS NOT NULL AND duration_seconds BETWEEN 1 AND 86400 AND reps IS NULL)",
                'old' => "metric_type <> 'duration' OR (duration_seconds BETWEEN 1 AND 86400 AND reps IS NULL)",
            ],
            [
                'table' => 'workout_sets',
                'name' => 'workout_sets_distance_duration_check',
                'new' => "metric_type <> 'distance_duration' OR (duration_seconds IS NOT NULL AND duration_seconds BETWEEN 1 AND 86400 AND distance_km IS NOT NULL AND distance_km BETWEEN 0 AND 1000 AND reps IS NULL)",
                'old' => "metric_type <> 'distance_duration' OR (duration_seconds BETWEEN 1 AND 86400 AND distance_km BETWEEN 0 AND 1000 AND reps IS NULL)",
            ],
            [
                'table' => 'workout_day_exercises',
                'name' => 'workout_day_exercises_reps_check',
                'new' => '(target_reps_min IS NULL AND target_reps_max IS NULL) OR (target_reps_min IS NOT NULL AND target_reps_max IS NOT NULL AND target_reps_min BETWEEN 1 AND 100 AND target_reps_max BETWEEN 1 AND 100 AND target_reps_min <= target_reps_max)',
                'old' => '(target_reps_min IS NULL AND target_reps_max IS NULL) OR (target_reps_min BETWEEN 1 AND 100 AND target_reps_max BETWEEN 1 AND 100 AND target_reps_min <= target_reps_max)',
            ],
            [
                'table' => 'discounts',
                'name' => 'discounts_value_check',
                'new' => "(type = 'fixed' AND amount_minor IS NOT NULL AND amount_minor > 0 AND currency IS NOT NULL AND currency ~ '^[A-Z]{3}$' AND percent_bp IS NULL) OR (type = 'percent' AND percent_bp IS NOT NULL AND percent_bp BETWEEN 1 AND 10000 AND amount_minor IS NULL AND currency IS NULL)",
                'old' => "(type = 'fixed' AND amount_minor > 0 AND currency ~ '^[A-Z]{3}$' AND percent_bp IS NULL) OR (type = 'percent' AND percent_bp BETWEEN 1 AND 10000 AND amount_minor IS NULL AND currency IS NULL)",
            ],
        ];
    }

    public function up(): void
    {
        $this->apply('new');
    }

    public function down(): void
    {
        $this->apply('old');
    }

    private function apply(string $definition): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach ($this->constraints() as $constraint) {
            // Drop + re-add together so there is never a window without the constraint.
            DB::transaction(function () use ($constraint, $definition): void {
                DB::statement("ALTER TABLE {$constraint['table']} DROP CONSTRAINT IF EXISTS {$constraint['name']}");
                DB::statement("ALTER TABLE {$constraint['table']} ADD CONSTRAINT {$constraint['name']} CHECK ({$constraint[$definition]}) NOT VALID");
            });

            DB::statement("ALTER TABLE {$constraint['table']} VALIDATE CONSTRAINT {$constraint['name']}");
        }
    }
};
