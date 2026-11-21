import 'package:flutter/material.dart';

export 'tokens_effects.dart';

/// Central design tokens for the One More Rep trainee app.
/// Never hardcode colors, spacing, radii or durations in feature code.
///
/// Palette: OBSIDIAN GOLD (owner decision 2026-11-05). Balance is about 80%
/// black/graphite, 15% silver, 5% gold: gold is reserved for primary CTAs, the
/// active nav indicator, key highlights and PR/achievement accents. Dark-first.
/// See docs/design/DESIGN_TOKENS.md.
abstract final class AppColors {
  // The seven Obsidian Gold brand colors (exact values).
  /// Obsidian Black: main background.
  static const obsidianBlack = Color(0xFF090A0C);

  /// Metallic Gold: primary actions and highlights.
  static const metallicGold = Color(0xFFC6A45C);

  /// Platinum Silver: main text and icons.
  static const platinumSilver = Color(0xFFD5D7DA);

  /// Graphite: secondary surfaces.
  static const graphite = Color(0xFF25272B);

  /// Antique Gold: secondary gold details.
  static const antiqueGold = Color(0xFF8B713C);

  /// Muted Gray: secondary text.
  static const mutedGray = Color(0xFF85898F);

  /// Deep Surface: cards and elevated surfaces.
  static const deepSurface = Color(0xFF141619);

  // Aliases kept stable so screens compile.
  static const deepBlack = obsidianBlack;
  static const secondaryBlack = deepSurface;
  static const darkGraphite = graphite;

  // Bronze is an alias of the gold (derived accents stay in the family).
  static const metallicBronze = metallicGold;

  // Neutral type colors.
  static const warmWhite = platinumSilver;
  static const neutralGray = mutedGray;

  static const background = obsidianBlack;

  /// Top of ambient gradients (splash, hero headers): black with a trace of
  /// warm metal.
  static const backgroundAmbient = Color(0xFF14120E);
  static const surface = deepSurface;
  static const surfaceLight = graphite;

  /// Layer above graphite: pressed/selected rows, snackbars.
  static const surfaceHigh = Color(0xFF2D3035);

  /// Metallic surface gradient endpoints (see [AppGradients.metal]).
  static const surfaceMetal = Color(0xFF1B1D21);
  static const surfaceMetalHigh = Color(0xFF2B2D32);

  static const border = Color(0xFF2E3136);
  static const borderStrong = Color(0xFF454850);
  static const gold = metallicGold;

  /// Lighter gold for gradient highlights (derived from Metallic Gold).
  static const goldLight = Color(0xFFDCC083);
  static const goldDim = antiqueGold;
  static const bronze = metallicBronze;

  // Metallic silver family: type and edges on metal surfaces.
  static const silverHigh = Color(0xFFF1F2F4);
  static const silver = platinumSilver;
  static const silverMid = Color(0xFFA9ADB3);
  static const silverDim = Color(0xFF6B6F76);

  /// Ink color used on top of gold fills for AA contrast.
  static const onAccent = obsidianBlack;
  static const white = platinumSilver;
  static const muted = mutedGray;

  // Semantic colors, harmonized with the palette (slightly desaturated), each
  // >= 4.5:1 on Obsidian and Deep Surface (see contrast_test.dart).
  static const success = Color(0xFF5FBF8A);
  static const danger = Color(0xFFE97F74);
  static const warning = Color(0xFFD9A94C);
  static const info = Color(0xFF6BA6D6);
  static const barrier = Color(0xF0090A0C);

  /// Fully transparent; use instead of `Colors.transparent` outside design/.
  static const transparent = Color(0x00000000);
}

/// Light-surface tokens for the optional light variant (dark stays primary).
abstract final class AppColorsLight {
  static const background = Color(0xFFF6F6F4);
  static const surface = Color(0xFFECECE8);
  static const surfaceLight = Color(0xFFE0E0DA);
  static const border = Color(0xFFCFCFC8);
  static const text = Color(0xFF151517);

  /// Gold-family accent text on the light surfaces (AA on `background`).
  static const accent = Color(0xFF6F5A2B);
  // 4.5:1+ on surfaceLight.
  static const muted = Color(0xFF5C5F66);
}

/// 4-pt spacing scale.
abstract final class AppSpacing {
  /// 2dp: icon/label stacking gaps.
  static const double hairline = 2;
  static const double xxs = 4;
  static const double xs = 8;
  static const double compact = 8;
  static const double sm = 12;
  static const double md = 16;
  static const double lg = 24;
  static const double xl = 32;
  static const double xxl = 48;

  /// Minimum interactive size (Material / WCAG 2.5.5 guidance: 48dp).
  static const double touchTarget = 48;
}

