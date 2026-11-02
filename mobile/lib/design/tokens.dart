import 'package:flutter/material.dart';

/// Central design tokens for the One More Rep trainee app.
/// Never hardcode colors, spacing, radii or durations in feature code.
///
/// Palette: premium black base with metallic gold primary accents and warm
/// bronze secondary accents (spartan identity). Dark-first.
abstract final class AppColors {
  // Brand Spartan Palette (Exact Specification)
  static const deepBlack = Color(0xFF080808);
  static const secondaryBlack = Color(0xFF111111);
  static const darkGraphite = Color(0xFF191919);
  static const metallicGold = Color(0xFFC6A15B);
  // Bronze lifted from 9B763B to A27C40 (M8 contrast pass): the original was
  // 4.23:1 on darkGraphite, below WCAG AA 4.5:1 for text. Now 4.60:1.
  static const metallicBronze = Color(0xFFA27C40);
  static const warmWhite = Color(0xFFF3F0E8);
  static const neutralGray = Color(0xFF929292);

  // Surface and Background Mappings
  static const background = deepBlack;

  /// Warm ember-black top of dark ambient gradients (splash, hero headers).
  static const backgroundAmbient = Color(0xFF14120E);
  static const surface = secondaryBlack;
  static const surfaceLight = darkGraphite;
  static const border = Color(0xFF262420);
  static const gold = metallicGold;
  static const goldLight = Color(0xFFDFC07A);
  static const goldDim = Color(0xFF7E6430);
  static const bronze = metallicBronze;

  /// Ink color used on top of gold/bronze accent fills for AA contrast.
  static const onAccent = deepBlack;
  static const white = warmWhite;
  static const muted = neutralGray;
  static const success = Color(0xFF2ECC71);
  static const danger = Color(0xFFE74C3C);
  static const warning = Color(0xFFE5A93C);
  static const barrier = Color(0xF0080808);

  /// Fully transparent; use instead of `Colors.transparent` outside design/.
  static const transparent = Color(0x00000000);
}

/// Light-surface tokens for the optional light variant (dark stays primary).
abstract final class AppColorsLight {
  static const background = Color(0xFFFAF7F0);
  static const surface = Color(0xFFF1ECE1);
  static const surfaceLight = Color(0xFFE6E0D1);
  static const border = Color(0xFFD9D2C0);
  static const text = Color(0xFF1B1917);
  // 4.24:1 on surfaceLight with 6E675C; 675F55 is 4.77:1 (WCAG AA).
  static const muted = Color(0xFF675F55);
}

abstract final class AppSpacing {
  /// 2dp: icon/label stacking gaps.
  static const double hairline = 2;

  /// 4dp: tight inline gaps.
  static const double xxs = 4;

  static const double xs = 6;

  /// 8dp: compact chip/badge padding.
  static const double compact = 8;
  static const double sm = 10;
  static const double md = 16;
  static const double lg = 24;
  static const double xl = 32;

  /// Minimum interactive size (Material / WCAG 2.5.5 guidance: 48dp).
  static const double touchTarget = 48;
}

abstract final class AppRadii {
  /// 6dp: chart bars and small indicators.
  static const double xs = 6;
  static const double sm = 12;
  static const double md = 16;
  static const double lg = 24;
  static const double pill = 999;
}

abstract final class AppDurations {
  static const Duration fast = Duration(milliseconds: 220);
  static const Duration medium = Duration(milliseconds: 320);
  static const Duration page = Duration(milliseconds: 340);
  static const Duration entrance = Duration(milliseconds: 1700);
}

abstract final class AppBreakpoints {
  /// Above this width the app shell switches from bottom navigation to a rail.
  static const double shell = 900;

  /// Maximum content width for centered layouts on large screens.
  static const double contentMax = 720;
}

/// Font-size scale (logical px). Feature code must use these, not literals.
abstract final class AppFontSizes {
  static const double micro = 9;
  static const double caption = 10;
  static const double small = 11;
  static const double label = 12;
  static const double secondary = 13;
  static const double body = 14;
  static const double bodyLarge = 15;
  static const double subtitle = 16;
  static const double title = 17;
  static const double titleLarge = 18;
  static const double heading = 20;
  static const double headingLarge = 22;
  static const double headline = 24;
  static const double display = 29;
}

/// Font-weight scale.
abstract final class AppFontWeights {
  static const FontWeight medium = FontWeight.w500;
  static const FontWeight semibold = FontWeight.w600;
  static const FontWeight bold = FontWeight.w700;
  static const FontWeight heavy = FontWeight.w800;
}

/// Reusable text styles built on the Manrope font family.
abstract final class AppText {
  static const TextStyle display = TextStyle(
    fontFamily: 'Manrope',
    fontSize: AppFontSizes.display,
    fontWeight: AppFontWeights.heavy,
    letterSpacing: 2.0,
    color: AppColors.white,
  );
  static const TextStyle headline = TextStyle(
    fontFamily: 'Manrope',
    fontSize: AppFontSizes.headline,
    fontWeight: AppFontWeights.heavy,
    letterSpacing: -0.3,
    color: AppColors.white,
  );
  static const TextStyle title = TextStyle(
    fontFamily: 'Manrope',
    fontSize: AppFontSizes.title,
    fontWeight: AppFontWeights.bold,
    color: AppColors.white,
  );
  static const TextStyle body = TextStyle(
    fontFamily: 'Manrope',
    fontSize: AppFontSizes.body,
    fontWeight: AppFontWeights.medium,
    color: AppColors.white,
  );
  static const TextStyle secondary = TextStyle(
    fontFamily: 'Manrope',
    fontSize: AppFontSizes.secondary,
    fontWeight: AppFontWeights.medium,
    color: AppColors.muted,
  );
  static const TextStyle caption = TextStyle(
    fontFamily: 'Manrope',
    fontSize: AppFontSizes.small,
    fontWeight: AppFontWeights.semibold,
    letterSpacing: 1.2,
    color: AppColors.muted,
  );
  static const TextStyle microLabel = TextStyle(
    fontFamily: 'Manrope',
    fontSize: AppFontSizes.micro,
    fontWeight: AppFontWeights.semibold,
    letterSpacing: 1.1,
    color: AppColors.muted,
  );
}
