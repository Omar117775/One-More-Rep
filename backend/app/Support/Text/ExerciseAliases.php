<?php

namespace App\Support\Text;

/**
 * Exercise search aliases (pure): cleans the alias arrays and derives the search text stored in
 * exercises.aliases_search. English aliases are lowercased; Arabic aliases go through the shared FoodTextNormalizer,
 * the same one the Arabic name search uses.
 */
final class ExerciseAliases
{
    public const MAX_ENTRIES = 20;

    public const MAX_LENGTH = 100;

    public const SEPARATOR = '|';

    /**
     * Trim, drop empty/non-string/over-long entries, dedupe case-insensitively and cap the count.
     *
     * @return list<string>
     */
    public static function clean(mixed $aliases): array
    {
        if (! is_array($aliases)) {
            return [];
        }

        $clean = [];
        $seen = [];
        foreach ($aliases as $alias) {
            if (! is_string($alias)) {
                continue;
            }
            $alias = trim($alias);
            $key = mb_strtolower($alias);
            if ($alias === '' || mb_strlen($alias) > self::MAX_LENGTH || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $clean[] = $alias;
            if (count($clean) >= self::MAX_ENTRIES) {
                break;
            }
        }

        return $clean;
    }

    /**
     * @param  list<string>|null  $aliases
     * @param  list<string>|null  $aliasesAr
     */
    public static function searchText(?array $aliases, ?array $aliasesAr): ?string
    {
        $terms = [];
        foreach (self::clean($aliases) as $alias) {
            $terms[mb_strtolower($alias)] = true;
        }
        foreach (self::clean($aliasesAr) as $alias) {
            $normalized = FoodTextNormalizer::normalize($alias);
            if ($normalized !== '') {
                $terms[$normalized] = true;
            }
        }
        $terms = array_map(fn ($t) => str_replace(self::SEPARATOR, ' ', (string) $t), array_keys($terms));

        return $terms === [] ? null : self::SEPARATOR.implode(self::SEPARATOR, $terms).self::SEPARATOR;
    }
}
