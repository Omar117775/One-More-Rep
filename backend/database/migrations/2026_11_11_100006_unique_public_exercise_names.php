<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Database backstop for the public exercise library (audit M9): at most one public exercise per
 * case-insensitive, trimmed name. The app already checks this under an advisory lock
 * (ExerciseService::lockPublicName). Kept in its own migration so existing duplicates, which make the
 * CREATE fail, cannot block the other P2 migrations; resolve them first
 * (docs/database/PRECHECKS_2026_11_11.md). PostgreSQL only; no-op on SQLite (feature tests there may create same-named public exercises).
 */
return new class extends Migration
{
    private const NAME = 'exercises_public_name_unique';

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS '.self::NAME.' ON exercises (lower(btrim(name))) WHERE is_public');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS '.self::NAME);
    }
};
