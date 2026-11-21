<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Alternative names (English, Arabic, Egyptian Arabic) pointing at an existing food. `alias_normalized` is written
 * by FoodTextNormalizer, the same normalizer the search uses. PostgreSQL gets a trigram GIN index for fuzzy search.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('food_aliases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('food_id')->constrained('foods')->cascadeOnDelete();
            $table->string('alias', 200);
            $table->string('alias_normalized', 200);
            $table->string('locale', 8);
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['food_id', 'alias_normalized', 'locale'], 'food_aliases_unique');
            $table->index('alias_normalized', 'food_aliases_normalized_index');
        });

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');
        DB::statement('CREATE INDEX food_aliases_normalized_trgm ON food_aliases USING gin (alias_normalized gin_trgm_ops)');
        DB::statement("ALTER TABLE food_aliases ADD CONSTRAINT food_aliases_locale_check CHECK (locale IS NOT NULL AND locale IN ('en', 'ar', 'ar-EG'))");
        DB::statement('ALTER TABLE food_aliases ADD CONSTRAINT food_aliases_text_check CHECK (char_length(btrim(alias)) > 0 AND char_length(alias_normalized) > 0)');
    }

    public function down(): void
    {
        if (Schema::hasTable('food_aliases') && DB::table('food_aliases')->exists()) {
            throw new RuntimeException('Refusing to drop food_aliases: the table holds rows.');
        }

        Schema::dropIfExists('food_aliases');
    }
};
