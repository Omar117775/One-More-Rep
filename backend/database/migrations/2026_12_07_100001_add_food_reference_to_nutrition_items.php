<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "Available meals": an item may reference a food of the food database (and a portion of it) with the grams it
 * stands for. Additive only: existing free-text rows keep NULL in all three columns and stay valid. When food_id is
 * set the backend computes grams and macros from the food; the snapshot columns (food_name, kcal, ...) stay the
 * history, so deleting a food only nulls the reference (nullOnDelete).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nutrition_items', function (Blueprint $table) {
            $table->foreignId('food_id')->nullable()->after('nutrition_meal_id')->constrained('foods')->nullOnDelete();
            $table->foreignId('food_portion_id')->nullable()->after('food_id')->constrained('food_portions')->nullOnDelete();
            $table->decimal('grams', 8, 2)->nullable()->after('unit');

            // "Recent" and "popular" foods are derived from this column.
            $table->index(['food_id', 'deleted_at'], 'nutrition_items_food_deleted_index');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE nutrition_items ADD CONSTRAINT nutrition_items_grams_check CHECK (grams IS NULL OR grams > 0)');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE nutrition_items DROP CONSTRAINT IF EXISTS nutrition_items_grams_check');
        }

        Schema::table('nutrition_items', function (Blueprint $table) {
            $table->dropIndex('nutrition_items_food_deleted_index');
            $table->dropConstrainedForeignId('food_portion_id');
            $table->dropConstrainedForeignId('food_id');
            $table->dropColumn('grams');
        });
    }
};