/// Tight, disciplined radii. Cards and buttons stay at 6-10dp.
abstract final class AppRadii {
  static const double xs = 4;
  static const double sm = 6;
  static const double md = 8;
  static const double lg = 10;
  static const double pill = 999;
}

abstract final class AppDurations {
  static const Duration instant = Duration(milliseconds: 90);
  static const Duration fast = Duration(milliseconds: 220);
  static const Duration medium = Duration(milliseconds: 320);
  static const Duration page = Duration(milliseconds: 340);
  static const Duration entrance = Duration(milliseconds: 1700);
}

abstract final class AppBreakpoints {
  /// From this width the app shell uses a navigation rail instead of the
  /// bottom bar.
  static const double shell = 600;

  /// Maximum content width for centered layouts on large screens.
  static const double contentMax = 720;
}

/// Font families. [display] is Barlow Condensed (SIL OFL) for headings and
/// numbers; [body] is Manrope.
abstract final class AppFonts {
  static const String display = 'BarlowCondensed';
  static const String body = 'Manrope';
}

/// Font-size scale (logical px). Feature code must use these, not literals.
abstract final class AppFontSizes {
  static const double micro = 10;
  static const double caption = 11;
  static const double small = 12;
  static const double label = 12;
  static const double secondary = 13;
  static const double body = 14;
  static const double bodyLarge = 15;
  static const double subtitle = 16;
  static const double title = 20;
  static const double titleLarge = 22;
  static const double heading = 24;
  static const double headingLarge = 26;
  static const double headline = 30;
  static const double display = 40;
  static const double stat = 32;
  static const double statLarge = 48;
}

/// Font-weight scale.
abstract final class AppFontWeights {
  static const FontWeight medium = FontWeight.w500;
  static const FontWeight semibold = FontWeight.w600;
  static const FontWeight bold = FontWeight.w700;
  static const FontWeight heavy = FontWeight.w800;
}

/// Tabular (fixed-width) figures so stat columns do not jitter.
const List<FontFeature> kTabularFigures = [FontFeature.tabularFigures()];

/// Reusable text styles. Display and headings use Barlow Condensed, body copy
/// uses Manrope, stats use condensed tabular figures.
abstract final class AppText {
  static const TextStyle display = TextStyle(
    fontFamily: AppFonts.display,
    fontSize: AppFontSizes.display,
    fontWeight: AppFontWeights.heavy,
    letterSpacing: 1.6,
    height: 1.05,
    color: AppColors.white,
  );
  static const TextStyle headline = TextStyle(
    fontFamily: AppFonts.display,
    fontSize: AppFontSizes.headline,
    fontWeight: AppFontWeights.heavy,
    letterSpacing: 0.6,
    height: 1.1,
    color: AppColors.white,
  );
  static const TextStyle title = TextStyle(
    fontFamily: AppFonts.display,
    fontSize: AppFontSizes.title,
    fontWeight: AppFontWeights.bold,
    letterSpacing: 0.4,
    height: 1.15,
    color: AppColors.white,
  );

  /// Large numeric readout (stat tiles, timers).
  static const TextStyle stat = TextStyle(
    fontFamily: AppFonts.display,
    fontSize: AppFontSizes.stat,
    fontWeight: AppFontWeights.heavy,
    letterSpacing: 0.4,
    height: 1.0,
    fontFeatures: kTabularFigures,
    color: AppColors.white,
  );
  static const TextStyle statLarge = TextStyle(
    fontFamily: AppFonts.display,
    fontSize: AppFontSizes.statLarge,
    fontWeight: AppFontWeights.heavy,
    letterSpacing: 0.4,
    height: 1.0,
    fontFeatures: kTabularFigures,
    color: AppColors.white,
  );
  static const TextStyle body = TextStyle(
    fontFamily: AppFonts.body,
    fontSize: AppFontSizes.body,
    fontWeight: AppFontWeights.medium,
    color: AppColors.white,
  );
  static const TextStyle secondary = TextStyle(
    fontFamily: AppFonts.body,
    fontSize: AppFontSizes.secondary,
    fontWeight: AppFontWeights.medium,
    color: AppColors.muted,
  );
  static const TextStyle caption = TextStyle(
    fontFamily: AppFonts.body,
    fontSize: AppFontSizes.small,
    fontWeight: AppFontWeights.semibold,
    letterSpacing: 1.0,
    color: AppColors.muted,
  );
  static const TextStyle microLabel = TextStyle(
    fontFamily: AppFonts.body,
    fontSize: AppFontSizes.micro,
    fontWeight: AppFontWeights.semibold,
    letterSpacing: 1.0,
    color: AppColors.muted,
  );

  /// Button label: condensed, tracked, strong.
  static const TextStyle button = TextStyle(
    fontFamily: AppFonts.display,
    fontSize: AppFontSizes.subtitle + 2,
    fontWeight: AppFontWeights.bold,
    letterSpacing: 1.2,
  );
}
