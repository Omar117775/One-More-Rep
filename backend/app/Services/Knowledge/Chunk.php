<?php

namespace App\Services\Knowledge;

/** One chunk produced by the Chunker. Pages are real extraction pages or null (never guessed). */
final class Chunk
{
    public function __construct(
        public readonly int $ordinal,
        public readonly string $content,
        public readonly ?int $pageStart,
        public readonly ?int $pageEnd,
        public readonly ?string $heading,
    ) {}
}
