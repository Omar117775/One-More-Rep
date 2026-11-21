<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Food database (owner directive 2026-11-09: Spartan AI nutrition). Per-100 g nutrients, structured provenance
 * and data quality. Numbers come only from here (imports or reviewed admin entries) and from the deterministic
 * Nutrition Engine; nothing is seeded. Additive. On PostgreSQL: pg_trgm plus GIN trigram indexes on the
 * normalized names, and NULL-safe CHECKs (a bare `col BETWEEN` passes on NULL, so nullable columns say so).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('foods', function (Blueprint $table) {
            $table->id();
            $table->string('name_en', 200);
            $table->string('name_ar', 200)->nullable();
            $table->string('name_en_normalized', 200);
            $table->string('name_ar_normalized', 200)->nullable();
            $table->string('kind', 16);
            $table->string('category', 80);
            $table->string('brand', 120)->nullable();
            $table->string('barcode', 14)->nullable()->unique();
            $table->decimal('kcal', 7, 2);
            $table->decimal('protein_g', 6, 2);
            $table->decimal('carbs_g', 6, 2);
            $table->decimal('fat_g', 6, 2);
            $table->decimal('fiber_g', 6, 2)->nullable();
            $table->decimal('sodium_mg', 8, 2)->nullable();
            $table->string('data_quality', 16);
            $table->string('source', 24);
            $table->string('source_ref', 64)->nullable();
            $table->string('source_license', 120)->nullable();
            $table->string('source_note', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['source', 'source_ref'], 'foods_source_ref_unique');
            $table->index(['is_active', 'kind'], 'foods_active_kind_index');
            $table->index('name_en_normalized', 'foods_name_en_normalized_index');
            $table->index('name_ar_normalized', 'foods_name_ar_normalized_index');
        });

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');
        DB::statement('CREATE INDEX foods_name_en_trgm ON foods USING gin (name_en_normalized gin_trgm_ops)');
        DB::statement('CREATE INDEX foods_name_ar_trgm ON foods USING gin (name_ar_normalized gin_trgm_ops)');

        $checks = [
            'kind_check' => "kind IS NOT NULL AND kind IN ('ingredient', 'dish', 'packaged', 'restaurant', 'recipe')",
            'quality_check' => "data_quality IS NOT NULL AND data_quality IN ('measured', 'calculated', 'estimate')",
            'source_check' => "source IS NOT NULL AND source IN ('usda_fdc', 'admin', 'recipe', 'owner_dataset')",
            'kcal_check' => 'kcal IS NOT NULL AND kcal >= 0 AND kcal <= 1000',
            'protein_check' => 'protein_g IS NOT NULL AND protein_g >= 0 AND protein_g <= 100',
            'carbs_check' => 'carbs_g IS NOT NULL AND carbs_g >= 0 AND carbs_g <= 100',
            'fat_check' => 'fat_g IS NOT NULL AND fat_g >= 0 AND fat_g <= 100',
            'fiber_check' => 'fiber_g IS NULL OR (fiber_g >= 0 AND fiber_g <= 100)',
            'sodium_check' => 'sodium_mg IS NULL OR (sodium_mg >= 0 AND sodium_mg <= 40000)',
            'barcode_check' => "barcode IS NULL OR barcode ~ '^[0-9]{8,14}$'",
            'names_check' => 'char_length(btrim(name_en)) > 0 AND char_length(name_en_normalized) > 0 AND (name_ar IS NULL OR char_length(btrim(name_ar)) > 0)',
            'usda_ref_check' => "source <> 'usda_fdc' OR (source_ref IS NOT NULL AND char_length(source_ref) > 0)",
            'admin_note_check' => "source NOT IN ('admin', 'owner_dataset') OR (source_note IS NOT NULL AND char_length(btrim(source_note)) > 0)",
            'recipe_check' => "(kind = 'recipe') = (source = 'recipe') AND (kind <> 'recipe' OR data_quality = 'calculated')",
            'review_check' => '(reviewed_by IS NULL) = (reviewed_at IS NULL)',
        ];

        foreach ($checks as $name => $expression) {
            DB::statement("ALTER TABLE foods ADD CONSTRAINT foods_{$name} CHECK ({$expression})");
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('foods') && DB::table('foods')->exists()) {
            throw new RuntimeException('Refusing to drop foods: the table holds rows.');
        }

        Schema::dropIfExists('foods');
    }
};
