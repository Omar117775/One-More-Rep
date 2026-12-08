<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Idempotent creation: the app sends a client-generated UUID (client_entry_id) so a retried POST after a
 * lost response returns the existing body_measurements row instead of recording a duplicate.
 *
 * Additive: one nullable column plus a unique index. On PostgreSQL the index is partial (non-null keys of
 * live, non-deleted rows only). down() refuses once any key has been recorded.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('body_measurements', function (Blueprint $table) {
            $table->uuid('client_entry_id')->nullable()->after('trainee_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE UNIQUE INDEX body_measurements_trainee_client_id_unique ON body_measurements (trainee_id, client_entry_id) WHERE client_entry_id IS NOT NULL AND deleted_at IS NULL');
        } else {
            Schema::table('body_measurements', function (Blueprint $table) {
                $table->unique(['trainee_id', 'client_entry_id'], 'body_measurements_trainee_client_id_unique');
            });
        }
    }

    public function down(): void
    {
        if (DB::table('body_measurements')->whereNotNull('client_entry_id')->exists()) {
            throw new RuntimeException('Refusing to drop body_measurements.client_entry_id: idempotency keys are recorded.');
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS body_measurements_trainee_client_id_unique');
        } else {
            Schema::table('body_measurements', function (Blueprint $table) {
                $table->dropUnique('body_measurements_trainee_client_id_unique');
            });
        }

        Schema::table('body_measurements', function (Blueprint $table) {
            $table->dropColumn('client_entry_id');
        });
    }
};
