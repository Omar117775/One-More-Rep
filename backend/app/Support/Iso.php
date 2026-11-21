<?php

namespace App\Support;

use Carbon\Carbon;
use Carbon\CarbonInterface;

/** Q-L7: the one place timestamps are formatted for API output (UTC, ISO-8601, e.g. 2026-11-04T09:30:00+00:00). */
final class Iso
{
    public static function at(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $date = $value instanceof CarbonInterface ? $value : Carbon::parse((string) $value);

        return $date->copy()->utc()->toIso8601String();
    }
}
