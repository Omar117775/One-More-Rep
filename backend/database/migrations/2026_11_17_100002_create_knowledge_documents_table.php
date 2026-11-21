<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One uploaded file (a version) of a knowledge source. Files live on a private disk under a generated name.
 * Uniqueness (partial indexes are created with DB::statement because Laravel has no helper; they work on PostgreSQL and SQLite):
 *   - (source_id, version) is unique;
 *   - (source_id, sha256) is unique among LIVE ORIGINAL uploads (failed and rejected ones are excluded so a file can be
 *     re-uploaded after a failure), so the same file cannot be uploaded twice; a re-index
 *     (reindex_of_id set) legitimately shares the hash of the file it re-embeds;
 *   - at most ONE `indexed` (active) document per source.
 * A source with an approved version is therefore never ambiguous about which version is retrieved.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('knowledge_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('source_id')->constrained('knowledge_sources')->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->foreignId('reindex_of_id')->nullable()->constrained('knowledge_documents')->restrictOnDelete();
            $table->string('original_filename', 255);
            $table->string('storage_path', 255);
            $table->string('sha256', 64);
            $table->string('mime', 100);
            $table->unsignedBigInteger('byte_size');
            $table->unsignedInteger('page_count')->nullable();
            $table->string('status', 16)->default('uploaded');
            $table->string('error', 120)->nullable();
            $table->string('embedding_model', 100)->nullable();
            $table->unsignedSmallInteger('embedding_dims')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('extracted_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('indexed_at')->nullable();
            $table->timestamp('superseded_at')->nullable();
            $table->timestamps();

            $table->unique(['source_id', 'version'], 'knowledge_documents_source_version_unique');
            $table->index(['source_id', 'status'], 'knowledge_documents_source_status_index');
        });

        DB::statement("CREATE UNIQUE INDEX knowledge_documents_source_sha_unique ON knowledge_documents (source_id, sha256) WHERE reindex_of_id IS NULL AND status NOT IN ('failed', 'rejected')");
        DB::statement("CREATE UNIQUE INDEX knowledge_documents_one_indexed_per_source ON knowledge_documents (source_id) WHERE status = 'indexed'");

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $checks = [
            'status_check' => "status IS NOT NULL AND status IN ('uploaded', 'extracted', 'pending_review', 'indexing', 'indexed', 'failed', 'superseded', 'rejected')",
            'version_check' => 'version >= 1',
            'sha_check' => "sha256 ~ '^[0-9a-f]{64}$'",
            'size_check' => 'byte_size > 0',
            'pages_check' => 'page_count IS NULL OR page_count >= 1',
            'dims_check' => 'embedding_dims IS NULL OR embedding_dims > 0',
            'error_check' => "error IS NULL OR status = 'failed'",
            'indexed_check' => "status <> 'indexed' OR (indexed_at IS NOT NULL AND embedding_model IS NOT NULL AND embedding_dims IS NOT NULL AND reviewed_by IS NOT NULL)",
            'superseded_check' => "(status = 'superseded') = (superseded_at IS NOT NULL)",
            'review_check' => '(reviewed_by IS NULL) = (reviewed_at IS NULL)',
        ];

        foreach ($checks as $name => $expression) {
            DB::statement("ALTER TABLE knowledge_documents ADD CONSTRAINT knowledge_documents_{$name} CHECK ({$expression})");
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('knowledge_documents') && DB::table('knowledge_documents')->exists()) {
            throw new RuntimeException('Refusing to drop knowledge_documents: the table holds rows.');
        }

        Schema::dropIfExists('knowledge_documents');
    }
};
