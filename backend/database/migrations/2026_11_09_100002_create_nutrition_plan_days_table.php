<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Days of a nutrition plan: day_of_week 1..7 (Monday..Sunday) or NULL meaning every day. Uniqueness is
 * per active (not soft-deleted) row; the service enforces "one every-day row OR specific days".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nutrition_plan_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('nutrition_plan_id')->constrained('nutrition_plans')->restrictOnDelete();
            $table->unsignedSmallInteger('day_of_week')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['nutrition_plan_id', 'deleted_at'], 'nutrition_plan_days_plan_deleted_index');
        });

        DB::statement('CREATE UNIQUE INDEX nutrition_plan_days_active_day_unique ON nutrition_plan_days (nutrition_plan_id, day_of_week) WHERE deleted_at IS NULL AND day_of_week IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX nutrition_plan_days_active_every_day_unique ON nutrition_plan_days (nutrition_plan_id) WHERE deleted_at IS NULL AND day_of_week IS NULL');

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        // NULL is meaningful for day_of_week (every day), so this CHECK is intentionally NULL-tolerant for that column only.
        DB::statement('ALTER TABLE nutrition_plan_days ADD CONSTRAINT nutrition_plan_days_day_check CHECK (day_of_week IS NULL OR day_of_week BETWEEN 1 AND 7)');
        DB::statement('ALTER TABLE nutrition_plan_days ADD CONSTRAINT nutrition_plan_days_deleted_by_check CHECK (deleted_by IS NULL OR deleted_at IS NOT NULL)');
    }

    public function down(): void
    {
        if (Schema::hasTable('nutrition_plan_days') && DB::table('nutrition_plan_days')->exists()) {
            throw new RuntimeException('Refusing to drop nutrition_plan_days: it holds nutrition history. Export and remove deliberately (owner action) first.');
        }

        Schema::dropIfExists('nutrition_plan_days');
    }
};
