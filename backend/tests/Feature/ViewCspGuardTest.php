<?php

namespace Tests\Feature;

use Tests\TestCase;

class ViewCspGuardTest extends TestCase
{
    /** @return array<string, string> path => contents */
    private function views(): array
    {
        $out = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views'))) as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), '.blade.php')) {
                $out[$file->getPathname()] = (string) file_get_contents($file->getPathname());
            }
        }

        return $out;
    }

    public function test_views_have_no_inline_event_handlers_or_javascript_urls(): void
    {
        $offenders = [];
        foreach ($this->views() as $path => $html) {
            if (preg_match('/\son[a-z]+\s*=/i', $html) || stripos($html, 'javascript:') !== false) {
                $offenders[] = basename($path);
            }
        }

        $this->assertSame([], $offenders, 'Inline handlers/javascript: URLs are blocked by the CSP');
    }

    public function test_every_script_and_style_tag_carries_the_nonce(): void
    {
        $offenders = [];
        foreach ($this->views() as $path => $html) {
            preg_match_all('/<(script|style)\b[^>]*>/i', $html, $m);
            foreach ($m[0] as $tag) {
                if (! str_contains($tag, 'nonce=')) {
                    $offenders[] = basename($path).': '.$tag;
                }
            }
        }

        $this->assertSame([], $offenders, 'script/style tags without a CSP nonce');
    }
}
