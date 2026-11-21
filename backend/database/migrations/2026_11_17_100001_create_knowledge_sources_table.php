<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Nutrition Knowledge Base (docs/architecture/NUTRITION_KNOWLEDGE_BASE.md): the publication a document comes from.
 * Separate from the food-composition database (no shared tables). A source carries its license and the reason we may
 * use it; only `approved` sources are ever retrieved. Additive; NULL-safe CHECKs on PostgreSQL.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('knowledge_sources', function (Blueprint $table) {
            $table->id();
            $table->string('title', 255);
            $table->string('publisher', 255);
            $table->string('authors', 500)->nullable();
            $table->string('url', 500)->nullable();
            $table->string('license', 255);
            $table->string('rights_note', 1000);
            $table->string('language', 2);
            $table->string('status', 16)->default('draft');
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('retired_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index('status', 'knowledge_sources_status_index');
        });

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $checks = [
            'language_check' => "language IS NOT NULL AND language IN ('en', 'ar')",
            'status_check' => "status IS NOT NULL AND status IN ('draft', 'approved', 'retired')",
            'text_check' => 'char_length(btrim(title)) > 0 AND char_length(btrim(publisher)) > 0 AND char_length(btrim(license)) > 0 AND char_length(btrim(rights_note)) > 0',
            'approval_check' => "(status = 'draft' AND approved_by IS NULL AND approved_at IS NULL) OR (status <> 'draft' AND approved_by IS NOT NULL AND approved_at IS NOT NULL)",
            'retired_check' => "(status = 'retired') = (retired_at IS NOT NULL)",
        ];

        foreach ($checks as $name => $expression) {
            DB::statement("ALTER TABLE knowledge_sources ADD CONSTRAINT knowledge_sources_{$name} CHECK ({$expression})");
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('knowledge_sources') && DB::table('knowledge_sources')->exists()) {
            throw new RuntimeException('Refusing to drop knowledge_sources: the table holds rows.');
        }

        Schema::dropIfExists('knowledge_sources');
    }
};
