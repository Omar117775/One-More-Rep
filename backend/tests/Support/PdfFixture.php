<?php

namespace Tests\Support;

/** Builds a tiny valid text PDF (Helvetica, one line per page) for extraction tests. Synthetic test fixture. */
final class PdfFixture
{
    /** @param  list<string>  $pageTexts  ASCII text, one string per page */
    public static function make(array $pageTexts, int $inflateBytes = 0): string
    {
        $objects = [];
        $kids = [];
        $n = count($pageTexts);
        $fontId = 3 + 2 * $n;

        for ($i = 0; $i < $n; $i++) {
            $pageId = 3 + 2 * $i;
            $contentId = $pageId + 1;
            $kids[] = "{$pageId} 0 R";
            $text = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $pageTexts[$i]);
            $stream = "BT /F1 12 Tf 72 720 Td ({$text}) Tj ET";
            $filter = '';

            if ($inflateBytes > 0) { // FlateDecode stream that inflates to about $inflateBytes (a compression-bomb shape)
                $stream = (string) gzcompress($stream.'
'.str_repeat(' ', $inflateBytes));
                $filter = '/Filter /FlateDecode ';
            }

            $objects[$pageId] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents {$contentId} 0 R /Resources << /Font << /F1 {$fontId} 0 R >> >> >>";
            $objects[$contentId] = '<< /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream";
        }

        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $kids)."] /Count {$n} >>";
        $objects[$fontId] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        ksort($objects);

        $pdf = "%PDF-1.4\n";
        $offsets = [];

        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
        }

        $xref = strlen($pdf);
        $count = count($objects) + 1;
        $pdf .= "xref\n0 {$count}\n0000000000 65535 f \n";

        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf."trailer\n<< /Size {$count} /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }
}
