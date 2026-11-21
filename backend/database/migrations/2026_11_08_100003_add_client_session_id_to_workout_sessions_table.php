<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Idempotent session creation: the app sends a client-generated UUID with POST /trainee/sessions so a
 * retried request after a lost response returns the existing session instead of logging a duplicate.
 *
 * Additive: one nullable column plus a unique index. On PostgreSQL the index is partial (non-null keys of
 * live, non-deleted sessions only). down() refuses once any key has been recorded.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workout_sessions', function (Blueprint $table) {
            $table->uuid('client_session_id')->nullable()->after('trainee_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE UNIQUE INDEX workout_sessions_trainee_client_id_unique ON workout_sessions (trainee_id, client_session_id) WHERE client_session_id IS NOT NULL AND deleted_at IS NULL');
        } else {
            Schema::table('workout_sessions', function (Blueprint $table) {
                $table->unique(['trainee_id', 'client_session_id'], 'workout_sessions_trainee_client_id_unique');
            });
        }
    }

    public function down(): void
    {
        if (DB::table('workout_sessions')->whereNotNull('client_session_id')->exists()) {
            throw new RuntimeException('Refusing to drop workout_sessions.client_session_id: idempotency keys are recorded.');
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS workout_sessions_trainee_client_id_unique');
        } else {
            Schema::table('workout_sessions', function (Blueprint $table) {
                $table->dropUnique('workout_sessions_trainee_client_id_unique');
            });
        }

        Schema::table('workout_sessions', function (Blueprint $table) {
            $table->dropColumn('client_session_id');
        });
    }
};
