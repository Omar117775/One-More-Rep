<?php

namespace App\Services\Knowledge;

/**
 * Deterministic chunker (pure: same input and settings, same output).
 *  - Units are paragraphs (blank-line separated) and heading lines (`#`..`######`); a unit longer than `max` is split
 *    on sentence ends, then at whitespace, then hard.
 *  - A chunk is flushed once it reaches `target` characters at a unit boundary, or when the next unit would exceed `max`;
 *    a heading starts a new chunk once the current one is at least half of `target`.
 *  - The next chunk starts with about `overlap` characters of the previous one (cut at a word boundary).
 *  - Page numbers: every unit remembers the extraction page it came from; a chunk records the lowest and highest page of
 *    its units (overlap included). Pages are null when the format has none (TXT, MD, HTML): they are never guessed.
 *
 * Lengths are in characters (mb_strlen), so Arabic and English are treated alike.
 */
final class Chunker
{
    public function __construct(
        private readonly int $target = 1000,
        private readonly int $max = 1200,
        private readonly int $overlap = 150,
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            (int) config('ai.knowledge.chunk_target', 1000),
            (int) config('ai.knowledge.chunk_max', 1200),
            (int) config('ai.knowledge.chunk_overlap', 150),
        );
    }

    /**
     * @param  list<array{page: ?int, text: string}>  $pages
     * @return list<Chunk>
     */
    public function chunk(array $pages): array
    {
        $max = max(200, $this->max);
        $target = min(max(100, $this->target), $max);
        $overlap = min(max(0, $this->overlap), intdiv($target, 2));

        $chunks = [];
        /** @var list<array{text: string, page: ?int, heading: ?string, seed: bool}> $segments */
        $segments = [];
        $fresh = 0;
        $length = 0;
        $heading = null;

        $flush = function () use (&$chunks, &$segments, &$fresh, &$length, $overlap): void {
            if ($fresh === 0) {
                return;
            }

            $text = trim(implode("\n\n", array_column($segments, 'text')));
            $pageNumbers = array_values(array_filter(array_column($segments, 'page'), fn ($p) => $p !== null));
            $firstFresh = null;

            foreach ($segments as $segment) {
                if (! $segment['seed']) {
                    $firstFresh = $segment;
                    break;
                }
            }

            $chunks[] = new Chunk(
                count($chunks),
                $text,
                $pageNumbers === [] ? null : min($pageNumbers),
                $pageNumbers === [] ? null : max($pageNumbers),
                $firstFresh['heading'] ?? null,
            );

            $lastSegment = $segments[array_key_last($segments)];
            $segments = [];
            $length = 0;
            $fresh = 0;

            if ($overlap > 0 && mb_strlen($text) > $overlap) {
                $tail = mb_substr($text, -$overlap);
                $space = mb_strpos($tail, ' ');
                $tail = trim($space !== false && $space < mb_strlen($tail) - 1 ? mb_substr($tail, $space + 1) : $tail);

                if ($tail !== '') {
                    // The seed comes from the end of the previous chunk, so it carries the page of that last segment.
                    $segments[] = ['text' => $tail, 'page' => $lastSegment['page'], 'heading' => $lastSegment['heading'], 'seed' => true];
                    $length = mb_strlen($tail);
                }
            }
        };

        foreach ($pages as $page) {
            $number = $page['page'];

            foreach ($this->units((string) $page['text'], $max) as $unit) {
                $isHeading = (bool) preg_match('/^#{1,6}\s+\S/u', $unit);
                $len = mb_strlen($unit);

                if ($fresh > 0 && (
                    $length >= $target
                    || $length + 2 + $len > $max
                    || ($isHeading && $length >= $target / 2)
                )) {
                    $flush();
                }

                // A seed alone never pushes a chunk over the maximum.
                if ($fresh === 0 && $segments !== [] && $length + 2 + $len > $max) {
                    $segments = [];
                    $length = 0;
                }

                if ($isHeading) {
                    $heading = mb_substr(trim(preg_replace('/^#{1,6}\s+/u', '', $unit) ?? $unit), 0, 255);
                }

                $segments[] = ['text' => $unit, 'page' => $number, 'heading' => $heading, 'seed' => false];
                $length += ($length > 0 ? 2 : 0) + $len;
                $fresh += $len;
            }
        }

        $flush();

        return $chunks;
    }

    /** @return list<string> */
    private function units(string $text, int $max): array
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $units = [];

        foreach (preg_split('/\n\s*\n/u', $text) ?: [] as $block) {
            $buffer = [];

            foreach (explode("\n", $block) as $line) {
                $line = trim(preg_replace('/[ \t]+/u', ' ', $line) ?? $line);

                if ($line === '') {
                    continue;
                }

                // A heading line is its own unit.
                if (preg_match('/^#{1,6}\s+\S/u', $line)) {
                    if ($buffer !== []) {
                        $units[] = implode(' ', $buffer);
                        $buffer = [];
                    }
                    $units[] = $line;

                    continue;
                }

                $buffer[] = $line;
            }

            if ($buffer !== []) {
                $units[] = implode(' ', $buffer);
            }
        }

        $out = [];
        foreach ($units as $unit) {
            array_push($out, ...$this->split($unit, $max));
        }

        return $out;
    }

    /** @return list<string> */
    private function split(string $unit, int $max): array
    {
        if (mb_strlen($unit) <= $max) {
            return [$unit];
        }

        $parts = [];
        $current = '';

        foreach (preg_split('/(?<=[.!?\x{061F}\x{3002}])\s+/u', $unit) ?: [$unit] as $sentence) {
            if (mb_strlen($sentence) > $max) {
                if ($current !== '') {
                    $parts[] = $current;
                    $current = '';
                }
                array_push($parts, ...$this->hardSplit($sentence, $max));

                continue;
            }

            if ($current !== '' && mb_strlen($current) + 1 + mb_strlen($sentence) > $max) {
                $parts[] = $current;
                $current = '';
            }

            $current = $current === '' ? $sentence : $current.' '.$sentence;
        }

        if ($current !== '') {
            $parts[] = $current;
        }

        return $parts;
    }

    /** @return list<string> */
    private function hardSplit(string $text, int $max): array
    {
        $parts = [];

        while (mb_strlen($text) > $max) {
            $cut = mb_strrpos(mb_substr($text, 0, $max), ' ');
            $cut = $cut !== false && $cut > $max / 2 ? $cut : $max;
            $parts[] = trim(mb_substr($text, 0, $cut));
            $text = trim(mb_substr($text, $cut));
        }

        if ($text !== '') {
            $parts[] = $text;
        }

        return $parts;
    }
}
