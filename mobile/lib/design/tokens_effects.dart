import 'package:flutter/material.dart';

import 'tokens.dart';

/// Named, limited gradients. Subtle by design: they add depth, not color.
abstract final class AppGradients {
  /// Primary action fill and active emphasis.
  static const LinearGradient gold = LinearGradient(
    begin: Alignment.topCenter,
    end: Alignment.bottomCenter,
    colors: [AppColors.goldLight, AppColors.gold],
  );

  /// Metallic silver for type and thin edges.
  static const LinearGradient silver = LinearGradient(
    begin: Alignment.topLeft,
    end: Alignment.bottomRight,
    colors: [AppColors.silverHigh, AppColors.silverMid, AppColors.silver],
    stops: [0.0, 0.55, 1.0],
  );

  /// Brushed-metal card surface (graphite, a hint of light at the top-left).
  static const LinearGradient metal = LinearGradient(
    begin: Alignment.topLeft,
    end: Alignment.bottomRight,
    colors: [AppColors.surfaceMetalHigh, AppColors.surfaceMetal],
  );

  /// Dark ember wash for hero areas and splash.
  static const LinearGradient ember = LinearGradient(
    begin: Alignment.topCenter,
    end: Alignment.bottomCenter,
    colors: [AppColors.backgroundAmbient, AppColors.background],
  );
}

/// Restrained elevation: depth comes from layering and edges, not glow.
abstract final class AppShadows {
  static const List<BoxShadow> none = [];

  static const List<BoxShadow> low = [
    BoxShadow(color: Color(0x66000000), blurRadius: 8, offset: Offset(0, 2)),
  ];

  static const List<BoxShadow> raised = [
    BoxShadow(color: Color(0x99000000), blurRadius: 20, offset: Offset(0, 8)),
  ];

  /// Single permitted accent glow (primary focus moments only).
  static const List<BoxShadow> goldGlow = [
    BoxShadow(color: Color(0x33C6A45C), blurRadius: 18),
  ];
}

/// Icon size scale (logical px).
abstract final class AppIconSizes {
  static const double xs = 16;
  static const double sm = 20;
  static const double md = 24;
  static const double lg = 32;
  static const double xl = 48;
}

/// Navigation shell metrics.
abstract final class AppNav {
  static const double barHeight = 64;
  static const double railWidth = 88;

  /// Thickness of the gold active indicator line.
  static const double indicatorThickness = 3;
  static const double indicatorWidth = 28;
}
