<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ingredients of a recipe food. The recipe's per-100 g values are computed by the Nutrition Engine and stored on
 * the foods row as a snapshot (data_quality = calculated). The service guarantees the recipe row is kind=recipe and
 * the ingredient is not a recipe (so recipes can never be cyclic); the DB guarantees positive grams and no self use.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recipe_ingredients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recipe_id')->constrained('foods')->cascadeOnDelete();
            $table->foreignId('ingredient_id')->constrained('foods')->restrictOnDelete();
            $table->decimal('grams', 8, 2);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['recipe_id', 'ingredient_id'], 'recipe_ingredients_unique');
            $table->index('ingredient_id', 'recipe_ingredients_ingredient_index');
        });

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE recipe_ingredients ADD CONSTRAINT recipe_ingredients_grams_check CHECK (grams IS NOT NULL AND grams > 0 AND grams <= 100000)');
        DB::statement('ALTER TABLE recipe_ingredients ADD CONSTRAINT recipe_ingredients_not_self_check CHECK (recipe_id <> ingredient_id)');
    }

    public function down(): void
    {
        if (Schema::hasTable('recipe_ingredients') && DB::table('recipe_ingredients')->exists()) {
            throw new RuntimeException('Refusing to drop recipe_ingredients: the table holds rows.');
        }

        Schema::dropIfExists('recipe_ingredients');
    }
};
