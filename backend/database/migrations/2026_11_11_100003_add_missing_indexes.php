<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Indexes for foreign-key columns and hot filters found by the P1 audit (M-C). Every statement is
 * IF NOT EXISTS; nullable link columns get partial indexes. PostgreSQL and SQLite both support
 * partial indexes, so this runs on both. down() drops exactly these indexes.
 */
return new class extends Migration
{
    /** @return array<string, array{0: string, 1: string, 2: string|null}> name => table, columns, predicate */
    private function indexes(): array
    {
        return [
            'payments_relationship_id_index' => ['payments', 'relationship_id', 'relationship_id IS NOT NULL'],
            'payments_plan_id_index' => ['payments', 'plan_id', null],
            'personal_records_exercise_id_index' => ['personal_records', 'exercise_id', null],
            'personal_records_workout_session_id_index' => ['personal_records', 'workout_session_id', null],
            'personal_records_workout_set_id_index' => ['personal_records', 'workout_set_id', null],
            'schedule_entries_workout_assignment_id_index' => ['schedule_entries', 'workout_assignment_id', 'workout_assignment_id IS NOT NULL'],
            'schedule_entries_workout_program_day_id_index' => ['schedule_entries', 'workout_program_day_id', 'workout_program_day_id IS NOT NULL'],
            'cardio_sessions_schedule_entry_id_index' => ['cardio_sessions', 'schedule_entry_id', 'schedule_entry_id IS NOT NULL'],
            'cardio_sessions_workout_day_cardio_item_id_index' => ['cardio_sessions', 'workout_day_cardio_item_id', 'workout_day_cardio_item_id IS NOT NULL'],
            'nutrition_plans_relationship_id_index' => ['nutrition_plans', 'relationship_id', 'relationship_id IS NOT NULL'],
            'audit_logs_created_at_index' => ['audit_logs', 'created_at', null],
            'workout_sessions_trainee_completed_index' => ['workout_sessions', 'trainee_id, completed_at', 'deleted_at IS NULL AND completed_at IS NOT NULL'],
            'subscriptions_plan_id_index' => ['subscriptions', 'plan_id', null],
            'activation_codes_plan_id_index' => ['activation_codes', 'plan_id', null],
            'discounts_plan_id_index' => ['discounts', 'plan_id', null],
            'relationship_services_plan_id_index' => ['relationship_services', 'plan_id', null],
        ];
    }

    public function up(): void
    {
        foreach ($this->indexes() as $name => [$table, $columns, $predicate]) {
            $where = $predicate === null ? '' : " WHERE {$predicate}";
            DB::statement("CREATE INDEX IF NOT EXISTS {$name} ON {$table} ({$columns}){$where}");
        }
    }

    public function down(): void
    {
        foreach (array_keys($this->indexes()) as $name) {
            DB::statement("DROP INDEX IF EXISTS {$name}");
        }
    }
};
