<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Fail-closed default: a food_aliases row inserted without an explicit status is 'pending' (never auto-matched until an
 * admin approves it). The previous default 'approved' only existed to backfill the legacy admin rows. Existing rows are
 * not touched. PostgreSQL only: SQLite (tests) cannot alter a default in place, and every write path sets the status
 * explicitly anyway.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE food_aliases ALTER COLUMN status SET DEFAULT 'pending'");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE food_aliases ALTER COLUMN status SET DEFAULT 'approved'");
        }
    }
};
