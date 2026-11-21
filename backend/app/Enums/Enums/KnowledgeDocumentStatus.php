<?php

namespace App\Enums\Enums;

/** Workflow of one uploaded document version. Only `indexed` documents are retrieved (one per source). */
enum KnowledgeDocumentStatus: string
{
    case UPLOADED = 'uploaded';
    case EXTRACTED = 'extracted';
    case PENDING_REVIEW = 'pending_review';
    case INDEXING = 'indexing';
    case INDEXED = 'indexed';
    case FAILED = 'failed';
    case SUPERSEDED = 'superseded';
    case REJECTED = 'rejected';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $case) => $case->value, self::cases());
    }
}
