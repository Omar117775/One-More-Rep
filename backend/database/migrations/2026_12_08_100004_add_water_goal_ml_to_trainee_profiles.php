<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Daily water goal in ml. NULL means "use the default" (config nutrition.water.default_goal_ml). Additive. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trainee_profiles', function (Blueprint $table) {
            $table->unsignedSmallInteger('water_goal_ml')->nullable();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE trainee_profiles ADD CONSTRAINT trainee_profiles_water_goal_check CHECK (water_goal_ml IS NULL OR water_goal_ml BETWEEN 500 AND 8000)');
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('trainee_profiles', 'water_goal_ml') && DB::table('trainee_profiles')->whereNotNull('water_goal_ml')->exists()) {
            throw new RuntimeException('Refusing to drop trainee_profiles.water_goal_ml: trainees have set a goal.');
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE trainee_profiles DROP CONSTRAINT IF EXISTS trainee_profiles_water_goal_check');
        }

        Schema::table('trainee_profiles', function (Blueprint $table) {
            $table->dropColumn('water_goal_ml');
        });
    }
};
