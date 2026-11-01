<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Links an actual cardio session to the planned item and schedule entry it fulfils
     * (PRODUCT_DECISIONS_R1 #4). One live session per (entry, item) prevents duplicates.
     */
    public function up(): void
    {
        Schema::table('cardio_sessions', function (Blueprint $table) {
            $table->foreignId('workout_day_cardio_item_id')->nullable()->constrained('workout_day_cardio_items')->nullOnDelete();
            $table->foreignId('schedule_entry_id')->nullable()->constrained('schedule_entries')->nullOnDelete();
        });

        DB::statement('CREATE UNIQUE INDEX cardio_sessions_planned_unique ON cardio_sessions (schedule_entry_id, workout_day_cardio_item_id) WHERE schedule_entry_id IS NOT NULL AND workout_day_cardio_item_id IS NOT NULL AND deleted_at IS NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS cardio_sessions_planned_unique');

        Schema::table('cardio_sessions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('schedule_entry_id');
            $table->dropConstrainedForeignId('workout_day_cardio_item_id');
        });
    }
};
