<?php

namespace Tests\Unit;

use App\Services\Knowledge\Chunker;
use App\Services\Knowledge\EmbeddingCodec;
use PHPUnit\Framework\TestCase;

/** Chunker and codec. All text below is a synthetic TEST FIXTURE. */
class KnowledgeChunkerTest extends TestCase
{
    private function paragraph(string $word, int $words = 40): string
    {
        return implode(' ', array_fill(0, $words, $word)).'.';
    }

    public function test_short_text_is_one_chunk_without_pages(): void
    {
        $chunks = (new Chunker)->chunk([['page' => null, 'text' => 'A short fixture paragraph about protein.']]);

        $this->assertCount(1, $chunks);
        $this->assertSame(0, $chunks[0]->ordinal);
        $this->assertNull($chunks[0]->pageStart);
        $this->assertNull($chunks[0]->pageEnd);
    }

    public function test_chunks_respect_the_maximum_and_split_on_paragraph_boundaries(): void
    {
        $text = implode("\n\n", array_map(fn ($w) => $this->paragraph($w), ['alpha', 'bravo', 'charlie', 'delta', 'echo', 'foxtrot', 'golf', 'hotel']));
        $chunks = (new Chunker(800, 1000, 100))->chunk([['page' => null, 'text' => $text]]);

        $this->assertGreaterThan(2, count($chunks));

        foreach ($chunks as $i => $chunk) {
            $this->assertLessThanOrEqual(1000, mb_strlen($chunk->content));
            $this->assertSame($i, $chunk->ordinal);
        }

        // No paragraph is cut in the middle: every chunk starts with a whole paragraph word (after an overlap seed) or ends with a period.
        $this->assertStringEndsWith('.', $chunks[0]->content);
    }

    public function test_consecutive_chunks_overlap(): void
    {
        $text = implode("\n\n", array_map(fn ($w) => $this->paragraph($w), ['alpha', 'bravo', 'charlie', 'delta', 'echo', 'foxtrot']));
        $chunks = (new Chunker(600, 800, 150))->chunk([['page' => null, 'text' => $text]]);

        $this->assertGreaterThan(1, count($chunks));
        $tail = mb_substr($chunks[0]->content, -60);
        $this->assertStringContainsString(trim(mb_substr($tail, 20)), $chunks[1]->content);
    }

    public function test_page_numbers_are_recorded_from_the_pages_and_span_correctly(): void
    {
        $pages = [
            ['page' => 1, 'text' => $this->paragraph('one', 30)],
            ['page' => 2, 'text' => $this->paragraph('two', 30)],
            ['page' => 3, 'text' => $this->paragraph('three', 30)],
        ];
        $chunks = (new Chunker(500, 700, 0))->chunk($pages);

        $this->assertSame(1, $chunks[0]->pageStart);
        $this->assertSame(3, end($chunks)->pageEnd);

        foreach ($chunks as $chunk) {
            $this->assertGreaterThanOrEqual(1, $chunk->pageStart);
            $this->assertGreaterThanOrEqual($chunk->pageStart, $chunk->pageEnd);
        }

        // A chunk holding text of page 2 only never claims page 1 (no guessing).
        $onlyTwo = (new Chunker(5000, 6000, 0))->chunk([['page' => 2, 'text' => 'Text of the second page only.']]);
        $this->assertSame([2, 2], [$onlyTwo[0]->pageStart, $onlyTwo[0]->pageEnd]);
    }

    public function test_headings_are_tracked_and_start_new_chunks(): void
    {
        $text = "# Hydration basics\n\n".$this->paragraph('water', 60)."\n\n# Fiber notes\n\n".$this->paragraph('fiber', 30);
        $chunks = (new Chunker(300, 500, 0))->chunk([['page' => null, 'text' => $text]]);

        $this->assertSame('Hydration basics', $chunks[0]->heading);
        $this->assertSame('Fiber notes', end($chunks)->heading);
    }

    public function test_arabic_text_is_chunked_by_characters_and_sentences(): void
    {
        $sentence = 'يساعد البروتين على بناء العضلات واستشفائها بعد التمرين. ';
        $text = str_repeat($sentence, 60);
        $chunks = (new Chunker(500, 700, 80))->chunk([['page' => null, 'text' => $text]]);

        $this->assertGreaterThan(2, count($chunks));

        foreach ($chunks as $chunk) {
            $this->assertLessThanOrEqual(700, mb_strlen($chunk->content));
            $this->assertNotSame('', trim($chunk->content));
        }
    }

    public function test_a_very_long_unbroken_run_is_hard_split(): void
    {
        $chunks = (new Chunker(300, 400, 0))->chunk([['page' => null, 'text' => str_repeat('x', 1500)]]);

        $this->assertGreaterThanOrEqual(4, count($chunks));
        foreach ($chunks as $chunk) {
            $this->assertLessThanOrEqual(400, mb_strlen($chunk->content));
        }
    }

    public function test_output_is_deterministic(): void
    {
        $pages = [['page' => 1, 'text' => implode("\n\n", array_map(fn ($w) => $this->paragraph($w), ['a', 'b', 'c', 'd', 'e']))]];

        $this->assertEquals((new Chunker(500, 700, 100))->chunk($pages), (new Chunker(500, 700, 100))->chunk($pages));
    }

    public function test_empty_input_gives_no_chunks(): void
    {
        $this->assertSame([], (new Chunker)->chunk([['page' => 1, 'text' => "  \n\n  "]]));
    }

    public function test_embedding_codec_round_trips_and_computes_cosine(): void
    {
        $vector = [0.25, -0.5, 1.0, 0.0];
        $decoded = EmbeddingCodec::decode(EmbeddingCodec::encode($vector));

        $this->assertEqualsWithDelta($vector, $decoded, 0.00001);
        $this->assertEqualsWithDelta(1.0, EmbeddingCodec::cosine([1.0, 0.0], [2.0, 0.0]), 0.00001);
        $this->assertEqualsWithDelta(0.0, EmbeddingCodec::cosine([1.0, 0.0], [0.0, 1.0]), 0.00001);
        $this->assertNull(EmbeddingCodec::decode('not base64 !!'));
        $this->assertNull(EmbeddingCodec::decode(null));
    }
}
