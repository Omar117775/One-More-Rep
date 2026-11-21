<?php

namespace App\Services\Knowledge\Retrieval;

use App\Services\AI\Guard\TextNormalizer;

/**
 * Keyword side of retrieval. Reuses the AI TextNormalizer (Arabic letter unification, diacritics, confusables) so a
 * chunk's `content_normalized` and the query are compared in the same form. Terms are letters/digits only, which also
 * makes them safe to embed in a tsquery.
 */
final class QueryTerms
{
    private const STOP = [
        'the', 'and', 'for', 'are', 'with', 'what', 'how', 'much', 'many', 'does', 'did', 'can', 'should', 'would', 'could', 'you', 'your',
        'this', 'that', 'from', 'have', 'has', 'about', 'per', 'any', 'why', 'when', 'which', 'who', 'was', 'were', 'will', 'its', 'not', 'but',
        'في', 'من', 'على', 'الي', 'عن', 'هل', 'ما', 'ماذا', 'كم', 'كيف', 'هذا', 'هذه', 'ان', 'او', 'مع', 'لا', 'هو', 'هي', 'يجب', 'يمكن',
    ];

    /** Matching form of a text (stored in `content_normalized`). */
    public static function normalize(string $text): string
    {
        return TextNormalizer::normalize($text);
    }

    /** Distinct, stemmed, non-trivial terms of the query (at most 8). @return list<string> */
    public static function of(string $query): array
    {
        $terms = [];

        foreach (preg_split('/[^\p{L}\p{N}]+/u', self::normalize($query), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            if (in_array($word, self::STOP, true) || mb_strlen($word) < 2) {
                continue;
            }

            $terms[self::stem($word)] = true;
        }

        return array_slice(array_keys($terms), 0, 8);
    }

    public static function stem(string $word): string
    {
        if (preg_match('/\p{Arabic}/u', $word)) {
            return mb_strlen($word) > 4 && str_starts_with($word, 'ال') ? mb_substr($word, 2) : $word;
        }

        if (mb_strlen($word) > 4 && str_ends_with($word, 'es')) {
            return mb_substr($word, 0, -2);
        }

        return mb_strlen($word) > 3 && str_ends_with($word, 's') ? mb_substr($word, 0, -1) : $word;
    }

    /**
     * Share (0..1) of the query terms found in the normalized chunk text.
     *
     * @param  list<string>  $terms
     */
    public static function coverage(array $terms, string $normalizedContent): float
    {
        if ($terms === []) {
            return 0.0;
        }

        $hit = 0;
        foreach ($terms as $term) {
            if (str_contains($normalizedContent, $term)) {
                $hit++;
            }
        }

        return $hit / count($terms);
    }
}
