<?php

namespace Tests\Feature;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Static guard: dashboard, auth, account, error and payment views must not carry hardcoded English UI text. Every
 * visible word goes through __() / Label (Blade echoes are stripped before scanning), and date formats must not print
 * English day/month names (use translatedFormat).
 */
class DashboardHardcodedTextTest extends TestCase
{
    private const DIRECTORIES = ['coach', 'admin', 'layouts', 'partials', 'components', 'auth', 'account', 'errors', 'payments'];

    /** Latin words that are allowed as literal text (brand, product names, units and technical identifiers shown as data). */
    private const ALLOWED_WORDS = [
        'ONE', 'MORE', 'REP', 'One', 'More', 'Rep', 'English', 'Spartan', 'PDF', 'CSV', 'USDA', 'Paymob', 'EGP', 'kcal', 'kg',
    ];

    /** Literal attribute values that are examples of input formats, not UI text. */
    private const ALLOWED_ATTRIBUTE_PATTERNS = [
        '/^[\w.+-]+@[\w-]+\.[\w.]+$/',
    ];

    /** @return array<string, string> relative path => contents */
    private function views(): array
    {
        $root = dirname(__DIR__, 2).'/resources/views';
        $views = [];

        foreach (self::DIRECTORIES as $dir) {
            if (! is_dir($root.'/'.$dir)) {
                continue;
            }

            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$dir, RecursiveDirectoryIterator::SKIP_DOTS));

            foreach ($iterator as $file) {
                if ($file->isFile() && str_ends_with($file->getFilename(), '.blade.php')) {
                    $views[$dir.'/'.substr($file->getPathname(), strlen($root.'/'.$dir) + 1)] = (string) file_get_contents($file->getPathname());
                }
            }
        }

        ksort($views);

        return $views;
    }

    private function stripBlade(string $source): string
    {
        $patterns = [
            // E-mail addresses (example placeholders) before "@directive" stripping.
            '/[\w.+-]+@[\w-]+(?:\.[\w-]+)+/',
            '/\{\{--.*?--\}\}/s',
            '/<!--.*?-->/s',
            '/<!DOCTYPE[^>]*>/i',
            '/<\?php.*?\?>/s',
            '/@php\b(?!\s*\().*?@endphp/s',
            '/@verbatim.*?@endverbatim/s',
            '/<script\b[^>]*>.*?<\/script>/is',
            '/<style\b[^>]*>.*?<\/style>/is',
            '/\{\{\{.*?\}\}\}/s',
            '/\{!!.*?!!\}/s',
            '/\{\{.*?\}\}/s',
            // @directive or @directive(...) with balanced parentheses (an e-mail's "@host" is also removed, which is fine).
            '/@\w+(?:\s*(\((?:[^()]|(?1))*\)))?/s',
        ];

        foreach ($patterns as $pattern) {
            $source = (string) preg_replace($pattern, ' ', $source);
        }

        return $source;
    }

    /** @return list<string> offending snippets */
    private function offenders(string $source): array
    {
        $clean = $this->stripBlade($source);
        $found = [];

        // Attribute values that are shown to users.
        if (preg_match_all('/(?<![:\w-])(?:placeholder|title|aria-label|alt)\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $clean, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $value = ($match[1] ?? '') !== '' ? $match[1] : ($match[2] ?? '');

                if ($this->hasLatinWords($value) && ! $this->isAllowedAttribute($value)) {
                    $found[] = 'attribute: '.trim($value);
                }
            }
        }

        // Text nodes: everything outside tags.
        $text = (string) preg_replace('/<\/?[a-zA-Z][^>"\']*(?:(?:"[^"]*"|\'[^\']*\')[^>"\']*)*>/s', "\n", $clean);
        $text = (string) preg_replace('/&#?\w+;/', ' ', $text);

        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            if ($this->hasLatinWords($line)) {
                $found[] = 'text: '.trim($line);
            }
        }

        return $found;
    }

    private function hasLatinWords(string $value): bool
    {
        if (! preg_match_all('/[A-Za-z]{3,}/', $value, $matches)) {
            return false;
        }

        return array_diff($matches[0], self::ALLOWED_WORDS) !== [];
    }

    private function isAllowedAttribute(string $value): bool
    {
        foreach (self::ALLOWED_ATTRIBUTE_PATTERNS as $pattern) {
            if (preg_match($pattern, trim($value))) {
                return true;
            }
        }

        return false;
    }

    public function test_views_contain_no_hardcoded_english_text(): void
    {
        $views = $this->views();
        $this->assertNotEmpty($views);
        $problems = [];

        foreach ($views as $path => $source) {
            foreach ($this->offenders($source) as $offender) {
                $problems[] = $path.'  '.$offender;
            }
        }

        $this->assertSame([], $problems, "Hardcoded English UI text (wrap it in __() and add the Arabic translation):\n".implode("\n", $problems));
    }

    public function test_the_scanner_detects_hardcoded_text(): void
    {
        $this->assertNotEmpty($this->offenders('<div><p>Save changes</p></div>'));
        $this->assertNotEmpty($this->offenders('<input placeholder="Search here">'));
        $this->assertSame([], $this->offenders("<p>{{ __('Save') }} {{-- Hello there --}}</p>@if (\$a)<span title=\"{{ __('Save') }}\">x</span>@endif<script>var a = 'Hello';</script>"));
    }

    public function test_views_never_print_english_day_or_month_names(): void
    {
        $offenders = [];

        foreach ($this->views() as $path => $source) {
            if (preg_match_all('/->format\(\s*([\'"])((?:(?!\1).)*)\1/', $source, $matches)) {
                foreach ($matches[2] as $format) {
                    // Strip escaped characters (\T) before looking for the day/month name tokens D, l, M, F.
                    if (preg_match('/[DlMF]/', (string) preg_replace('/\\./', '', $format))) {
                        $offenders[] = $path.'  ->format(\''.$format.'\')';
                    }
                }
            }
        }

        $this->assertSame([], $offenders, "Use translatedFormat() for formats with day or month names:\n".implode("\n", $offenders));
    }
}
