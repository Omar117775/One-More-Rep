<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Text chunks of a knowledge document. `page_start`/`page_end` come only from real extraction (PDF pages) and are NULL
 * for formats without pages. `embedding` is portable text: base64 of packed little-endian float32 (see
 * EmbeddingCodec); a native real[] or pgvector column can be added later without touching this one. On PostgreSQL a
 * GIN full-text index over to_tsvector('simple', content_normalized) serves keyword candidates.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('knowledge_chunks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained('knowledge_documents')->restrictOnDelete();
            $table->unsignedInteger('ordinal');
            $table->unsignedInteger('page_start')->nullable();
            $table->unsignedInteger('page_end')->nullable();
            $table->string('heading', 255)->nullable();
            $table->text('content');
            $table->text('content_normalized');
            $table->unsignedInteger('token_estimate');
            $table->string('content_hash', 64);
            $table->text('embedding')->nullable();
            $table->timestamps();

            $table->unique(['document_id', 'ordinal'], 'knowledge_chunks_document_ordinal_unique');
            $table->index('content_hash', 'knowledge_chunks_content_hash_index');
        });

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement("CREATE INDEX knowledge_chunks_fts ON knowledge_chunks USING gin (to_tsvector('simple', content_normalized))");

        $checks = [
            'ordinal_check' => 'ordinal >= 0',
            'pages_check' => '(page_start IS NULL AND page_end IS NULL) OR (page_start IS NOT NULL AND page_end IS NOT NULL AND page_start >= 1 AND page_end >= page_start)',
            'content_check' => 'char_length(btrim(content)) > 0 AND char_length(btrim(content_normalized)) > 0',
            'token_check' => 'token_estimate >= 1',
            'hash_check' => "content_hash ~ '^[0-9a-f]{64}$'",
        ];

        foreach ($checks as $name => $expression) {
            DB::statement("ALTER TABLE knowledge_chunks ADD CONSTRAINT knowledge_chunks_{$name} CHECK ({$expression})");
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('knowledge_chunks') && DB::table('knowledge_chunks')->exists()) {
            throw new RuntimeException('Refusing to drop knowledge_chunks: the table holds rows.');
        }

        Schema::dropIfExists('knowledge_chunks');
    }
};
