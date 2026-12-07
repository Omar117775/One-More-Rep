<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Exercise search aliases (owner-approved, additive and nullable only, no backfill).
     * aliases / aliases_ar are JSON arrays of strings; aliases_search is derived server-side from both
     * (lowercased English plus normalized Arabic) and is never client-writable. PostgreSQL: array CHECKs and a
     * trigram index for the contains search.
     */
    public function up(): void
    {
        Schema::table('exercises', function (Blueprint $table) {
            $table->json('aliases')->nullable();
            $table->json('aliases_ar')->nullable();
            $table->text('aliases_search')->nullable();
        });

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');
        DB::statement("ALTER TABLE exercises ADD CONSTRAINT exercises_aliases_array_check CHECK (aliases IS NULL OR json_typeof(aliases) = 'array')");
        DB::statement("ALTER TABLE exercises ADD CONSTRAINT exercises_aliases_ar_array_check CHECK (aliases_ar IS NULL OR json_typeof(aliases_ar) = 'array')");
        DB::statement('CREATE INDEX IF NOT EXISTS exercises_aliases_search_trgm ON exercises USING gin (aliases_search gin_trgm_ops)');
    }

    public function down(): void
    {
        // Never lose alias data by rolling back.
        if (Schema::hasColumn('exercises', 'aliases') && DB::table('exercises')
            ->whereNotNull('aliases')->orWhereNotNull('aliases_ar')->orWhereNotNull('aliases_search')->exists()) {
            throw new RuntimeException('Refusing to drop exercise alias columns: they contain data.');
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS exercises_aliases_search_trgm');
            DB::statement('ALTER TABLE exercises DROP CONSTRAINT IF EXISTS exercises_aliases_array_check');
            DB::statement('ALTER TABLE exercises DROP CONSTRAINT IF EXISTS exercises_aliases_ar_array_check');
        }

        Schema::table('exercises', function (Blueprint $table) {
            $table->dropColumn(['aliases', 'aliases_ar', 'aliases_search']);
        });
    }
};
