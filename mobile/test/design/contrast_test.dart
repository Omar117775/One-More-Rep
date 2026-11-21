import 'package:flutter/painting.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/design/tokens.dart';

double _contrast(Color a, Color b) {
  final la = a.computeLuminance();
  final lb = b.computeLuminance();
  final hi = la > lb ? la : lb;
  final lo = la > lb ? lb : la;
  return (hi + 0.05) / (lo + 0.05);
}

void main() {
  const surfaces = {
    'background': AppColors.background,
    'surface': AppColors.surface,
    'surfaceLight': AppColors.surfaceLight,
    'surfaceHigh': AppColors.surfaceHigh,
  };

  test('Obsidian Gold palette uses the exact owner values', () {
    expect(AppColors.obsidianBlack, const Color(0xFF090A0C));
    expect(AppColors.metallicGold, const Color(0xFFC6A45C));
    expect(AppColors.platinumSilver, const Color(0xFFD5D7DA));
    expect(AppColors.graphite, const Color(0xFF25272B));
    expect(AppColors.antiqueGold, const Color(0xFF8B713C));
    expect(AppColors.mutedGray, const Color(0xFF85898F));
    expect(AppColors.deepSurface, const Color(0xFF141619));
    // Stable aliases map onto them.
    expect(AppColors.background, AppColors.obsidianBlack);
    expect(AppColors.surface, AppColors.deepSurface);
    expect(AppColors.surfaceLight, AppColors.graphite);
    expect(AppColors.gold, AppColors.metallicGold);
    expect(AppColors.goldDim, AppColors.antiqueGold);
    expect(AppColors.white, AppColors.platinumSilver);
    expect(AppColors.muted, AppColors.mutedGray);
  });

  test('text and accent colors meet WCAG AA (4.5:1) on every dark surface', () {
    const foregrounds = {
      'white': AppColors.white,
      'silverMid': AppColors.silverMid,
      'gold': AppColors.gold,
      'goldLight': AppColors.goldLight,
      'success': AppColors.success,
      'warning': AppColors.warning,
      'danger': AppColors.danger,
      'info': AppColors.info,
    };
    final failures = <String>[];
    foregrounds.forEach((fgName, fg) {
      surfaces.forEach((bgName, bg) {
        final ratio = _contrast(fg, bg);
        if (ratio < 4.5) {
          failures.add('$fgName on $bgName = ${ratio.toStringAsFixed(2)}');
        }
      });
    });
    expect(failures, isEmpty, reason: failures.join('\n'));
  });

  test('Muted Gray secondary text is AA on Obsidian and Deep Surface', () {
    // Muted Gray (#85898F) is below 4.5:1 on Graphite, so secondary text
    // lives on background/surface (cards); Graphite and above carry silver.
    expect(_contrast(AppColors.muted, AppColors.background), greaterThan(4.5));
    expect(_contrast(AppColors.muted, AppColors.surface), greaterThan(4.5));
    // Still >= 3:1 (large text, icons, borders) on every raised surface.
    expect(_contrast(AppColors.muted, AppColors.surfaceLight), greaterThan(3));
    expect(_contrast(AppColors.muted, AppColors.surfaceHigh), greaterThan(3));
  });

  test('antique gold details and dim silver stay visible (3:1 non-text)', () {
    for (final bg in [AppColors.background, AppColors.surface]) {
      expect(_contrast(AppColors.antiqueGold, bg), greaterThan(3));
      expect(_contrast(AppColors.silverDim, bg), greaterThan(3));
    }
  });

  test('ink on gold, silver and danger fills meets AA', () {
    expect(_contrast(AppColors.onAccent, AppColors.gold), greaterThan(4.5));
    expect(_contrast(AppColors.onAccent, AppColors.silver), greaterThan(4.5));
    expect(_contrast(AppColors.onAccent, AppColors.danger), greaterThan(4.5));
  });

  test('light variant accent text is AA on its background', () {
    expect(
      _contrast(AppColorsLight.accent, AppColorsLight.background),
      greaterThan(4.5),
    );
  });

  test('spacing follows the 4-pt grid', () {
    for (final v in [
      AppSpacing.xxs,
      AppSpacing.xs,
      AppSpacing.sm,
      AppSpacing.md,
      AppSpacing.lg,
      AppSpacing.xl,
      AppSpacing.xxl,
    ]) {
      expect(v % 4, 0, reason: '$v');
    }
  });
}
