<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Named portions ("1 cup = 240 g"). A portion exists only when sourced: either a source_ref (e.g. the USDA
 * portion id) or a non-blank source_note. Soft deleted so log entries that reference one stay valid.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('food_portions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('food_id')->constrained('foods')->cascadeOnDelete();
            $table->string('name_en', 120);
            $table->string('name_ar', 120)->nullable();
            $table->decimal('grams', 8, 2);
            $table->boolean('is_default')->default(false);
            $table->string('source', 24);
            $table->string('source_ref', 64)->nullable();
            $table->string('source_note', 500)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['food_id', 'source_ref'], 'food_portions_source_ref_unique');
            $table->index('food_id', 'food_portions_food_index');
        });

        // At most one live default portion per food (partial unique index; SQLite supports it too).
        DB::statement('CREATE UNIQUE INDEX food_portions_one_default ON food_portions (food_id) WHERE is_default AND deleted_at IS NULL');

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $checks = [
            'grams_check' => 'grams IS NOT NULL AND grams > 0 AND grams <= 20000',
            'source_check' => "source IS NOT NULL AND source IN ('usda_fdc', 'admin', 'owner_dataset')",
            'name_check' => 'char_length(btrim(name_en)) > 0 AND (name_ar IS NULL OR char_length(btrim(name_ar)) > 0)',
            'sourced_check' => 'source_ref IS NOT NULL OR (source_note IS NOT NULL AND char_length(btrim(source_note)) > 0)',
        ];

        foreach ($checks as $name => $expression) {
            DB::statement("ALTER TABLE food_portions ADD CONSTRAINT food_portions_{$name} CHECK ({$expression})");
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('food_portions') && DB::table('food_portions')->exists()) {
            throw new RuntimeException('Refusing to drop food_portions: the table holds rows.');
        }

        Schema::dropIfExists('food_portions');
    }
};
