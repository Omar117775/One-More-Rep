<?php

namespace App\Support\Database;

use Illuminate\Contracts\Database\Query\Builder;

/**
 * Safe, driver-independent, case-insensitive "contains" search.
 * User input is escaped so that % and _ are matched literally.
 */
class LikeEscaper
{
    public static function escape(string $value): string
    {
        return addcslashes($value, '%_\\');
    }

    public static function contains(string $value): string
    {
        return '%'.self::escape(mb_strtolower($value)).'%';
    }

    /**
     * Adds a grouped "(LOWER(a) LIKE ? OR LOWER(b) LIKE ?)" condition for the given columns.
     *
     * @param  list<string>  $columns  trusted column names (never user input)
     */
    public static function whereContains(Builder $query, array $columns, string $term): Builder
    {
        $pattern = self::contains($term);

        return $query->where(function ($group) use ($columns, $pattern) {
            foreach ($columns as $column) {
                $group->orWhereRaw("LOWER({$column}) LIKE ? ESCAPE '\\'", [$pattern]);
            }
        });
    }
}
