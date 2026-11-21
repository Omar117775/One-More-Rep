<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a trainee actually ate. Every entry carries a nutrient SNAPSHOT (the engine's rounded result) plus the
 * per-100 g profile used, so later edits of the foods table never change history and an edit of the amount
 * recomputes from the snapshot, not from the live food. `client_entry_id` makes retries idempotent (unique per
 * user among live rows).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('food_log_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->date('logged_on');
            $table->string('meal', 16);
            $table->foreignId('food_id')->constrained('foods')->restrictOnDelete();
            $table->string('food_name_snapshot', 200);
            $table->decimal('quantity', 8, 2);
            $table->string('unit', 8);
            $table->foreignId('portion_id')->nullable()->constrained('food_portions')->restrictOnDelete();
            $table->string('portion_name_snapshot', 120)->nullable();
            $table->decimal('grams', 9, 2);
            $table->unsignedInteger('kcal');
            $table->decimal('protein_g', 7, 1);
            $table->decimal('carbs_g', 7, 1);
            $table->decimal('fat_g', 7, 1);
            $table->decimal('fiber_g', 7, 1)->nullable();
            $table->unsignedInteger('sodium_mg')->nullable();
            $table->json('per100_snapshot');
            $table->string('data_quality', 16);
            $table->string('confidence', 8);
            $table->string('source', 16);
            $table->uuid('client_entry_id')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'logged_on'], 'food_log_entries_user_date_index');
            $table->index('food_id', 'food_log_entries_food_index');
        });

        DB::statement('CREATE UNIQUE INDEX food_log_entries_user_client_id_unique ON food_log_entries (user_id, client_entry_id) WHERE client_entry_id IS NOT NULL AND deleted_at IS NULL');

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $checks = [
            'meal_check' => "meal IS NOT NULL AND meal IN ('breakfast', 'lunch', 'dinner', 'snack', 'other')",
            'unit_check' => "unit IS NOT NULL AND unit IN ('g', 'portion')",
            'shape_check' => "unit IS NOT NULL AND ((unit = 'g' AND portion_id IS NULL AND portion_name_snapshot IS NULL) OR (unit = 'portion' AND portion_id IS NOT NULL))",
            'quantity_check' => 'quantity IS NOT NULL AND quantity > 0',
            'grams_check' => 'grams IS NOT NULL AND grams > 0',
            'quality_check' => "data_quality IS NOT NULL AND data_quality IN ('measured', 'calculated', 'estimate')",
            'confidence_check' => "confidence IS NOT NULL AND confidence IN ('high', 'medium', 'low')",
            'source_check' => "source IS NOT NULL AND source IN ('manual', 'ai_parsed')",
            'macros_check' => 'kcal IS NOT NULL AND kcal >= 0 AND protein_g >= 0 AND carbs_g >= 0 AND fat_g >= 0 AND (fiber_g IS NULL OR fiber_g >= 0) AND (sodium_mg IS NULL OR sodium_mg >= 0)',
            'name_check' => 'char_length(btrim(food_name_snapshot)) > 0',
        ];

        foreach ($checks as $name => $expression) {
            DB::statement("ALTER TABLE food_log_entries ADD CONSTRAINT food_log_entries_{$name} CHECK ({$expression})");
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('food_log_entries') && DB::table('food_log_entries')->exists()) {
            throw new RuntimeException('Refusing to drop food_log_entries: the table holds rows.');
        }

        Schema::dropIfExists('food_log_entries');
    }
};
