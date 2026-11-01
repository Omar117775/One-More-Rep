<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Trainee-owned programs (PRODUCT_DECISIONS_R1 #2): private to the owning trainee.
     * Exactly one of coach_id / trainee_owner_id is set, matching owner_type.
     */
    public function up(): void
    {
        Schema::table('workout_programs', function (Blueprint $table) {
            $table->string('owner_type', 16)->default('coach')->after('id');
            $table->foreignId('trainee_owner_id')->nullable()->after('coach_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('coach_id')->nullable()->change();
            $table->index(['trainee_owner_id', 'is_active'], 'workout_programs_trainee_owner_active_index');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE workout_programs ADD CONSTRAINT workout_programs_owner_check CHECK ((owner_type = 'coach' AND coach_id IS NOT NULL AND trainee_owner_id IS NULL) OR (owner_type = 'trainee' AND trainee_owner_id IS NOT NULL AND coach_id IS NULL))");
        }
    }

    public function down(): void
    {
        if (DB::table('workout_programs')->where('owner_type', 'trainee')->exists()) {
            throw new RuntimeException('Refusing to drop ownership columns: trainee-owned programs exist.');
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE workout_programs DROP CONSTRAINT IF EXISTS workout_programs_owner_check');
        }

        Schema::table('workout_programs', function (Blueprint $table) {
            $table->dropIndex('workout_programs_trainee_owner_active_index');
            $table->dropConstrainedForeignId('trainee_owner_id');
            $table->dropColumn('owner_type');
            $table->foreignId('coach_id')->nullable(false)->change();
        });
    }
};
