<?php

namespace App\Enums\Enums;

/** How a food log entry was created. */
enum EntrySource: string
{
    case MANUAL = 'manual';
    case AI_PARSED = 'ai_parsed';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $case) => $case->value, self::cases());
    }
}
