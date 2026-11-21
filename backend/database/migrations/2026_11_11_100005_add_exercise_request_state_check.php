<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Pins the exercise_requests review state (audit M-E): pending carries no review data; approved has a
 * reviewer, a review time and the created exercise; rejected has a reviewer and review time and no
 * exercise (rejection_reason is required by the service, not the database). Matches
 * ExerciseRequestService::approve()/reject(), the only writers.
 *
 * NOT VALID then VALIDATE (outside the transaction). If existing rows violate it, VALIDATE fails and
 * the migration stops; see docs/database/PRECHECKS_2026_11_11.md. PostgreSQL only; no-op on SQLite.
 */
return new class extends Migration
{
    public $withinTransaction = false;

    private const NAME = 'exercise_requests_state_check';

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::transaction(function (): void {
            DB::statement('ALTER TABLE exercise_requests DROP CONSTRAINT IF EXISTS '.self::NAME);
            DB::statement('ALTER TABLE exercise_requests ADD CONSTRAINT '.self::NAME." CHECK (
                (status = 'pending' AND reviewed_by IS NULL AND reviewed_at IS NULL AND approved_exercise_id IS NULL AND rejection_reason IS NULL)
                OR (status = 'approved' AND reviewed_by IS NOT NULL AND reviewed_at IS NOT NULL AND approved_exercise_id IS NOT NULL)
                OR (status = 'rejected' AND reviewed_by IS NOT NULL AND reviewed_at IS NOT NULL AND approved_exercise_id IS NULL)
            ) NOT VALID");
        });

        DB::statement('ALTER TABLE exercise_requests VALIDATE CONSTRAINT '.self::NAME);
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE exercise_requests DROP CONSTRAINT IF EXISTS '.self::NAME);
    }
};
