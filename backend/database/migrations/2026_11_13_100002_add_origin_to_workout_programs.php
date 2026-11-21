<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Spartan AI (P9): marks how a program came to be. `manual` (default, every existing row) or `ai` (adopted from an
 * assistant plan). AI programs are always trainee-owned. Additive; the CHECKs are NULL-safe and PostgreSQL only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workout_programs', function (Blueprint $table) {
            $table->string('origin', 16)->default('manual');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE workout_programs ADD CONSTRAINT workout_programs_origin_check CHECK (origin IS NOT NULL AND origin IN ('manual', 'ai'))");
            DB::statement("ALTER TABLE workout_programs ADD CONSTRAINT workout_programs_ai_owner_check CHECK (origin IS NOT NULL AND (origin = 'manual' OR (origin = 'ai' AND owner_type = 'trainee' AND trainee_owner_id IS NOT NULL)))");
        }
    }

    public function down(): void
    {
        if (DB::table('workout_programs')->where('origin', 'ai')->exists()) {
            throw new RuntimeException('Refusing to drop workout_programs.origin: AI programs exist.');
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE workout_programs DROP CONSTRAINT IF EXISTS workout_programs_ai_owner_check');
            DB::statement('ALTER TABLE workout_programs DROP CONSTRAINT IF EXISTS workout_programs_origin_check');
        }

        Schema::table('workout_programs', function (Blueprint $table) {
            $table->dropColumn('origin');
        });
    }
};
