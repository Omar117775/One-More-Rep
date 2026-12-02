import 'dart:math' as math;

import 'package:flutter/material.dart';

import '../../components/buttons.dart';
import '../../components/language_toggle_button.dart';
import '../../components/metal_text.dart';
import '../../core/connectivity_service.dart';
import '../../design/brand/animated_spartan_mark.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import '../connection/waking_status.dart';

/// Premium splash: metallic Spartan emblem over a black ember wash, the
/// "ONE MORE REP" wordmark in the display face, tagline and CTA into sign-in.
/// Motion is a single restrained staged entrance; reduced motion shows the
/// final state immediately. Hand-off to auth/home is the gate's fade.
class SplashScreen extends StatefulWidget {
  const SplashScreen({
    required this.onEnterArena,
    this.connectivity,
    super.key,
  });

  /// While the first health check runs (a sleeping server can take a minute)
  /// the splash shows the "Getting your account ready..." status.
  final ConnectivityService? connectivity;

  /// The root widget owns the auth gate; the splash only asks to show sign-in.
  final VoidCallback onEnterArena;

  @override
  State<SplashScreen> createState() => _SplashScreenState();
}

class _SplashScreenState extends State<SplashScreen>
    with TickerProviderStateMixin {
  late final AnimationController _entranceController;

  late final Animation<double> _titleOpacity;
  late final Animation<Offset> _titleSlide;
  late final Animation<double> _subtitleOpacity;
  late final Animation<double> _ctaOpacity;

  bool _motionStarted = false;

  @override
  void initState() {
    super.initState();

    _entranceController = AnimationController(
      vsync: this,
      duration: AppDurations.entrance,
    );

    _titleOpacity = CurvedAnimation(
      parent: _entranceController,
      curve: const Interval(0.15, 0.78, curve: Curves.easeOut),
    );
    _titleSlide = Tween<Offset>(begin: const Offset(0, 0.24), end: Offset.zero)
        .animate(
          CurvedAnimation(
            parent: _entranceController,
            curve: const Interval(0.15, 0.8, curve: Curves.easeOutCubic),
          ),
        );
    _subtitleOpacity = CurvedAnimation(
      parent: _entranceController,
      curve: const Interval(0.38, 0.9, curve: Curves.easeOut),
    );
    _ctaOpacity = CurvedAnimation(
      parent: _entranceController,
      curve: const Interval(0.6, 1.0, curve: Curves.easeOut),
    );
  }

  @override
  void dispose() {
    _entranceController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final animate = !MediaQuery.of(context).disableAnimations;
    if (animate && !_motionStarted) {
      _motionStarted = true;
      _entranceController.forward();
    }
    if (!animate) {
      _entranceController.value = 1;
    }

    return Scaffold(
      body: Stack(
        children: [
          const Positioned.fill(child: _AmbientBackground()),
          SafeArea(
            child: AnimatedBuilder(
              animation: _entranceController,
              builder: (context, _) {
                return LayoutBuilder(
                  builder: (context, constraints) {
                    // Keep the emblem bounded by both axes so compact
                    // landscape windows do not overflow; the page scrolls
                    // as a fallback.
                    final emblemSize = math
                        .min(
                          constraints.maxWidth - 72,
                          constraints.maxHeight * 0.46,
                        )
                        .clamp(88.0, 380.0);
                    return SingleChildScrollView(
                      child: ConstrainedBox(
                        constraints: BoxConstraints(
                          minHeight: constraints.maxHeight,
                        ),
                        child: Padding(
                          padding: const EdgeInsetsDirectional.fromSTEB(
                            AppSpacing.lg + AppSpacing.xxs,
                            // Room for the language toggle above the emblem.
                            AppSpacing.touchTarget,
                            AppSpacing.lg + AppSpacing.xxs,
                            AppSpacing.lg + AppSpacing.xxs,
                          ),
                          child: Column(
                            mainAxisAlignment: MainAxisAlignment.spaceBetween,
                            children: [
                              Column(
                                children: [
                                  AnimatedSpartanMark(size: emblemSize),
                                  const SizedBox(
                                    height: AppSpacing.lg + AppSpacing.xxs,
                                  ),
                                  SlideTransition(
                                    position: _titleSlide,
                                    child: Opacity(
                                      opacity: _titleOpacity.value,
                                      child: const FittedBox(
                                        fit: BoxFit.scaleDown,
                                        child: OmrMetalText(
                                          'ONE MORE REP',
                                          textAlign: TextAlign.center,
                                          style: AppText.display,
                                        ),
                                      ),
                                    ),
                                  ),
                                  const SizedBox(height: AppSpacing.sm),
                                  Opacity(
                                    opacity: _subtitleOpacity.value,
                                    child: Text(
                                      strings.splashTagline.toUpperCase(),
                                      textAlign: TextAlign.center,
                                      style: AppText.microLabel.copyWith(
                                        fontSize: AppFontSizes.small,
                                        letterSpacing: 2.4,
                                      ),
                                    ),
                                  ),
                                ],
                              ),
                              Column(
                                children: [
                                  Opacity(
                                    opacity: _ctaOpacity.value,
                                    child: OmrButton(
                                      label: strings.splashCta,
                                      onPressed: widget.onEnterArena,
                                    ),
                                  ),
                                  const SizedBox(height: AppSpacing.md),
                                  if (widget.connectivity != null)
                                    ListenableBuilder(
                                      listenable: widget.connectivity!,
                                      builder: (context, _) =>
                                          widget.connectivity!.state ==
                                              ConnectivityState.checking
                                          ? const Padding(
                                              padding: EdgeInsets.only(
                                                bottom: AppSpacing.md,
                                              ),
                                              child: WakingStatus(),
                                            )
                                          : const SizedBox.shrink(),
                                    ),
                                  Text(
                                    strings.splashMotto,
                                    textAlign: TextAlign.center,
                                    style: AppText.microLabel,
                                  ),
                                  const SizedBox(height: AppSpacing.sm),
                                ],
                              ),
                            ],
                          ),
                        ),
                      ),
                    );
                  },
                );
              },
            ),
          ),
          const SafeArea(
            child: Align(
              alignment: AlignmentDirectional.topEnd,
              child: Padding(
                padding: EdgeInsetsDirectional.only(end: AppSpacing.sm),
                child: LanguageToggleButton(),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

/// Black ember wash with a single hairline of gold glow at the top edge.
class _AmbientBackground extends StatelessWidget {
  const _AmbientBackground();

  @override
  Widget build(BuildContext context) {
    return const Stack(
      children: [
        Positioned.fill(
          child: DecoratedBox(
            decoration: BoxDecoration(gradient: AppGradients.ember),
          ),
        ),
        PositionedDirectional(
          top: 0,
          start: 0,
          end: 0,
          child: SizedBox(
            height: 1,
            child: DecoratedBox(
              decoration: BoxDecoration(
                gradient: LinearGradient(
                  colors: [
                    AppColors.transparent,
                    AppColors.silverDim,
                    AppColors.transparent,
                  ],
                ),
              ),
            ),
          ),
        ),
      ],
    );
  }
}
