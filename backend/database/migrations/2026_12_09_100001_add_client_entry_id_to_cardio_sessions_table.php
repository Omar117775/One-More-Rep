<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Idempotent creation: the app sends a client-generated UUID (client_entry_id) so a retried POST after a
 * lost response returns the existing cardio_sessions row instead of recording a duplicate.
 *
 * Additive: one nullable column plus a unique index. On PostgreSQL the index is partial (non-null keys of
 * live, non-deleted rows only). down() refuses once any key has been recorded.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cardio_sessions', function (Blueprint $table) {
            $table->uuid('client_entry_id')->nullable()->after('trainee_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE UNIQUE INDEX cardio_sessions_trainee_client_id_unique ON cardio_sessions (trainee_id, client_entry_id) WHERE client_entry_id IS NOT NULL AND deleted_at IS NULL');
        } else {
            Schema::table('cardio_sessions', function (Blueprint $table) {
                $table->unique(['trainee_id', 'client_entry_id'], 'cardio_sessions_trainee_client_id_unique');
            });
        }
    }

    public function down(): void
    {
        if (DB::table('cardio_sessions')->whereNotNull('client_entry_id')->exists()) {
            throw new RuntimeException('Refusing to drop cardio_sessions.client_entry_id: idempotency keys are recorded.');
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS cardio_sessions_trainee_client_id_unique');
        } else {
            Schema::table('cardio_sessions', function (Blueprint $table) {
                $table->dropUnique('cardio_sessions_trainee_client_id_unique');
            });
        }

        Schema::table('cardio_sessions', function (Blueprint $table) {
            $table->dropColumn('client_entry_id');
        });
    }
};
