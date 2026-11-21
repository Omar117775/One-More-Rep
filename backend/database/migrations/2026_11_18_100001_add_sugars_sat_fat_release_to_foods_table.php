<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Additive (owner-approved 2026-11-10): total sugars and saturated fat per 100 g, and the dataset release a record
 * came from (e.g. "FDC Foundation Foods 2026-10-29"). All nullable: NULL means "not reported by the source", never 0.
 * Existing rows and columns are untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('foods', function (Blueprint $table) {
            $table->decimal('sugars_g', 6, 2)->nullable()->after('fiber_g');
            $table->decimal('sat_fat_g', 6, 2)->nullable()->after('sugars_g');
            $table->string('source_release', 64)->nullable()->after('source_license');
        });

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE foods ADD CONSTRAINT foods_sugars_check CHECK (sugars_g IS NULL OR (sugars_g >= 0 AND sugars_g <= 100))');
        DB::statement('ALTER TABLE foods ADD CONSTRAINT foods_sat_fat_check CHECK (sat_fat_g IS NULL OR (sat_fat_g >= 0 AND sat_fat_g <= 100))');
        DB::statement('ALTER TABLE foods ADD CONSTRAINT foods_source_release_check CHECK (source_release IS NULL OR char_length(btrim(source_release)) > 0)');
    }

    public function down(): void
    {
        // Never silently discard imported values.
        if (Schema::hasTable('foods') && DB::table('foods')->whereNotNull('sugars_g')->orWhereNotNull('sat_fat_g')->orWhereNotNull('source_release')->exists()) {
            throw new RuntimeException('Refusing to drop sugars_g / sat_fat_g / source_release: foods hold values in them.');
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE foods DROP CONSTRAINT IF EXISTS foods_sugars_check');
            DB::statement('ALTER TABLE foods DROP CONSTRAINT IF EXISTS foods_sat_fat_check');
            DB::statement('ALTER TABLE foods DROP CONSTRAINT IF EXISTS foods_source_release_check');
        }

        Schema::table('foods', function (Blueprint $table) {
            $table->dropColumn(['sugars_g', 'sat_fat_g', 'source_release']);
        });
    }
};
