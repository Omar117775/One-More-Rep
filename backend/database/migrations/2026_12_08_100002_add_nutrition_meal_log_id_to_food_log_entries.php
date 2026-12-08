<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Links the food log entries created by an "eaten" meal checklist row to that row (undo removes exactly those). Additive. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('food_log_entries', function (Blueprint $table) {
            $table->foreignId('nutrition_meal_log_id')->nullable()->after('client_entry_id')
                ->constrained('nutrition_meal_logs')->restrictOnDelete();
            $table->index('nutrition_meal_log_id', 'food_log_entries_meal_log_index');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('food_log_entries', 'nutrition_meal_log_id')
            && DB::table('food_log_entries')->whereNotNull('nutrition_meal_log_id')->exists()) {
            throw new RuntimeException('Refusing to drop food_log_entries.nutrition_meal_log_id: entries are linked to meal logs.');
        }

        Schema::table('food_log_entries', function (Blueprint $table) {
            $table->dropIndex('food_log_entries_meal_log_index');
            $table->dropConstrainedForeignId('nutrition_meal_log_id');
        });
    }
};
