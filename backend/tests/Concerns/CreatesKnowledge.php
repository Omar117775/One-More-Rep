<?php

namespace Tests\Concerns;

use App\Enums\Enums\KnowledgeSourceStatus;
use App\Models\KnowledgeChunk;
use App\Models\KnowledgeDocument;
use App\Models\KnowledgeSource;
use App\Services\Knowledge\Contracts\Embedder;
use App\Services\Knowledge\EmbeddingCodec;
use App\Services\Knowledge\Retrieval\QueryTerms;
use Illuminate\Support\Str;
use Tests\Support\FakeEmbedder;

/** Builds knowledge rows with the FakeEmbedder. All text is a synthetic TEST FIXTURE written for these tests, never a real source. */
trait CreatesKnowledge
{
    protected FakeEmbedder $embedder;

    protected function useFakeEmbedder(): FakeEmbedder
    {
        config(['ai.knowledge.dims' => 8, 'ai.knowledge.embed_model' => 'fake-embed', 'ai.knowledge.enabled' => true]);
        $this->embedder = new FakeEmbedder;
        $this->app->instance(Embedder::class, $this->embedder);

        return $this->embedder;
    }

    protected function makeSource(array $attributes = [], ?int $adminId = null): KnowledgeSource
    {
        $status = $attributes['status'] ?? KnowledgeSourceStatus::APPROVED->value;
        $source = new KnowledgeSource;
        $source->forceFill($attributes + [
            'title' => 'Synthetic Nutrition Fixture '.Str::random(4),
            'publisher' => 'Test Fixture Publisher',
            'license' => 'Test fixture (synthetic)',
            'rights_note' => 'Synthetic text written for automated tests.',
            'language' => 'en',
            'status' => $status,
            'approved_by' => $status === 'draft' ? null : $adminId,
            'approved_at' => $status === 'draft' ? null : now(),
            'retired_at' => $status === 'retired' ? now() : null,
        ])->save();

        return $source;
    }

    /**
     * @param  list<string>  $texts  one chunk per text
     */
    protected function makeDocument(KnowledgeSource $source, array $texts, string $status = 'indexed', array $attributes = [], bool $embed = true, ?int $adminId = null): KnowledgeDocument
    {
        $document = new KnowledgeDocument;
        $document->forceFill($attributes + [
            'source_id' => $source->id,
            'version' => (int) KnowledgeDocument::query()->where('source_id', $source->id)->max('version') + 1,
            'original_filename' => 'fixture.txt',
            'storage_path' => 'knowledge/test/fixture.txt',
            'sha256' => hash('sha256', Str::random(20)),
            'mime' => 'text/plain',
            'byte_size' => 100,
            'status' => $status,
            'embedding_model' => $status === 'indexed' ? config('ai.knowledge.embed_model') : null,
            'embedding_dims' => $status === 'indexed' ? config('ai.knowledge.dims') : null,
            'indexed_at' => $status === 'indexed' ? now() : null,
            'superseded_at' => $status === 'superseded' ? now() : null,
            'reviewed_by' => in_array($status, ['indexed', 'indexing'], true) ? $adminId : null,
            'reviewed_at' => in_array($status, ['indexed', 'indexing'], true) ? now() : null,
        ])->save();

        foreach (array_values($texts) as $i => $text) {
            $chunk = new KnowledgeChunk;
            $chunk->forceFill([
                'document_id' => $document->id,
                'ordinal' => $i,
                'page_start' => null,
                'page_end' => null,
                'heading' => null,
                'content' => $text,
                'content_normalized' => QueryTerms::normalize($text),
                'token_estimate' => max(1, (int) ceil(mb_strlen($text) / 4)),
                'content_hash' => hash('sha256', $text),
                'embedding' => $embed ? EmbeddingCodec::encode((new FakeEmbedder)->vector($text)) : null,
            ])->save();
        }

        return $document;
    }

    /** An approved source with one indexed document. */
    protected function makeActive(array $texts, array $sourceAttributes = [], ?int $adminId = null): KnowledgeDocument
    {
        return $this->makeDocument($this->makeSource($sourceAttributes, $adminId), $texts, 'indexed', [], true, $adminId);
    }
}
