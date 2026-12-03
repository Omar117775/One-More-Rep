<?php

namespace Tests\Feature;

use Illuminate\Support\Str;
use PHPUnit\Framework\TestCase;

/**
 * resources/css/app.css mirrors the mobile design tokens as --omr-* custom properties
 * (docs/ui/DASHBOARD_THEME_TOKENS.md). This fails when a Dart token changes without the CSS mirror.
 * The mobile sources are read only; the test skips where mobile/ is not checked out (Docker image).
 */
class MobileTokenMirrorTest extends TestCase
{
    private const DART = __DIR__.'/../../../mobile/lib/design/tokens.dart';

    private const CSS = __DIR__.'/../../resources/css/app.css';

    /** @return array<string, string> custom property => value */
    private function cssVars(): array
    {
        preg_match_all('/(--omr-[a-z0-9-]+):\s*([^;]+);/', (string) file_get_contents(self::CSS), $m);

        return array_combine($m[1], array_map('trim', $m[2]));
    }

    private function dartClass(string $source, string $class): string
    {
        $this->assertSame(1, preg_match('/abstract final class '.$class.'\s*\{(.*?)\n\}/s', $source, $m), "{$class} not found");

        return $m[1];
    }

    public function test_every_mobile_color_spacing_radius_font_size_and_duration_is_mirrored(): void
    {
        if (! is_file(self::DART)) {
            $this->markTestSkipped('mobile/ is not part of this checkout.');
        }
        $dart = (string) file_get_contents(self::DART);
        $css = $this->cssVars();
        $checked = 0;

        foreach (['AppColors' => '--omr-color-', 'AppColorsLight' => '--omr-light-color-'] as $class => $prefix) {
            preg_match_all('/static const (\w+) = ([^;]+);/', $this->dartClass($dart, $class), $m, PREG_SET_ORDER);
            foreach ($m as [, $name, $value]) {
                if ($name === 'transparent') {
                    continue;
                }
                $var = $prefix.Str::kebab($name);
                $this->assertArrayHasKey($var, $css, "{$class}.{$name} is not mirrored as {$var}");
                if (preg_match('/^Color\(0x([0-9A-F]{2})([0-9A-F]{6})\)$/', trim($value), $c)) {
                    $expected = '#'.$c[2].($c[1] === 'FF' ? '' : $c[1]);
                } else {
                    $expected = 'var('.$prefix.Str::kebab(trim($value)).')';
                }
                $this->assertSame($expected, $css[$var], "{$var} drifted from {$class}.{$name}");
                $checked++;
            }
        }

        foreach (['AppSpacing' => '--omr-space-', 'AppRadii' => '--omr-radius-', 'AppFontSizes' => '--omr-text-', 'AppBreakpoints' => '--omr-breakpoint-'] as $class => $prefix) {
            preg_match_all('/static const double (\w+) = ([\d.]+);/', $this->dartClass($dart, $class), $m, PREG_SET_ORDER);
            foreach ($m as [, $name, $value]) {
                $var = $prefix.Str::kebab($name);
                $this->assertSame(((float) $value + 0).'px', $css[$var] ?? null, "{$var} drifted from {$class}.{$name}");
                $checked++;
            }
        }

        preg_match_all('/static const Duration (\w+) = Duration\(milliseconds: (\d+)\)/', $this->dartClass($dart, 'AppDurations'), $m, PREG_SET_ORDER);
        foreach ($m as [, $name, $ms]) {
            $this->assertSame("{$ms}ms", $css['--omr-duration-'.Str::kebab($name)] ?? null, "AppDurations.{$name} drifted");
            $checked++;
        }

        $this->assertGreaterThan(80, $checked);
    }
}
