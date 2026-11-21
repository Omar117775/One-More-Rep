<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Status 'rejected': a rejected curated alias is kept as a tombstone (with reviewer and time) so that re-importing the
 * curated list never brings it back. PostgreSQL: the status CHECK is re-created to allow it (SQLite has no CHECK).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE food_aliases DROP CONSTRAINT IF EXISTS food_aliases_status_check');
        DB::statement("ALTER TABLE food_aliases ADD CONSTRAINT food_aliases_status_check CHECK (status IS NOT NULL AND status IN ('pending', 'approved', 'rejected'))");
    }

    public function down(): void
    {
        if (DB::table('food_aliases')->where('status', 'rejected')->exists()) {
            throw new RuntimeException('Refusing to remove the rejected alias status: rejected aliases exist.');
        }

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE food_aliases DROP CONSTRAINT IF EXISTS food_aliases_status_check');
        DB::statement("ALTER TABLE food_aliases ADD CONSTRAINT food_aliases_status_check CHECK (status IS NOT NULL AND status IN ('pending', 'approved'))");
    }
};
