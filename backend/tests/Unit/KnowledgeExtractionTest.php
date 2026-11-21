<?php

namespace Tests\Unit;

use App\Services\Knowledge\Extraction\DocumentTextExtractor;
use App\Services\Knowledge\Extraction\KnowledgeExtractionException;
use Tests\Support\PdfFixture;
use Tests\TestCase;

/** Text extraction from TXT, Markdown, HTML and a generated PDF. All content is a synthetic TEST FIXTURE. */
class KnowledgeExtractionTest extends TestCase
{
    /** @var list<string> */
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }

        parent::tearDown();
    }

    private function file(string $content, string $extension): string
    {
        $path = tempnam(sys_get_temp_dir(), 'kb').'.'.$extension;
        file_put_contents($path, $content);
        $this->files[] = $path;

        return $path;
    }

    public function test_txt_is_read_without_pages_and_a_bom_is_removed(): void
    {
        $result = (new DocumentTextExtractor)->extract($this->file("\xEF\xBB\xBFLine one.\r\n\r\nمرحبا بالعالم", 'txt'), 'txt');

        $this->assertNull($result['page_count']);
        $this->assertNull($result['pages'][0]['page']);
        $this->assertStringStartsWith('Line one.', $result['pages'][0]['text']);
        $this->assertStringContainsString('مرحبا بالعالم', $result['pages'][0]['text']);
    }

    public function test_markdown_headings_are_kept(): void
    {
        $result = (new DocumentTextExtractor)->extract($this->file("# Title\n\nBody text.", 'md'), 'md');

        $this->assertStringContainsString("# Title\n\nBody text.", $result['pages'][0]['text']);
    }

    public function test_html_is_reduced_to_text_with_scripts_and_markup_removed(): void
    {
        $html = '<html><head><title>x</title><style>p{}</style></head><body><h2>Fiber facts</h2><p>Plain <b>bold</b> text.</p>'
            .'<script>alert("evil")</script><iframe src="http://example.test/x"></iframe><!-- hidden comment --><ul><li>One</li><li>Two</li></ul></body></html>';
        $text = (new DocumentTextExtractor)->extract($this->file($html, 'html'), 'html')['pages'][0]['text'];

        $this->assertStringContainsString('## Fiber facts', $text);
        $this->assertStringContainsString('Plain bold text.', $text);
        $this->assertStringContainsString('One', $text);
        $this->assertStringNotContainsString('alert', $text);
        $this->assertStringNotContainsString('hidden comment', $text);
        $this->assertStringNotContainsString('<', $text);
        $this->assertStringNotContainsString('example.test', $text);
    }

    public function test_pdf_pages_are_extracted_with_real_page_numbers(): void
    {
        $pdf = PdfFixture::make(['Fixture page one about protein.', 'Fixture page two about hydration.']);
        $result = (new DocumentTextExtractor)->extract($this->file($pdf, 'pdf'), 'pdf');

        $this->assertSame(2, $result['page_count']);
        $this->assertSame([1, 2], array_column($result['pages'], 'page'));
        $this->assertStringContainsString('protein', $result['pages'][0]['text']);
        $this->assertStringContainsString('hydration', $result['pages'][1]['text']);
    }

    public function test_a_broken_pdf_fails_with_a_short_code(): void
    {
        $this->expectException(KnowledgeExtractionException::class);
        $this->expectExceptionMessage('pdf_unreadable');

        (new DocumentTextExtractor)->extract($this->file('%PDF-1.4 not really a pdf', 'pdf'), 'pdf');
    }

    public function test_empty_and_non_utf8_text_are_rejected(): void
    {
        $extractor = new DocumentTextExtractor;

        try {
            $extractor->extract($this->file("   \n  ", 'txt'), 'txt');
            $this->fail('Expected an exception.');
        } catch (KnowledgeExtractionException $e) {
            $this->assertSame('no_extractable_text', $e->getMessage());
        }

        $this->expectExceptionMessage('invalid_encoding');
        $extractor->extract($this->file("\xFF\xFE\xFA broken", 'txt'), 'txt');
    }
}
