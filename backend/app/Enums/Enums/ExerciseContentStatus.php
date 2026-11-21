<?php

namespace App\Enums\Enums;

/** Draft content (including AI- or bulk-authored text) must never be presented as expert-reviewed. */
enum ExerciseContentStatus: string
{
    case DRAFT = 'draft';
    case REVIEWED = 'reviewed';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $case) => $case->value, self::cases());
    }
}
