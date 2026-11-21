<?php

namespace Tests\Integration;

use App\Models\User;
use App\Services\Knowledge\Contracts\KnowledgeRetriever;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Concerns\CreatesKnowledge;

/**
 * PostgreSQL-only checks for migrations 2026_11_17_100001..4: CHECKs (including NULL cases), unique and partial unique
 * indexes, the full-text index and its use by the retriever, and the guarded down() methods. Text is synthetic fixture.
 */
class KnowledgeConstraintsTest extends IntegrationTestCase
{
    use CreatesKnowledge;

    private int $seq = 0;

    private function user(): int
    {
        $this->seq++;

        return User::factory()->create(['email' => "kb-pg-{$this->seq}-".uniqid().'@example.com', 'email_verified_at' => now(), 'is_active' => true])->id;
    }

    private function row(array $a = []): array
    {
        return array_merge(['created_at' => now(), 'updated_at' => now()], $a);
    }

    private function source(array $o = []): int
    {
        $this->seq++;

        return DB::table('knowledge_sources')->insertGetId($this->row($o + [
            'title' => "Fixture {$this->seq}", 'publisher' => 'Fixture Press', 'license' => 'Test fixture', 'rights_note' => 'Synthetic.',
            'language' => 'en', 'status' => 'draft',
        ]));
    }

    private function document(int $source, array $o = []): int
    {
        $this->seq++;

        return DB::table('knowledge_documents')->insertGetId($this->row($o + [
            'source_id' => $source, 'version' => $this->seq, 'original_filename' => 'f.txt', 'storage_path' => "knowledge/{$source}/f{$this->seq}.txt",
            'sha256' => hash('sha256', (string) $this->seq), 'mime' => 'text/plain', 'byte_size' => 10, 'status' => 'uploaded',
        ]));
    }

    private function chunk(int $document, array $o = []): int
    {
        $this->seq++;

        return DB::table('knowledge_chunks')->insertGetId($this->row($o + [
            'document_id' => $document, 'ordinal' => $this->seq, 'content' => 'Fixture text', 'content_normalized' => 'fixture text',
            'token_estimate' => 3, 'content_hash' => hash('sha256', (string) $this->seq),
        ]));
    }

    private function assertRejected(callable $callback): void
    {
        try {
            DB::transaction($callback);
            $this->fail('Expected a database constraint violation.');
        } catch (QueryException) {
            $this->assertTrue(true);
        }
    }

    private function assertAccepted(callable $callback): void
    {
        DB::transaction($callback);
        $this->assertTrue(true);
    }

    // ------------------------------------------------------------------ sources

    public function test_source_checks(): void
    {
        $admin = $this->user();

        $this->assertRejected(fn () => $this->source(['language' => 'fr']));
        $this->assertRejected(fn () => $this->source(['language' => null]));
        $this->assertRejected(fn () => $this->source(['status' => 'live']));
        $this->assertRejected(fn () => $this->source(['license' => '   ']));
        $this->assertRejected(fn () => $this->source(['rights_note' => '']));
        $this->assertRejected(fn () => $this->source(['license' => null]));
        // An approved source must record who approved it and when; a draft must not.
        $this->assertRejected(fn () => $this->source(['status' => 'approved']));
        $this->assertRejected(fn () => $this->source(['status' => 'draft', 'approved_by' => $admin, 'approved_at' => now()]));
        $this->assertRejected(fn () => $this->source(['status' => 'retired', 'approved_by' => $admin, 'approved_at' => now()]));
        $this->assertRejected(fn () => $this->source(['status' => 'approved', 'approved_by' => $admin, 'approved_at' => now(), 'retired_at' => now()]));

        $this->assertAccepted(fn () => $this->source());
        $this->assertAccepted(fn () => $this->source(['status' => 'approved', 'approved_by' => $admin, 'approved_at' => now()]));
        $this->assertAccepted(fn () => $this->source(['status' => 'retired', 'approved_by' => $admin, 'approved_at' => now(), 'retired_at' => now()]));
    }

    public function test_deleting_a_user_who_approved_a_source_is_restricted(): void
    {
        $admin = $this->user();
        $this->source(['status' => 'approved', 'approved_by' => $admin, 'approved_at' => now()]);

        $this->assertRejected(fn () => DB::table('users')->where('id', $admin)->delete());
    }

    // ------------------------------------------------------------------ documents

