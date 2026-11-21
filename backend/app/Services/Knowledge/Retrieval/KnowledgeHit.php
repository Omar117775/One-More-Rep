<?php

namespace App\Services\Knowledge\Retrieval;

/** One retrieved chunk with its provenance. `content` is for the prompt only and is not part of toArray(). */
final class KnowledgeHit
{
    public function __construct(
        public readonly int $chunkId,
        public readonly int $sourceId,
        public readonly string $sourceTitle,
        public readonly string $publisher,
        public readonly string $license,
        public readonly ?string $url,
        public readonly int $documentVersion,
        public readonly ?int $pageStart,
        public readonly ?int $pageEnd,
        public readonly ?string $heading,
        public readonly string $content,
        public readonly float $score,
    ) {}

    public function excerpt(int $chars = 400): string
    {
        $flat = trim(preg_replace('/\s+/u', ' ', $this->content) ?? $this->content);

        return mb_strlen($flat) > $chars ? rtrim(mb_substr($flat, 0, $chars)).'…' : $flat;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'chunk_id' => $this->chunkId,
            'source_id' => $this->sourceId,
            'source_title' => $this->sourceTitle,
            'publisher' => $this->publisher,
            'license' => $this->license,
            'url' => $this->url,
            'document_version' => $this->documentVersion,
            'page_start' => $this->pageStart,
            'page_end' => $this->pageEnd,
            'heading' => $this->heading,
            'excerpt' => $this->excerpt(),
            'score' => round($this->score, 4),
        ];
    }
}
