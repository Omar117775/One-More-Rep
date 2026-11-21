<?php

namespace App\Services\Knowledge\Extraction;

use DOMDocument;
use DOMNode;
use Smalot\PdfParser\Config;
use Smalot\PdfParser\Parser;
use Throwable;

/**
 * Turns an uploaded file into text pages. PDF pages are the real PDF pages (page numbers are only ever recorded from
 * here); TXT, Markdown and HTML have no pages (`page` is null). HTML is parsed with DOM (no network, no entity
 * expansion), scripts/styles/frames are dropped and only text is kept, so no markup survives into chunks.
 * Scanned PDFs without a text layer fail with `no_extractable_text` (no OCR).
 * PDF parsing is bounded (decode memory per stream, no image content, a cheap raw page-count pre-check before parsing);
 * very large PDFs must be split by the operator. Any parser failure, including \Error, becomes `pdf_unreadable`.
 */
class DocumentTextExtractor
{
    public const FORMATS = ['pdf', 'txt', 'md', 'markdown', 'html', 'htm'];

    /**
     * @return array{pages: list<array{page: ?int, text: string}>, page_count: ?int}
     *
     * @throws KnowledgeExtractionException
     */
    public function extract(string $absolutePath, string $extension): array
    {
        $extension = strtolower($extension);

        return match ($extension) {
            'pdf' => $this->pdf($absolutePath),
            'txt' => $this->single($this->readText($absolutePath)),
            'md', 'markdown' => $this->single($this->readText($absolutePath)),
            'html', 'htm' => $this->single($this->html($this->readText($absolutePath))),
            default => throw new KnowledgeExtractionException('unsupported_format'),
        };
    }

    /** @return array{pages: list<array{page: ?int, text: string}>, page_count: ?int} */
    private function single(string $text): array
    {
        $text = $this->clean($text);

        if ($text === '') {
            throw new KnowledgeExtractionException('no_extractable_text');
        }

        return ['pages' => [['page' => null, 'text' => $text]], 'page_count' => null];
    }

    private function readText(string $path): string
    {
        $raw = @file_get_contents($path);

        if ($raw === false) {
            throw new KnowledgeExtractionException('unreadable_file');
        }

        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw;

        if (! mb_check_encoding($raw, 'UTF-8')) {
            throw new KnowledgeExtractionException('invalid_encoding');
        }

        return $raw;
    }

    /** @return array{pages: list<array{page: ?int, text: string}>, page_count: ?int} */
    private function pdf(string $path): array
    {
        try {
            $limit = (int) config('ai.knowledge.max_pages', 600);
            $this->assertDeclaredPageCount($path, $limit);

            $config = new Config;
            $config->setDecodeMemoryLimit(max(1, (int) config('ai.knowledge.pdf_decode_memory_mb', 64)) * 1024 * 1024);
            $config->setRetainImageContent(false);
            $config->setFontSpaceLimit(-50);

            $pdf = (new Parser([], $config))->parseFile($path);
            $pages = [];
            $number = 0;
            $all = $pdf->getPages();

            if (count($all) > $limit) {
                throw new KnowledgeExtractionException('too_many_pages');
            }

            foreach ($all as $page) {
                $number++;
                $text = $this->clean((string) $page->getText());

                if ($text !== '') {
                    $pages[] = ['page' => $number, 'text' => $text];
                }
            }
        } catch (KnowledgeExtractionException $e) {
            throw $e;
        } catch (Throwable) {
            throw new KnowledgeExtractionException('pdf_unreadable');
        }

        if ($pages === []) {
            throw new KnowledgeExtractionException('no_extractable_text');
        }

        return ['pages' => $pages, 'page_count' => $number];
    }

    /** Cheap pre-check on the raw bytes: a page tree declaring more pages than allowed is refused before any object is decoded. */
    private function assertDeclaredPageCount(string $path, int $limit): void
    {
        $raw = @file_get_contents($path);

        if ($raw !== false && preg_match_all('/\/Type\s*\/Pages\b[^>]*?\/Count\s+(\d+)|\/Count\s+(\d+)[^>]*?\/Type\s*\/Pages\b/s', $raw, $m) > 0) {
            foreach (array_merge($m[1], $m[2]) as $count) {
                if ($count !== '' && (int) $count > $limit) {
                    throw new KnowledgeExtractionException('too_many_pages');
                }
            }
        }
    }

    private function html(string $html): string
    {
        $dom = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $out = '';
        $this->walk($dom, $out);

        return $out;
    }

    private const DROP = ['script', 'style', 'noscript', 'iframe', 'object', 'embed', 'template', 'svg', 'canvas', 'head', 'form', 'button', 'input', 'select', 'textarea'];

    private const BLOCK = ['p', 'div', 'section', 'article', 'li', 'ul', 'ol', 'tr', 'table', 'br', 'blockquote', 'pre', 'dd', 'dt', 'header', 'footer', 'main', 'nav', 'aside', 'figure', 'figcaption'];

    private function walk(DOMNode $node, string &$out): void
    {
        foreach ($node->childNodes as $child) {
            if ($child->nodeType === XML_TEXT_NODE || $child->nodeType === XML_CDATA_SECTION_NODE) {
                $out .= $child->textContent;

                continue;
            }

            if ($child->nodeType !== XML_ELEMENT_NODE) {
                continue; // comments, processing instructions
            }

            $name = strtolower($child->nodeName);

            if (in_array($name, self::DROP, true)) {
                continue;
            }

            if (preg_match('/^h([1-6])$/', $name, $m)) {
                $inner = '';
                $this->walk($child, $inner);
                $inner = trim(preg_replace('/\s+/u', ' ', $inner) ?? $inner);
                $out .= $inner === '' ? '' : "\n\n".str_repeat('#', (int) $m[1]).' '.$inner."\n\n";

                continue;
            }

            $block = in_array($name, self::BLOCK, true);
            $out .= $block ? "\n" : '';
            $this->walk($child, $out);
            $out .= $block ? ($name === 'br' ? "\n" : "\n") : '';
            $out .= in_array($name, ['p', 'ul', 'ol', 'table', 'blockquote', 'pre'], true) ? "\n" : '';
        }
    }

    /** Control characters out, newlines normalized, runs of blank lines collapsed. */
    private function clean(string $text): string
    {
        $text = str_replace(["\r\n", "\r", "\u{00A0}"], ["\n", "\n", ' '], $text);
        $text = preg_replace('/[^\P{C}\n\t]/u', '', $text) ?? $text;
        $text = preg_replace('/[ \t]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/ ?\n ?/u', "\n", $text) ?? $text;
        $text = preg_replace('/\n{3,}/u', "\n\n", $text) ?? $text;

        return trim($text);
    }
}
