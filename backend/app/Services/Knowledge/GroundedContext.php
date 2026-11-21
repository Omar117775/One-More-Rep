<?php

namespace App\Services\Knowledge;

use App\Services\Knowledge\Retrieval\KnowledgeHit;

/**
 * What Spartan AI was given from the knowledge base for one turn, and the post-processing of its answer.
 *  - `sources` is built ONLY from the database metadata of the chunks provided to the model (refs S1..Sn); the model's
 *    text can never add, rename or renumber a source.
 *  - Citation markers in the answer that do not correspond to a provided source are removed, as are bracketed
 *    pseudo-citations such as "[Source: ...]" that the model may invent.
 */
final class GroundedContext
{
    /** @param  list<KnowledgeHit>  $provided  the hits actually placed in the prompt, in S1..Sn order */
    public function __construct(
        public readonly bool $used,
        public readonly ?string $reason,
        public readonly bool $degraded,
        public readonly array $provided = [],
    ) {}

    public static function unused(string $reason, bool $degraded = false): self
    {
        return new self(false, $reason, $degraded);
    }

    /** @return list<array{ref: string, text: string}> */
    public function promptSources(): array
    {
        $out = [];

        foreach ($this->provided as $i => $hit) {
            $out[] = ['ref' => 'S'.($i + 1), 'text' => $hit->content];
        }

        return $out;
    }

    /**
     * @return array{content: string, knowledge: array{used: bool, reason: ?string, degraded: bool, sources: list<array<string, mixed>>}}
     */
    public function finalize(string $answer): array
    {
        $cited = [];
        $count = count($this->provided);

        $text = preg_replace_callback(
            '/[\[\x{FF3B}]\s*S\s*[\d\x{0660}-\x{0669}\x{FF10}-\x{FF19}]+(?:\s*[,;\x{060C}]\s*S?\s*[\d\x{0660}-\x{0669}\x{FF10}-\x{FF19}]+)*\s*[\]\x{FF3D}]/iu',
            function (array $m) use (&$cited, $count): string {
                preg_match_all('/\d+/', $m[0], $numbers); // ASCII digits only: other digit scripts never count as valid
                $keep = [];

                foreach ($numbers[0] as $n) {
                    $n = (int) $n;
                    if ($n >= 1 && $n <= $count && ! in_array($n, $keep, true)) {
                        $keep[] = $n;
                    }
                }

                // Non-ASCII digits yield no ASCII match, so the marker is dropped like any other invalid one.
                foreach ($keep as $n) {
                    $cited[$n] = true;
                }

                return implode('', array_map(fn (int $n) => "[S{$n}]", $keep));
            },
            $answer,
        ) ?? $answer;

        $text = preg_replace('/\[\s*(?:source|sources|ref|reference|references|citation|المصدر|المصادر)\b[^\]]{0,300}\]/iu', '', $text) ?? $text;

        if ($text !== $answer) {
            $text = trim(preg_replace(['/[ \t]{2,}/u', '/ +([.,;:!?])/u'], [' ', '$1'], $text) ?? $text);
        }

        $sources = [];

        foreach ($this->provided as $i => $hit) {
            $row = $hit->toArray();
            unset($row['score']);
            $sources[] = ['ref' => 'S'.($i + 1)] + $row + ['cited' => isset($cited[$i + 1])];
        }

        return ['content' => $text, 'knowledge' => $this->toArray($sources)];
    }

    /**
     * @param  list<array<string, mixed>>  $sources
     * @return array{used: bool, reason: ?string, degraded: bool, sources: list<array<string, mixed>>}
     */
    public function toArray(array $sources = []): array
    {
        return ['used' => $this->used, 'reason' => $this->reason, 'degraded' => $this->degraded, 'sources' => $sources];
    }
}
