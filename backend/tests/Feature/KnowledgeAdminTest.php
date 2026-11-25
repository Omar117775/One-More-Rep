<?php

namespace Tests\Feature;

use App\Enums\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\KnowledgeChunk;
use App\Models\KnowledgeDocument;
use App\Models\KnowledgeSource;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesKnowledge;
use Tests\Concerns\CreatesUsers;
use Tests\Support\PdfFixture;

/** Nutrition Knowledge Base admin API: authorization, upload validation, workflow state machine, audit. Text is synthetic test fixture. */
class KnowledgeAdminTest extends FeatureTestCase
{
    use CreatesKnowledge;
    use CreatesUsers;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->useFakeEmbedder();
        $this->admin = $this->createSuperAdmin();
        Sanctum::actingAs($this->admin);
    }

    private function sourcePayload(array $overrides = []): array
    {
        return $overrides + [
            'title' => 'Synthetic Guide', 'publisher' => 'Fixture Press', 'license' => 'Test fixture (synthetic)',
            'rights_note' => 'Synthetic text written for tests.', 'language' => 'en',
        ];
    }

    private function createSource(bool $approve = true): int
    {
        $id = (int) $this->postJson('/api/v1/admin/knowledge/sources', $this->sourcePayload())->assertCreated()->json('data.id');

        if ($approve) {
            $this->postJson("/api/v1/admin/knowledge/sources/{$id}/approve")->assertOk();
        }

        return $id;
    }

    private function txt(string $content = "Protein fixture paragraph one.\n\nHydration fixture paragraph two.", string $name = 'fixture.txt'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $content);
    }

    /** A real (non-fake) upload: the server detects the type from the content, as in production. */
    private function realFile(string $content, string $name): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'kbt');
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, null, null, true);
    }

    private function upload(int $source, ?UploadedFile $file = null)
    {
        return $this->post("/api/v1/admin/knowledge/sources/{$source}/documents", ['file' => $file ?? $this->txt()], ['Accept' => 'application/json']);
    }

    // ------------------------------------------------------------------ authorization

    public function test_document_upload_is_refused_when_the_server_has_no_persistent_storage(): void
    {
        // Hosted staging (Render free) wipes its disk on every spin-down and redeploy (QA 2026-11-23).
        config(['filesystems.persistent' => false]);
        $source = $this->createSource();

        $this->upload($source)->assertStatus(422)->assertJsonPath('errors.file.0', 'File uploads are disabled on this server because it has no persistent storage.');
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_only_the_super_admin_can_use_the_knowledge_admin_api(): void
    {
        $document = $this->makeActive(['Protein fixture.'], [], $this->admin->id);
        $sourceId = $document->source_id;
        $requests = [
            ['getJson', '/api/v1/admin/knowledge/sources'],
            ['postJson', '/api/v1/admin/knowledge/sources', $this->sourcePayload()],
            ['getJson', "/api/v1/admin/knowledge/sources/{$sourceId}"],
            ['patchJson', "/api/v1/admin/knowledge/sources/{$sourceId}", ['title' => 'Changed title']],
            ['deleteJson', "/api/v1/admin/knowledge/sources/{$sourceId}"],
            ['postJson', "/api/v1/admin/knowledge/sources/{$sourceId}/approve"],
            ['postJson', "/api/v1/admin/knowledge/sources/{$sourceId}/retire"],
            ['postJson', "/api/v1/admin/knowledge/sources/{$sourceId}/documents"],
            ['getJson', "/api/v1/admin/knowledge/documents/{$document->id}"],
            ['getJson', "/api/v1/admin/knowledge/documents/{$document->id}/chunks"],
            ['postJson', "/api/v1/admin/knowledge/documents/{$document->id}/approve"],
            ['postJson', "/api/v1/admin/knowledge/documents/{$document->id}/reject"],
            ['postJson', "/api/v1/admin/knowledge/documents/{$document->id}/reindex"],
            ['postJson', '/api/v1/admin/knowledge/search', ['q' => 'protein']],
        ];

        foreach ([$this->createTrainee(), $this->createCoach()] as $user) {
            Sanctum::actingAs($user);
            foreach ($requests as $request) {
                $this->{$request[0]}($request[1], $request[2] ?? [])->assertForbidden();
            }
        }

        $this->app['auth']->forgetGuards();
        foreach ($requests as $request) {
            $this->{$request[0]}($request[1], $request[2] ?? [])->assertUnauthorized();
        }

        $this->assertSame('indexed', $document->refresh()->status->value);
        $this->assertSame(1, KnowledgeSource::query()->count());
    }

    public function test_web_pages_are_admin_only(): void
    {
        $document = $this->makeActive(['Protein fixture.'], [], $this->admin->id);

        foreach ([$this->createTrainee(), $this->createCoach()] as $user) {
            $this->actingAs($user)->get('/admin/knowledge')->assertForbidden();
            $this->actingAs($user)->get("/admin/knowledge/{$document->source_id}")->assertForbidden();
            $this->actingAs($user)->get("/admin/knowledge/documents/{$document->id}")->assertForbidden();
            $this->actingAs($user)->post("/admin/knowledge/documents/{$document->id}/approve")->assertForbidden();
        }
    }

    // ------------------------------------------------------------------ sources

    public function test_license_and_rights_note_are_required_and_source_starts_as_draft(): void
    {
        $this->postJson('/api/v1/admin/knowledge/sources', $this->sourcePayload(['license' => '']))->assertUnprocessable()->assertJsonValidationErrors('license');
        $this->postJson('/api/v1/admin/knowledge/sources', $this->sourcePayload(['rights_note' => 'short']))->assertUnprocessable()->assertJsonValidationErrors('rights_note');
        $this->postJson('/api/v1/admin/knowledge/sources', $this->sourcePayload(['language' => 'fr']))->assertUnprocessable()->assertJsonValidationErrors('language');
        $this->postJson('/api/v1/admin/knowledge/sources', $this->sourcePayload(['url' => 'javascript:alert(1)']))->assertUnprocessable()->assertJsonValidationErrors('url');

        $this->postJson('/api/v1/admin/knowledge/sources', $this->sourcePayload())->assertCreated()->assertJsonPath('data.status', 'draft');
    }

    public function test_source_lifecycle_update_approve_retire_delete(): void
    {
        $id = $this->createSource(false);

        $this->patchJson("/api/v1/admin/knowledge/sources/{$id}", ['title' => 'Renamed guide'])->assertOk()->assertJsonPath('data.title', 'Renamed guide');
        $this->postJson("/api/v1/admin/knowledge/sources/{$id}/approve")->assertOk()->assertJsonPath('data.status', 'approved');
        $this->postJson("/api/v1/admin/knowledge/sources/{$id}/approve")->assertStatus(409);
        $this->deleteJson("/api/v1/admin/knowledge/sources/{$id}")->assertStatus(409);
        $this->postJson("/api/v1/admin/knowledge/sources/{$id}/retire")->assertOk()->assertJsonPath('data.status', 'retired');
        $this->patchJson("/api/v1/admin/knowledge/sources/{$id}", ['title' => 'Nope again'])->assertStatus(409);
        $this->upload($id)->assertStatus(409);

        $draft = $this->createSource(false);
        $this->deleteJson("/api/v1/admin/knowledge/sources/{$draft}")->assertNoContent();
        $this->assertSoftDeleted('knowledge_sources', ['id' => $draft]);
    }

    // ------------------------------------------------------------------ upload validation

    public function test_upload_extracts_chunks_stores_privately_and_waits_for_review(): void
    {
        $source = $this->createSource();
        $response = $this->upload($source)->assertCreated();

        $response->assertJsonPath('data.status', 'pending_review')->assertJsonPath('data.version', 1)->assertJsonPath('data.chunk_count', 1);
        $this->assertArrayNotHasKey('storage_path', $response->json('data'));

        $document = KnowledgeDocument::query()->firstOrFail();
        $this->assertMatchesRegularExpression('#^knowledge/\d+/[0-9a-f-]{36}\.txt$#', $document->storage_path);
        Storage::disk('local')->assertExists($document->storage_path);
        Storage::disk('public')->assertMissing($document->storage_path);
        $this->assertNull(KnowledgeChunk::query()->firstOrFail()->embedding);
        $this->assertSame('pending_review', $document->status->value);

        // Nothing is retrievable before approval and indexing.
        $this->assertFalse(KnowledgeChunk::query()->active()->exists());
    }

    public function test_upload_rejects_wrong_type_oversize_and_mismatched_content(): void
    {
        $source = $this->createSource();
        config(['ai.knowledge.max_upload_mb' => 1]);

        $this->upload($source, UploadedFile::fake()->createWithContent('notes.exe', 'text'))->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->upload($source, UploadedFile::fake()->createWithContent('notes.docx', 'text'))->assertUnprocessable();
        // A PDF extension with text content, and a text extension with PDF content.
        $this->upload($source, $this->realFile('just text pretending', 'fake.pdf'))->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->upload($source, $this->realFile(PdfFixture::make(['Fixture text']), 'real.txt'))->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->upload($source, UploadedFile::fake()->createWithContent('big.txt', str_repeat('a', 1024 * 1024 + 10)))->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->post("/api/v1/admin/knowledge/sources/{$source}/documents", [], ['Accept' => 'application/json'])->assertUnprocessable();

        $this->assertSame(0, KnowledgeDocument::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_duplicate_file_for_the_same_source_is_rejected_but_allowed_for_another_source(): void
    {
        $a = $this->createSource();
        $b = $this->createSource();

        $this->upload($a)->assertCreated();
        $this->upload($a)->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->upload($b)->assertCreated();

        $this->assertSame(2, KnowledgeDocument::query()->count());
        $this->assertCount(2, Storage::disk('local')->allFiles());
    }

    public function test_pdf_upload_records_real_page_numbers(): void
    {
        $source = $this->createSource();
        $pdf = UploadedFile::fake()->createWithContent('guide.pdf', PdfFixture::make(['Fixture page one about protein.', 'Fixture page two about hydration.']));

        $this->upload($source, $pdf)->assertCreated()->assertJsonPath('data.page_count', 2)->assertJsonPath('data.status', 'pending_review');

        $chunk = KnowledgeChunk::query()->firstOrFail();
        $this->assertSame([1, 2], [$chunk->page_start, $chunk->page_end]);
    }

    public function test_unextractable_file_fails_with_a_short_code_and_cannot_be_approved(): void
    {
        $source = $this->createSource();
        $response = $this->upload($source, $this->txt("   \n  "))->assertCreated();

        $response->assertJsonPath('data.status', 'failed')->assertJsonPath('data.error', 'no_extractable_text');
        $id = $response->json('data.id');
        $this->postJson("/api/v1/admin/knowledge/documents/{$id}/approve")->assertStatus(409);
        $this->postJson("/api/v1/admin/knowledge/documents/{$id}/reject")->assertOk()->assertJsonPath('data.status', 'rejected');
    }

    public function test_html_upload_is_stripped_of_markup(): void
    {
        $source = $this->createSource();
        $html = '<html><body><h1>Title</h1><p>Body about protein.</p><script>steal()</script></body></html>';
        $this->upload($source, UploadedFile::fake()->createWithContent('page.html', $html))->assertCreated();

        $text = KnowledgeChunk::query()->firstOrFail()->content;
        $this->assertStringContainsString('Body about protein.', $text);
        $this->assertStringNotContainsString('steal', $text);
        $this->assertStringNotContainsString('<script', $text);
    }

    // ------------------------------------------------------------------ workflow

    public function test_cannot_index_before_the_source_is_approved(): void
    {
        $source = $this->createSource(false);
        $id = (int) $this->upload($source)->assertCreated()->json('data.id');

        $this->postJson("/api/v1/admin/knowledge/documents/{$id}/approve")->assertStatus(409);
        $this->assertSame('pending_review', KnowledgeDocument::query()->findOrFail($id)->status->value);
        $this->assertSame(0, $this->embedder->calls);
        $this->assertFalse(KnowledgeChunk::query()->active()->exists());
    }

    public function test_approve_indexes_and_makes_the_document_active(): void
    {
        $source = $this->createSource();
        $id = (int) $this->upload($source)->assertCreated()->json('data.id');

        $this->postJson("/api/v1/admin/knowledge/documents/{$id}/approve")->assertOk();

        $document = KnowledgeDocument::query()->findOrFail($id);
        $this->assertSame('indexed', $document->status->value);
        $this->assertSame('fake-embed', $document->embedding_model);
        $this->assertSame(8, $document->embedding_dims);
        $this->assertNotNull($document->indexed_at);
        $this->assertSame(0, KnowledgeChunk::query()->where('document_id', $id)->whereNull('embedding')->count());
        $this->assertTrue(KnowledgeChunk::query()->active()->exists());

        // A second approval is a conflict (it is no longer awaiting review).
        $this->postJson("/api/v1/admin/knowledge/documents/{$id}/approve")->assertStatus(409);
    }

    public function test_a_failed_indexing_run_keeps_the_previous_version_active_and_can_be_retried(): void
    {
        $source = $this->createSource();
        $first = (int) $this->upload($source, $this->txt('Version one about protein.', 'v1.txt'))->assertCreated()->json('data.id');
        $this->postJson("/api/v1/admin/knowledge/documents/{$first}/approve")->assertOk();

        $second = (int) $this->upload($source, $this->txt("Version two about hydration.\n\nMore text about water.", 'v2.txt'))->assertCreated()->json('data.id');
        $this->embedder->down = true;
        $this->postJson("/api/v1/admin/knowledge/documents/{$second}/approve")->assertOk()->assertJsonPath('data.status', 'failed')->assertJsonPath('data.error', 'embedding_unavailable');

        // The old version is untouched and still the only active one.
        $this->assertSame('indexed', KnowledgeDocument::query()->findOrFail($first)->status->value);
        $this->assertSame([$first], KnowledgeChunk::query()->active()->pluck('document_id')->unique()->values()->all());

        // Retry after the service is back.
        $this->embedder->down = false;
        $this->postJson("/api/v1/admin/knowledge/documents/{$second}/approve")->assertOk()->assertJsonPath('data.status', 'indexed');
        $this->assertSame('superseded', KnowledgeDocument::query()->findOrFail($first)->status->value);
        $this->assertNotNull(KnowledgeDocument::query()->findOrFail($first)->superseded_at);
        $this->assertSame([$second], KnowledgeChunk::query()->active()->pluck('document_id')->unique()->values()->all());
        $this->assertSame(1, KnowledgeDocument::query()->where('source_id', $source)->where('status', 'indexed')->count());
    }

    public function test_a_partial_embedding_failure_never_activates_the_new_version(): void
    {
        $source = $this->createSource();
        $first = (int) $this->upload($source, $this->txt('Version one about protein.', 'v1.txt'))->assertCreated()->json('data.id');
        $this->postJson("/api/v1/admin/knowledge/documents/{$first}/approve")->assertOk();

        config(['ai.knowledge.batch_size' => 1, 'ai.knowledge.chunk_target' => 100, 'ai.knowledge.chunk_max' => 200, 'ai.knowledge.chunk_overlap' => 0]);
        $text = implode("\n\n", array_map(fn ($i) => "Paragraph {$i} about protein and water. ".str_repeat('filler ', 20), range(1, 4)));
        $second = (int) $this->upload($source, $this->txt($text, 'v2.txt'))->assertCreated()->json('data.id');
        $this->assertGreaterThan(2, KnowledgeChunk::query()->where('document_id', $second)->count());

        $this->embedder->failAfterBatches = 2; // first batches succeed in this run, then the service dies
        $this->postJson("/api/v1/admin/knowledge/documents/{$second}/approve")->assertOk()->assertJsonPath('data.status', 'failed');

        $this->assertSame('indexed', KnowledgeDocument::query()->findOrFail($first)->status->value);
        $this->assertSame([$first], KnowledgeChunk::query()->active()->pluck('document_id')->unique()->values()->all());
        $this->assertTrue(KnowledgeChunk::query()->where('document_id', $second)->whereNotNull('embedding')->exists());

        // The retry resumes: only the missing chunks are embedded.
        $this->embedder->failAfterBatches = -1;
        $callsBefore = $this->embedder->calls;
        $total = KnowledgeChunk::query()->where('document_id', $second)->count();
        $done = KnowledgeChunk::query()->where('document_id', $second)->whereNotNull('embedding')->count();
        $this->postJson("/api/v1/admin/knowledge/documents/{$second}/approve")->assertOk()->assertJsonPath('data.status', 'indexed');
        $this->assertSame($total - $done, $this->embedder->calls - $callsBefore);
    }

    public function test_reindex_creates_a_new_version_and_supersedes_atomically(): void
    {
        $source = $this->createSource();
        $first = (int) $this->upload($source, $this->txt("Protein text.\n\nWater text.", 'v1.txt'))->assertCreated()->json('data.id');
        $this->postJson("/api/v1/admin/knowledge/documents/{$first}/approve")->assertOk();

        // The embedder changes (a new model): a new run over the same reviewed text.
        config(['ai.knowledge.embed_model' => 'fake-embed-2']);
        $response = $this->postJson("/api/v1/admin/knowledge/documents/{$first}/reindex")->assertStatus(202);
        $newId = (int) $response->json('data.id');

        $new = KnowledgeDocument::query()->findOrFail($newId);
        $this->assertSame('indexed', $new->status->value);
        $this->assertSame(2, $new->version);
        $this->assertSame($first, $new->reindex_of_id);
        $this->assertSame('fake-embed-2', $new->embedding_model);
        $this->assertSame('superseded', KnowledgeDocument::query()->findOrFail($first)->status->value);
        // The old document keeps its own model record (history is not mutated in place).
        $this->assertSame('fake-embed', KnowledgeDocument::query()->findOrFail($first)->embedding_model);
        $this->assertSame(KnowledgeChunk::query()->where('document_id', $first)->count(), KnowledgeChunk::query()->where('document_id', $newId)->count());
        $this->assertSame([$newId], KnowledgeChunk::query()->active()->pluck('document_id')->unique()->values()->all());

        // A superseded document cannot be approved again.
        $this->postJson("/api/v1/admin/knowledge/documents/{$first}/approve")->assertStatus(409);
    }

    public function test_reindex_requires_an_indexed_or_superseded_document_and_an_approved_source(): void
    {
        $source = $this->createSource();
        $pending = (int) $this->upload($source)->assertCreated()->json('data.id');
        $this->postJson("/api/v1/admin/knowledge/documents/{$pending}/reindex")->assertStatus(409);

        $active = $this->makeActive(['Protein fixture.'], [], $this->admin->id);
        $this->postJson("/api/v1/admin/knowledge/sources/{$active->source_id}/retire")->assertOk();
        $this->postJson("/api/v1/admin/knowledge/documents/{$active->id}/reindex")->assertStatus(409);
    }

    public function test_retiring_a_source_removes_its_content_from_retrieval(): void
    {
        $document = $this->makeActive(['Protein fixture text.'], [], $this->admin->id);
        $this->assertTrue(KnowledgeChunk::query()->active()->exists());

        $this->postJson("/api/v1/admin/knowledge/sources/{$document->source_id}/retire")->assertOk();

        $this->assertFalse(KnowledgeChunk::query()->active()->exists());
        $this->postJson('/api/v1/admin/knowledge/search', ['q' => 'protein'])->assertOk()->assertJsonPath('data', [])->assertJsonPath('meta.has_content', false);
    }

    public function test_reject_and_chunk_preview_are_paginated(): void
    {
        $source = $this->createSource();
        config(['ai.knowledge.chunk_target' => 100, 'ai.knowledge.chunk_max' => 200, 'ai.knowledge.chunk_overlap' => 0]);
        $text = implode("\n\n", array_map(fn ($i) => "Paragraph {$i}. ".str_repeat('word ', 30), range(1, 6)));
        $id = (int) $this->upload($source, $this->txt($text))->assertCreated()->json('data.id');

        $this->getJson("/api/v1/admin/knowledge/documents/{$id}/chunks?per_page=2")->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonStructure(['data' => [['id', 'ordinal', 'page_start', 'page_end', 'heading', 'content', 'embedded']], 'meta' => ['total']]);
        $this->postJson("/api/v1/admin/knowledge/documents/{$id}/reject")->assertOk()->assertJsonPath('data.status', 'rejected');
        $this->postJson("/api/v1/admin/knowledge/documents/{$id}/approve")->assertStatus(409);
    }

    public function test_search_endpoint_returns_ranked_chunks(): void
    {
        $this->makeActive(['Protein supports muscle repair. Protein protein.', 'Hydration and water intake across the day.'], [], $this->admin->id);

        $response = $this->postJson('/api/v1/admin/knowledge/search', ['q' => 'how much protein'])->assertOk();

        $response->assertJsonPath('meta.degraded', false)->assertJsonStructure(['data' => [['chunk_id', 'source_id', 'source_title', 'publisher', 'license', 'url', 'document_version', 'page_start', 'page_end', 'heading', 'excerpt', 'score']]]);
        $this->assertStringContainsString('Protein', $response->json('data.0.excerpt'));
        $this->postJson('/api/v1/admin/knowledge/search', ['q' => ''])->assertUnprocessable();
    }

    // ------------------------------------------------------------------ audit

    public function test_audit_entries_never_contain_document_text_or_queries(): void
    {
        $source = $this->createSource();
        $secret = 'ZEBRA-SECRET-PASSAGE-ABOUT-PROTEIN';
        $id = (int) $this->upload($source, $this->txt("{$secret} is a synthetic fixture sentence."))->assertCreated()->json('data.id');
        $this->postJson("/api/v1/admin/knowledge/documents/{$id}/approve")->assertOk();
        $this->postJson('/api/v1/admin/knowledge/search', ['q' => 'QUERY-SECRET-TEXT protein'])->assertOk();
        $this->postJson("/api/v1/admin/knowledge/documents/{$id}/reindex")->assertStatus(202);

        $actions = AuditLog::query()->pluck('action')->all();
        foreach ([AuditAction::KNOWLEDGE_SOURCE_CREATED, AuditAction::KNOWLEDGE_SOURCE_APPROVED, AuditAction::KNOWLEDGE_DOCUMENT_UPLOADED,
            AuditAction::KNOWLEDGE_DOCUMENT_APPROVED, AuditAction::KNOWLEDGE_DOCUMENT_INDEXED, AuditAction::KNOWLEDGE_SEARCHED,
            AuditAction::KNOWLEDGE_DOCUMENT_REINDEX_REQUESTED] as $expected) {
            $this->assertContains($expected->value, $actions);
        }

        $dump = json_encode(AuditLog::query()->get()->map->toArray()->all());
        $this->assertStringNotContainsString($secret, $dump);
        $this->assertStringNotContainsString('QUERY-SECRET-TEXT', $dump);
        $this->assertStringNotContainsString('Synthetic Guide', $dump);
    }

    public function test_failed_indexing_is_audited_with_a_code_only(): void
    {
        $source = $this->createSource();
        $id = (int) $this->upload($source)->assertCreated()->json('data.id');
        $this->embedder->down = true;
        $this->postJson("/api/v1/admin/knowledge/documents/{$id}/approve")->assertOk();

        $log = AuditLog::query()->where('action', AuditAction::KNOWLEDGE_DOCUMENT_INDEX_FAILED->value)->firstOrFail();
        $this->assertSame('embedding_unavailable', $log->metadata['code']);
    }

    // ------------------------------------------------------------------ web

    public function test_web_pages_render_and_escape_output(): void
    {
        $source = $this->makeSource(['title' => '<script>alert(1)</script> Title', 'status' => 'draft'], $this->admin->id);
        $document = $this->makeDocument($source, ['Chunk <img src=x onerror=alert(1)> text.'], 'pending_review');

        $this->actingAs($this->admin);
        $this->get('/admin/knowledge')->assertOk()->assertDontSee('<script>alert(1)</script>', false)->assertSee('&lt;script&gt;', false);
        $this->get('/admin/knowledge/create')->assertOk();
        $this->get("/admin/knowledge/{$source->id}")->assertOk()->assertDontSee('<script>alert(1)</script>', false);
        $this->get("/admin/knowledge/documents/{$document->id}")->assertOk()->assertDontSee('<img src=x', false)->assertSee('Approve and index');
    }

    public function test_web_workflow_creates_approves_uploads_and_indexes(): void
    {
        $this->actingAs($this->admin);

        $this->post('/admin/knowledge', $this->sourcePayload())->assertRedirect();
        $source = KnowledgeSource::query()->firstOrFail();
        $this->post("/admin/knowledge/{$source->id}/approve")->assertRedirect();
        $this->post("/admin/knowledge/{$source->id}/documents", ['file' => $this->txt()])->assertRedirect();
        $document = KnowledgeDocument::query()->firstOrFail();
        $this->post("/admin/knowledge/documents/{$document->id}/approve")->assertRedirect();

        $this->assertSame('indexed', $document->refresh()->status->value);
        // A conflicting action is shown as a form error, not an error page.
        $this->post("/admin/knowledge/documents/{$document->id}/approve")->assertRedirect()->assertSessionHasErrors('knowledge');
    }
}
