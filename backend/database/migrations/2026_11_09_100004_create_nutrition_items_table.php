<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Free-form food items. kcal and macros are for the stated quantity (not per 100 g). Totals are computed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nutrition_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('nutrition_meal_id')->constrained('nutrition_meals')->restrictOnDelete();
            $table->string('food_name', 150);
            $table->decimal('quantity', 8, 2);
            $table->string('unit', 16);
            $table->decimal('kcal', 8, 2);
            $table->decimal('protein_g', 8, 2)->default(0);
            $table->decimal('carbs_g', 8, 2)->default(0);
            $table->decimal('fat_g', 8, 2)->default(0);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['nutrition_meal_id', 'deleted_at'], 'nutrition_items_meal_deleted_index');
        });

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $checks = [
            'name_check' => 'food_name IS NOT NULL AND char_length(btrim(food_name)) > 0',
            'unit_check' => "unit IS NOT NULL AND unit IN ('g', 'kg', 'ml', 'l', 'piece', 'cup', 'tbsp', 'tsp', 'serving')",
            'quantity_check' => 'quantity IS NOT NULL AND quantity >= 0',
            'kcal_check' => 'kcal IS NOT NULL AND kcal >= 0',
            'protein_check' => 'protein_g IS NOT NULL AND protein_g >= 0',
            'carbs_check' => 'carbs_g IS NOT NULL AND carbs_g >= 0',
            'fat_check' => 'fat_g IS NOT NULL AND fat_g >= 0',
            'sort_check' => 'sort_order IS NOT NULL AND sort_order BETWEEN 0 AND 100',
            'deleted_by_check' => 'deleted_by IS NULL OR deleted_at IS NOT NULL',
        ];

        foreach ($checks as $name => $expression) {
            DB::statement("ALTER TABLE nutrition_items ADD CONSTRAINT nutrition_items_{$name} CHECK ({$expression})");
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('nutrition_items') && DB::table('nutrition_items')->exists()) {
            throw new RuntimeException('Refusing to drop nutrition_items: it holds nutrition history. Export and remove deliberately (owner action) first.');
        }

        Schema::dropIfExists('nutrition_items');
    }
};
