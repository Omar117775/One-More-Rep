import 'package:flutter/material.dart';

import '../tokens.dart';

/// Central motion tokens: curves and extra durations beyond [AppDurations].
/// `AppDurations` (tokens.dart) stays the source of truth for shared
/// durations; [AppMotion] references it and adds the luxury-tier timings.
abstract final class AppMotion {
  // Durations (re-exported from AppDurations for one import site).
  static const Duration fast = AppDurations.fast;
  static const Duration medium = AppDurations.medium;
  static const Duration slow = Duration(milliseconds: 560);

  /// Long, cinematic moments (hero entrances, page fades).
  static const Duration emphasis = AppDurations.page;

  /// Loop period for breathing/halo effects.
  static const Duration breathe = Duration(milliseconds: 2600);

  /// Long shimmer sweep loop.
  static const Duration shimmer = Duration(milliseconds: 3400);

  /// Chart draw-in reveal.
  static const Duration chartReveal = Duration(milliseconds: 800);

  /// Stat tile numeric reveal.
  static const Duration statReveal = Duration(milliseconds: 650);

  /// Companion idle loop period.
  static const Duration companionCycle = Duration(milliseconds: 1200);

  /// Companion alert/pulse loop period.
  static const Duration companionPulse = Duration(milliseconds: 900);

  /// One full [SpartanLoader] loop (draw, fill, retract).
  static const Duration loaderCycle = Duration(milliseconds: 2400);

  /// Very slow ambient loop (splash embers).
  static const Duration ambientLoop = Duration(milliseconds: 14000);

  /// True when the platform asks for reduced motion
  /// (`MediaQuery.disableAnimations`). Every animation must consult this.
  static bool reduced(BuildContext context) =>
      MediaQuery.maybeDisableAnimationsOf(context) ?? false;

  /// [duration], or [Duration.zero] under reduced motion.
  static Duration resolve(BuildContext context, Duration duration) =>
      reduced(context) ? Duration.zero : duration;

  // Curves.
  static const Curve easeOut = Curves.easeOut;
  static const Curve easeOutCubic = Curves.easeOutCubic;
  static const Curve easeInCubic = Curves.easeInCubic;
  static const Curve easeInOut = Curves.easeInOut;

  /// Gentle overshoot settle used when nav icons / cards activate.
  static const Curve settle = Curves.easeOutBack;

  /// Standard page transition sweep.
  static const Curve page = Curves.easeOutCubic;

  /// Count-up / numeric reveal.
  static const Curve countUp = Curves.easeOutCubic;
}
