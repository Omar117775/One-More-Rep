<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** @var list<string> */
    private array $tables = ['workout_sessions', 'cardio_sessions', 'body_measurements'];

    /**
     * Trainee deletes become soft deletes (PRODUCT_DECISIONS_R1 #18).
     */
    public function up(): void
    {
        foreach ($this->tables as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                $table->softDeletes();
                $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
                $table->index(['trainee_id', 'deleted_at'], "{$name}_trainee_deleted_at_index");
            });

            if (DB::getDriverName() === 'pgsql') {
                DB::statement("ALTER TABLE {$name} ADD CONSTRAINT {$name}_deleted_by_check CHECK (deleted_by IS NULL OR deleted_at IS NOT NULL)");
            }
        }
    }

    public function down(): void
    {
        // Dropping deleted_at would silently resurrect soft-deleted history and lose who deleted it.
        foreach ($this->tables as $name) {
            if (DB::table($name)->whereNotNull('deleted_at')->exists()) {
                throw new RuntimeException("Refusing to drop soft-delete columns: {$name} contains soft-deleted rows.");
            }
        }

        foreach ($this->tables as $name) {
            if (DB::getDriverName() === 'pgsql') {
                DB::statement("ALTER TABLE {$name} DROP CONSTRAINT IF EXISTS {$name}_deleted_by_check");
            }

            Schema::table($name, function (Blueprint $table) use ($name) {
                $table->dropIndex("{$name}_trainee_deleted_at_index");
                $table->dropConstrainedForeignId('deleted_by');
                $table->dropSoftDeletes();
            });
        }
    }
};
