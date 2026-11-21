<?php

namespace App\Enums\Enums;

/** Confidence of a food log entry (manual entries from the database are high or medium; low is reserved for AI-parsed input). */
enum EntryConfidence: string
{
    case HIGH = 'high';
    case MEDIUM = 'medium';
    case LOW = 'low';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $case) => $case->value, self::cases());
    }
}
