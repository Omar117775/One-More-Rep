<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Each exercise has exactly one metric type (PRODUCT_DECISIONS_R1 #3).
     */
    public function up(): void
    {
        Schema::table('exercises', function (Blueprint $table) {
            $table->string('metric_type', 24)->default('weight_reps');
            $table->index('metric_type');
        });

        DB::table('exercises')->where('equipment', 'bodyweight')->update(['metric_type' => 'bodyweight_reps']);

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE exercises ADD CONSTRAINT exercises_metric_type_check CHECK (metric_type IN ('weight_reps', 'bodyweight_reps', 'duration', 'distance_duration'))");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE exercises DROP CONSTRAINT IF EXISTS exercises_metric_type_check');
        }

        Schema::table('exercises', function (Blueprint $table) {
            $table->dropIndex(['metric_type']);
            $table->dropColumn('metric_type');
        });
    }
};
