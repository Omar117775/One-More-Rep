<?php

namespace App\Enums\Enums;

/** Lifecycle of a knowledge source. Only `approved` sources are retrieved; `retired` is terminal. */
enum KnowledgeSourceStatus: string
{
    case DRAFT = 'draft';
    case APPROVED = 'approved';
    case RETIRED = 'retired';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $case) => $case->value, self::cases());
    }
}
