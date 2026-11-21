<?php

namespace Tests\Live;

use App\Models\KnowledgeChunk;
use App\Models\KnowledgeDocument;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\Integration\FlowTestCase;

/**
 * Opt-in LIVE check of the whole knowledge-base workflow on the real stack, against the guarded PostgreSQL TEST database
 * (never the development database) and a faked private disk:
 *   admin creates a source (rights recorded) -> source approval -> document upload (pending_review, nothing retrievable)
 *   -> document approval -> real indexing job (sync queue) with bge-m3 -> indexed -> trainee asks Spartan (qwen2.5:3b)
 *   -> sources come from the database with the source metadata; then retiring the source removes it from answers.
 *
 * The document is a SYNTHETIC fixture written for this test and labelled as such; it is not a real publication and is
 * never stored outside the test database. No real document is approved by this test.
 *
 * Run (PowerShell):  $env:OLLAMA_LIVE_TESTS='1'; vendor/bin/phpunit -c phpunit.integration.xml tests/Live/KnowledgeWorkflowLiveTest.php
 */
class KnowledgeWorkflowLiveTest extends FlowTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (getenv('OLLAMA_LIVE_TESTS') !== '1') {
            $this->markTestSkipped('Set OLLAMA_LIVE_TESTS=1 to run the live knowledge workflow test.');
        }

        Storage::fake('local');
        config([
            'ai.provider' => 'ollama', 'ai.ollama.base_url' => 'http://127.0.0.1:11434', 'ai.ollama.model' => 'qwen2.5:3b',
            'ai.ollama.timeout' => 120, 'ai.timeout' => 120, 'ai.turn_deadline' => 240, 'cache.default' => 'array',
            'ai.knowledge.enabled' => true, 'ai.knowledge.embed_model' => 'bge-m3', 'ai.knowledge.dims' => 1024, 'ai.knowledge.query_timeout' => 90,
        ]);
        Cache::flush();
    }

    public function test_upload_review_index_retrieve_and_cite_on_the_real_stack(): void
    {
        $log = fn (string $line) => fwrite(STDERR, "[kb-live] {$line}\n");
        $admin = $this->createSuperAdmin(['email_verified_at' => now()]);
        $this->as($admin);

        // 1. Source with recorded usage rights; approval is a separate, explicit step.
        $source = (int) $this->postJson('/api/v1/admin/knowledge/sources', [
            'title' => 'Synthetic Hydration Fixture', 'publisher' => 'One More Rep test suite', 'license' => 'Test fixture (synthetic)',
            'rights_note' => 'Synthetic text written for this automated test; not a real publication.', 'language' => 'en',
            'url' => 'https://example.test/fixture',
        ])->assertCreated()->assertJsonPath('data.status', 'draft')->json('data.id');
        $this->postJson("/api/v1/admin/knowledge/sources/{$source}/approve")->assertOk()->assertJsonPath('data.status', 'approved');

        // 2. Upload: stored privately, waits for review, nothing retrievable yet.
        $text = "Test fixture. Hydration guidance for training days: drink water regularly through the day and before, during and after exercise.\n\n"
            ."Test fixture. A simple check is pale yellow urine; dark urine suggests drinking more water.\n\n"
            .'Test fixture. Sleep of seven to nine hours supports recovery between training sessions.';
        $upload = $this->post("/api/v1/admin/knowledge/sources/{$source}/documents", ['file' => UploadedFile::fake()->createWithContent('fixture.txt', $text)], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('data.status', 'pending_review');
        $documentId = (int) $upload->json('data.id');
        $this->assertFalse(KnowledgeChunk::query()->active()->exists(), 'nothing is retrievable before approval');

        // 3. Approval -> real indexing job (sync queue) with bge-m3.
        $t = microtime(true);
        $this->postJson("/api/v1/admin/knowledge/documents/{$documentId}/approve")->assertOk();
        $document = KnowledgeDocument::query()->findOrFail($documentId);
        $log('approve+index in '.round(microtime(true) - $t, 1).' s, status='.$document->status->value.', chunks='.$document->chunks()->count());
        $this->assertSame('indexed', $document->status->value);
        $this->assertSame(0, KnowledgeChunk::query()->where('document_id', $documentId)->whereNull('embedding')->count(), 'every chunk embedded');
        $this->assertTrue(KnowledgeChunk::query()->active()->exists());

        // 4. Admin retrieval preview finds the hydration chunk.
        $hits = $this->postJson('/api/v1/admin/knowledge/search', ['q' => 'how much water should I drink when training'])->assertOk()->json('data');
        $log('admin search hits: '.count((array) $hits));
        $this->assertNotEmpty($hits);

        // 5. A subscribed trainee asks Spartan; citations come from the DATABASE, with the source metadata.
        $trainee = $this->createTrainee();
        $this->giveSubscription($trainee, 'active', null, 60);
        $this->as($trainee);
        $conversation = $this->postJson('/api/v1/ai/conversations', [])->assertSuccessful()->json('data.id');
        $t = microtime(true);
        $reply = $this->postJson("/api/v1/ai/conversations/{$conversation}/messages", ['content' => 'How should I drink water on training days?']);
        $log('chat status '.$reply->status().' body '.substr((string) $reply->getContent(), 0, 400));
        $reply->assertSuccessful();
        $log('chat in '.round(microtime(true) - $t, 1).' s, knowledge='.json_encode($reply->json('data.knowledge')).' sources='.json_encode(array_map(fn ($s) => [$s['ref'], $s['source_title'], $s['cited']], (array) $reply->json('data.sources'))));
        $this->assertTrue((bool) $reply->json('data.knowledge.used'));
        $this->assertNotEmpty($reply->json('data.sources'));
        $this->assertSame('Synthetic Hydration Fixture', $reply->json('data.sources.0.source_title'));
        $this->assertSame('Test fixture (synthetic)', $reply->json('data.sources.0.license'));
        $this->assertNotSame('', trim((string) $reply->json('data.content')));

        // 6. Retiring the source removes it from later answers (no stale citations).
        $this->as($admin);
        $this->postJson("/api/v1/admin/knowledge/sources/{$source}/retire")->assertOk();
        $this->as($trainee);
        $after = $this->postJson("/api/v1/ai/conversations/{$conversation}/messages", ['content' => 'How should I drink water on training days?'])->assertSuccessful();
        $log('after retire: knowledge='.json_encode($after->json('data.knowledge')));
        $this->assertSame([], $after->json('data.sources'));
        $this->assertFalse((bool) $after->json('data.knowledge.used'));
    }
}