    public function test_document_checks(): void
    {
        $source = $this->source();
        $admin = $this->user();

        $this->assertRejected(fn () => $this->document($source, ['status' => 'live']));
        $this->assertRejected(fn () => $this->document($source, ['version' => 0]));
        $this->assertRejected(fn () => $this->document($source, ['sha256' => 'ABC']));
        $this->assertRejected(fn () => $this->document($source, ['byte_size' => 0]));
        $this->assertRejected(fn () => $this->document($source, ['page_count' => 0]));
        $this->assertRejected(fn () => $this->document($source, ['embedding_dims' => 0]));
        $this->assertRejected(fn () => $this->document($source, ['error' => 'boom', 'status' => 'indexing']));
        $this->assertRejected(fn () => $this->document($source, ['status' => 'indexed']));
        $this->assertRejected(fn () => $this->document($source, ['status' => 'superseded']));
        $this->assertRejected(fn () => $this->document($source, ['status' => 'indexing', 'superseded_at' => now()]));
        $this->assertRejected(fn () => $this->document($source, ['reviewed_by' => $admin]));

        $this->assertAccepted(fn () => $this->document($source, ['status' => 'failed', 'error' => 'embedding_unavailable']));
        $this->assertAccepted(fn () => $this->document($source, ['status' => 'superseded', 'superseded_at' => now()]));
        $this->assertAccepted(fn () => $this->document($source, ['status' => 'indexed', 'indexed_at' => now(), 'embedding_model' => 'bge-m3', 'embedding_dims' => 1024, 'reviewed_by' => $admin, 'reviewed_at' => now()]));
    }

    public function test_version_and_original_hash_are_unique_per_source_but_reindex_may_share_the_hash(): void
    {
        $a = $this->source();
        $b = $this->source();
        $first = $this->document($a, ['version' => 1, 'sha256' => str_repeat('a', 64)]);

        $this->assertRejected(fn () => $this->document($a, ['version' => 1, 'sha256' => str_repeat('b', 64)]));
        $this->assertRejected(fn () => $this->document($a, ['version' => 2, 'sha256' => str_repeat('a', 64)]));
        $this->assertAccepted(fn () => $this->document($b, ['version' => 1, 'sha256' => str_repeat('a', 64)]));
        $this->assertAccepted(fn () => $this->document($a, ['version' => 2, 'sha256' => str_repeat('a', 64), 'reindex_of_id' => $first]));
    }

    public function test_only_one_indexed_document_per_source(): void
    {
        $source = $this->source();
        $other = $this->source();
        $admin = $this->user();
        $indexed = ['status' => 'indexed', 'indexed_at' => now(), 'embedding_model' => 'bge-m3', 'embedding_dims' => 1024, 'reviewed_by' => $admin, 'reviewed_at' => now()];

        $first = $this->document($source, $indexed);
        $this->assertRejected(fn () => $this->document($source, $indexed));
        $this->assertAccepted(fn () => $this->document($other, $indexed));
        $this->assertAccepted(fn () => $this->document($source, ['status' => 'pending_review']));

        // Superseding the old one first, then indexing the new one in the same transaction, is the supported path.
        $this->assertAccepted(function () use ($source, $first, $indexed) {
            DB::table('knowledge_documents')->where('id', $first)->update(['status' => 'superseded', 'superseded_at' => now()]);
            $this->document($source, $indexed);
        });
        $this->assertSame(1, DB::table('knowledge_documents')->where('source_id', $source)->where('status', 'indexed')->count());
    }

    public function test_documents_of_a_source_are_restricted_from_deletion(): void
    {
        $source = $this->source();
        $this->document($source);

        $this->assertRejected(fn () => DB::table('knowledge_sources')->where('id', $source)->delete());
    }

    // ------------------------------------------------------------------ chunks

    public function test_chunk_checks(): void
    {
        $document = $this->document($this->source());

        $this->assertRejected(fn () => $this->chunk($document, ['content' => '   ']));
        $this->assertRejected(fn () => $this->chunk($document, ['content_normalized' => '']));
        $this->assertRejected(fn () => $this->chunk($document, ['token_estimate' => 0]));
        $this->assertRejected(fn () => $this->chunk($document, ['content_hash' => 'xyz']));
        $this->assertRejected(fn () => $this->chunk($document, ['page_start' => 3]));
        $this->assertRejected(fn () => $this->chunk($document, ['page_end' => 3]));
        $this->assertRejected(fn () => $this->chunk($document, ['page_start' => 0, 'page_end' => 1]));
        $this->assertRejected(fn () => $this->chunk($document, ['page_start' => 5, 'page_end' => 4]));
        $this->assertRejected(fn () => $this->chunk($document, ['ordinal' => 9, 'document_id' => 0]));

        $this->assertAccepted(fn () => $this->chunk($document));
        $this->assertAccepted(fn () => $this->chunk($document, ['page_start' => 2, 'page_end' => 3]));
    }

