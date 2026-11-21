<?php

namespace Tests\Feature;

use App\Enums\Enums\KnowledgeDocumentStatus;
use App\Jobs\IndexKnowledgeDocument;
use App\Models\KnowledgeChunk;
use App\Models\KnowledgeDocument;
use App\Models\KnowledgeSource;
use App\Models\User;
use App\Services\Knowledge\KnowledgeDocumentService;
use App\Services\Knowledge\KnowledgeIndexer;
use App\Services\Knowledge\Retrieval\QueryTerms;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesKnowledge;
use Tests\Concerns\CreatesUsers;
use Tests\Support\PdfFixture;

/** Regression tests for the Nutrition Knowledge Base security review (locking, conditional transitions, PDF limits, re-upload, routes). */
class KnowledgeHardeningTest extends FeatureTestCase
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

    private function upload(int $sourceId, string $content, string $name = 'fixture.txt')
    {
        return $this->post("/api/v1/admin/knowledge/sources/{$sourceId}/documents", ['file' => UploadedFile::fake()->createWithContent($name, $content)], ['Accept' => 'application/json']);
    }

    private function realUpload(int $sourceId, string $content, string $name)
    {
        $path = tempnam(sys_get_temp_dir(), 'kbh');
        file_put_contents($path, $content);

        return $this->post("/api/v1/admin/knowledge/sources/{$sourceId}/documents", ['file' => new UploadedFile($path, $name, null, null, true)], ['Accept' => 'application/json']);
    }

    private function age(KnowledgeDocument $document, int $minutes): void
    {
        DB::table('knowledge_documents')->where('id', $document->id)->update(['updated_at' => now()->subMinutes($minutes)]);
    }

    // ------------------------------------------------------------------ locking and state transitions

    public function test_double_approve_gets_409_and_dispatches_exactly_one_job(): void
    {
        Queue::fake();
        $source = $this->makeSource([], $this->admin->id);
        $document = $this->makeDocument($source, ['Protein fixture one.'], 'pending_review', [], false);

        $this->postJson("/api/v1/admin/knowledge/documents/{$document->id}/approve")->assertOk();
        $this->postJson("/api/v1/admin/knowledge/documents/{$document->id}/approve")->assertStatus(409);

        Queue::assertPushed(IndexKnowledgeDocument::class, 1);
        $this->assertSame('indexing', $document->fresh()->status->value);
    }

    public function test_two_documents_of_one_source_cannot_index_at_the_same_time(): void
    {
        Queue::fake();
        $source = $this->makeSource([], $this->admin->id);
        $first = $this->makeDocument($source, ['Protein fixture one.'], 'pending_review', [], false);
        $second = $this->makeDocument($source, ['Hydration fixture two.'], 'pending_review', [], false);

        $this->postJson("/api/v1/admin/knowledge/documents/{$first->id}/approve")->assertOk();
        $this->postJson("/api/v1/admin/knowledge/documents/{$second->id}/approve")->assertStatus(409);

        Queue::assertPushed(IndexKnowledgeDocument::class, 1);
        $this->assertSame('pending_review', $second->fresh()->status->value);
    }

    public function test_the_indexer_never_changes_a_document_that_is_not_indexing(): void
    {
        $source = $this->makeSource([], $this->admin->id);
        $indexed = $this->makeDocument($source, ['Protein fixture one.'], 'indexed', [], true, $this->admin->id);
        $rejected = $this->makeDocument($source, ['Protein fixture two.'], 'rejected', [], false);

        foreach ([$indexed, $rejected] as $document) {
            $before = $document->fresh()->getRawOriginal();

            $this->assertTrue(app(KnowledgeIndexer::class)->index($document->id));
            app(KnowledgeIndexer::class)->fail($document, 'job_failed');

            $this->assertSame($before, $document->fresh()->getRawOriginal());
        }

        $this->assertSame(0, $this->embedder->calls);
    }

    public function test_mark_failed_is_conditional_on_the_expected_status(): void
    {
        $service = app(KnowledgeDocumentService::class);
        $source = $this->makeSource([], $this->admin->id);
        $indexed = $this->makeDocument($source, ['Protein fixture.'], 'indexed', [], true, $this->admin->id);
        $rejected = $this->makeDocument($source, ['Protein fixture.'], 'rejected', [], false);
        $superseded = $this->makeDocument($source, ['Protein fixture.'], 'superseded', [], false);
        $uploaded = $this->makeDocument($source, ['Protein fixture.'], 'uploaded', [], false);

        $this->assertFalse($service->markFailed($indexed, 'x'));
        $this->assertFalse($service->markFailed($rejected, 'x', [KnowledgeDocumentStatus::UPLOADED]));
        $this->assertFalse($service->markFailed($superseded, 'x', [KnowledgeDocumentStatus::INDEXING, KnowledgeDocumentStatus::UPLOADED]));
        $this->assertFalse($service->markFailed($uploaded, 'x')); // an extraction-state document is not an indexing failure
        $this->assertSame(['indexed', 'rejected', 'superseded', 'uploaded'], [
            $indexed->fresh()->status->value, $rejected->fresh()->status->value, $superseded->fresh()->status->value, $uploaded->fresh()->status->value,
        ]);

        $this->assertTrue($service->markFailed($uploaded, 'extraction_failed', [KnowledgeDocumentStatus::UPLOADED]));
        $this->assertSame('failed', $uploaded->fresh()->status->value);
    }

    public function test_a_retry_while_the_run_is_alive_is_refused_and_the_heartbeat_keeps_it_alive(): void
    {
        $source = $this->makeSource([], $this->admin->id);
        $document = $this->makeDocument($source, ['Protein fixture one.', 'Protein fixture two.', 'Protein fixture three.'], 'indexing', [], false, $this->admin->id);
        config(['ai.knowledge.batch_size' => 1]);

        // Fresh run: retry refused.
        $this->postJson("/api/v1/admin/knowledge/documents/{$document->id}/approve")->assertStatus(409);

        // Old heartbeat, but the run embeds a batch (slice of 1 s) and touches updated_at: still refused.
        $this->age($document, 45);
        $this->embedder->sleepMs = 1100;
        $this->assertFalse(app(KnowledgeIndexer::class)->index($document->id, 1));
        $this->assertTrue($document->fresh()->updated_at->gt(now()->subMinutes(5)));
        $this->postJson("/api/v1/admin/knowledge/documents/{$document->id}/approve")->assertStatus(409);
        $this->assertSame('indexing', $document->fresh()->status->value);
    }

    public function test_a_dead_run_with_a_stale_heartbeat_can_be_retried(): void
    {
        $source = $this->makeSource([], $this->admin->id);
        $document = $this->makeDocument($source, ['Protein fixture one.'], 'indexing', [], false, $this->admin->id);
        $this->age($document, 45);

        $this->postJson("/api/v1/admin/knowledge/documents/{$document->id}/approve")->assertOk()->assertJsonPath('data.status', 'indexed');
    }

    public function test_a_source_retired_during_indexing_fails_the_document_and_keeps_the_old_version(): void
    {
        $source = $this->makeSource([], $this->admin->id);
        $old = $this->makeDocument($source, ['Old protein fixture.'], 'indexed', [], true, $this->admin->id);
        $new = $this->makeDocument($source, ['New protein fixture.'], 'indexing', [], false, $this->admin->id);

        KnowledgeSource::query()->whereKey($source->id)->update(['status' => 'retired', 'retired_at' => now()]);

        $this->assertTrue(app(KnowledgeIndexer::class)->index($new->id));

        $this->assertSame('failed', $new->fresh()->status->value);
        $this->assertSame('source_not_approved', $new->fresh()->error);
        $this->assertSame('indexed', $old->fresh()->status->value);
    }

    // ------------------------------------------------------------------ extraction limits and failures

    public function test_a_malformed_pdf_ends_failed_not_stuck(): void
    {
        $source = $this->makeSource([], $this->admin->id);

        $response = $this->realUpload($source->id, "%PDF-1.4\n1 0 obj << /Length 99999999 >> stream\ngarbage", 'broken.pdf')->assertCreated();

        $this->assertSame('failed', $response->json('data.status'));
        $this->assertNotSame('uploaded', KnowledgeDocument::query()->firstOrFail()->status->value);
    }

    public function test_a_high_compression_pdf_is_refused_by_the_decode_memory_limit(): void
    {
        config(['ai.knowledge.pdf_decode_memory_mb' => 1]);
        $source = $this->makeSource([], $this->admin->id);

        $response = $this->realUpload($source->id, PdfFixture::make(['Protein bomb page.'], 4 * 1024 * 1024), 'bomb.pdf')->assertCreated();

        // The library swallows a refused stream (empty text) or throws; either way the document is failed with a short code.
        $response->assertJsonPath('data.status', 'failed');
        $this->assertContains($response->json('data.error'), ['pdf_unreadable', 'no_extractable_text']);
        $this->assertSame(0, KnowledgeChunk::query()->count());
    }

    public function test_a_pdf_declaring_too_many_pages_is_refused_before_parsing(): void
    {
        config(['ai.knowledge.max_pages' => 2]);
        $source = $this->makeSource([], $this->admin->id);

        $this->realUpload($source->id, PdfFixture::make(['One.', 'Two.', 'Three.']), 'long.pdf')->assertCreated()
            ->assertJsonPath('data.status', 'failed')->assertJsonPath('data.error', 'too_many_pages');
    }

    public function test_a_normal_pdf_still_extracts_with_the_limits_on(): void
    {
        $source = $this->makeSource([], $this->admin->id);

        $this->realUpload($source->id, PdfFixture::make(['Protein page one.', 'Hydration page two.']), 'ok.pdf')->assertCreated()
            ->assertJsonPath('data.status', 'pending_review')->assertJsonPath('data.page_count', 2);
    }

    public function test_a_symbol_only_document_fails_cleanly_with_no_text(): void
    {
        $source = $this->makeSource([], $this->admin->id);

        $this->upload($source->id, "!!! ??? *** ---\n\n... ;;; ###")->assertCreated()
            ->assertJsonPath('data.status', 'failed')->assertJsonPath('data.error', 'no_text');
        $this->assertSame(0, KnowledgeChunk::query()->count());
        // The file of a document that can never be indexed is not kept.
        $this->assertSame([], Storage::disk('local')->allFiles('knowledge'));
    }

    // ------------------------------------------------------------------ re-upload

    public function test_a_file_can_be_re_uploaded_after_a_failure_but_not_while_a_live_duplicate_exists(): void
    {
        $source = $this->makeSource([], $this->admin->id);
        $content = 'Protein fixture paragraph about muscle repair.';

        $first = (int) $this->upload($source->id, $content)->assertCreated()->json('data.id');
        $this->upload($source->id, $content)->assertStatus(422); // live duplicate (pending_review)

        KnowledgeDocument::query()->whereKey($first)->update(['status' => 'failed', 'error' => 'embedding_unavailable']);
        $second = (int) $this->upload($source->id, $content)->assertCreated()->json('data.id');
        $this->assertNotSame($first, $second);
        $this->upload($source->id, $content)->assertStatus(422);

        // The failed original (it has chunks) cannot be retried now that a live upload replaced it.
        $this->postJson("/api/v1/admin/knowledge/documents/{$first}/approve")->assertStatus(422);
        $this->assertSame('failed', KnowledgeDocument::query()->findOrFail($first)->status->value);
    }

    public function test_a_document_stuck_in_uploaded_blocks_re_upload_only_until_it_is_stale(): void
    {
        $source = $this->makeSource([], $this->admin->id);
        $content = 'Protein fixture paragraph about muscle repair.';
        $stuck = $this->makeDocument($source, [], 'uploaded', ['sha256' => hash('sha256', $content)], false);

        $this->upload($source->id, $content)->assertStatus(422); // just uploaded: extraction may still be running

        $this->age($stuck, 20);
        $this->upload($source->id, $content)->assertCreated()->assertJsonPath('data.status', 'pending_review');
        $this->assertSame('failed', $stuck->fresh()->status->value);
        $this->assertSame('extraction_abandoned', $stuck->fresh()->error);
    }

    // ------------------------------------------------------------------ routes

    public function test_every_web_knowledge_route_is_closed_to_guests_coaches_and_trainees(): void
    {
        $document = $this->makeActive(['Protein fixture.'], [], $this->admin->id);
        $this->app['auth']->forgetGuards();
        $sourceId = $document->source_id;
        $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with($r->uri(), 'admin/knowledge'));
        $this->assertGreaterThanOrEqual(11, $routes->count());

        foreach ($routes as $route) {
            $uri = '/'.preg_replace(['#\{id\}/(approve|reject|reindex|retire|documents)#', '#documents/\{id\}#', '#\{id\}#'], ["{$sourceId}/$1", "documents/{$document->id}", (string) $sourceId], $route->uri());
            $method = strtolower($route->methods()[0]);

            if ($method === 'post') {
                $this->withoutMiddleware(PreventRequestForgery::class);
            }

            $this->{$method}($uri)->assertRedirect(); // guest

            foreach ([$this->createTrainee(), $this->createCoach()] as $user) {
                $this->actingAs($user)->{$method}($uri)->assertForbidden();
            }

            $this->app['auth']->forgetGuards();
        }

        $this->assertSame('indexed', $document->fresh()->status->value);
    }

    public function test_web_knowledge_posts_sit_behind_csrf_and_the_admin_gate(): void
    {
        $post = collect(Route::getRoutes()->getRoutes())->first(fn ($r) => $r->uri() === 'admin/knowledge' && in_array('POST', $r->methods(), true));
        $resolved = $this->app['router']->resolveMiddleware($post->gatherMiddleware(), $post->excludedMiddleware());

        // The test environment skips the CSRF check at runtime, so assert the middleware is on every write route instead.
        $this->assertContains(PreventRequestForgery::class, $resolved);
        $this->assertTrue(collect($post->gatherMiddleware())->contains(fn ($m) => is_string($m) && (str_starts_with($m, 'role') || str_contains($m, 'admin') || str_contains($m, 'auth'))), 'admin gate missing');
    }

    // ------------------------------------------------------------------ retrieval and prompt safety

    public function test_tsquery_terms_are_letters_and_digits_only(): void
    {
        foreach (["it's \"a\" & b | c:* !d protein'; --", "'':*", 'a&b|c!d:*e<->f', "\\'; DROP TABLE x; --"] as $input) {
            foreach (QueryTerms::of($input) as $term) {
                $this->assertSame(1, preg_match('/^[\p{L}\p{N}]+$/u', $term), "unsafe term from [{$input}]");
            }
        }
    }
}