    public function test_chunk_ordinal_is_unique_per_document(): void
    {
        $document = $this->document($this->source());
        $this->chunk($document, ['ordinal' => 0]);

        $this->assertRejected(fn () => $this->chunk($document, ['ordinal' => 0]));
    }

    // ------------------------------------------------------------------ full text search

    public function test_the_gin_full_text_index_exists_and_the_retriever_uses_postgres_full_text(): void
    {
        $this->assertSame(1, DB::table('pg_indexes')->where('indexname', 'knowledge_chunks_fts')->count());
        $this->assertStringContainsString("to_tsvector('simple'::regconfig, content_normalized)", (string) DB::table('pg_indexes')->where('indexname', 'knowledge_chunks_fts')->value('indexdef'));
        $this->assertStringContainsString('gin', (string) DB::table('pg_indexes')->where('indexname', 'knowledge_chunks_fts')->value('indexdef'));

        $this->useFakeEmbedder();
        $admin = $this->user();
        $this->makeActive([
            'Protein supports muscle repair. Eat protein with each meal.',
            'Hydration guidance: water intake across the day.',
            'يساعد البروتين على بناء العضلات بعد التمرين',
        ], [], $admin);
        $retriever = app(KnowledgeRetriever::class);

        $english = $retriever->retrieve('how much protein per meal');
        $this->assertStringContainsString('Protein supports', $english->hits[0]->content);

        // Arabic keyword match (normalized, with the definite article stemmed) and prefix matching of plurals.
        $arabic = $retriever->retrieve('البروتين');
        $this->assertNotEmpty(array_filter($arabic->hits, fn ($h) => str_contains($h->content, 'البروتين')));

        $this->embedder->down = true;
        $degraded = $retriever->retrieve('proteins repair');
        $this->assertTrue($degraded->degraded);
        $this->assertStringContainsString('Protein supports', $degraded->hits[0]->content);

        // Quote and tsquery metacharacters in the query are inert.
        $this->assertSame([], $retriever->retrieve("'; DROP TABLE knowledge_chunks; -- & | ! ( ) :*")->hits);
        $this->assertTrue(DB::table('knowledge_chunks')->exists());
    }

    // ------------------------------------------------------------------ ai_messages column + down() guards

    public function test_ai_messages_knowledge_column_is_json_and_nullable(): void
    {
        $this->assertSame('json', DB::table('information_schema.columns')->where('table_name', 'ai_messages')->where('column_name', 'knowledge')->value('data_type'));
        $this->assertSame('YES', DB::table('information_schema.columns')->where('table_name', 'ai_messages')->where('column_name', 'knowledge')->value('is_nullable'));
    }

    public function test_down_refuses_while_tables_hold_rows(): void
    {
        $document = $this->document($this->source());
        $this->chunk($document);

        foreach (['2026_11_17_100003_create_knowledge_chunks_table', '2026_11_17_100002_create_knowledge_documents_table', '2026_11_17_100001_create_knowledge_sources_table'] as $name) {
            $migration = require database_path("migrations/{$name}.php");

            try {
                $migration->down();
                $this->fail("down() of {$name} must refuse while rows exist.");
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('Refusing', $e->getMessage());
            }
        }

        $this->assertTrue(DB::getSchemaBuilder()->hasTable('knowledge_chunks'));
    }

    public function test_ai_messages_down_refuses_when_knowledge_data_exists(): void
    {
        $user = $this->user();
        $conversation = DB::table('ai_conversations')->insertGetId($this->row(['user_id' => $user]));
        DB::table('ai_messages')->insert(['ai_conversation_id' => $conversation, 'role' => 'assistant', 'content' => 'x', 'kind' => 'text', 'language' => 'en', 'created_at' => now(), 'knowledge' => json_encode(['used' => false, 'reason' => 'no_approved_source', 'degraded' => false, 'sources' => []])]);

        $migration = require database_path('migrations/2026_11_17_100004_add_knowledge_to_ai_messages_table.php');
        $this->expectException(RuntimeException::class);
        $migration->down();
    }
}
