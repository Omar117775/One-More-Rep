import 'package:flutter/material.dart';

import '../../components/ember_backdrop.dart';
import '../../components/language_toggle_button.dart';
import '../../components/metal_text.dart';
import '../../design/brand/spartan_emblem.dart';
import '../../design/motion/app_motion.dart';
import '../../design/tokens.dart';

/// Shared frame for the sign-in and forgot-password screens: ember backdrop,
/// scroll-safe narrow column, emblem lockup, metallic start-aligned title and
/// a gold rule. Content is supplied by the screen.
class AuthFrame extends StatelessWidget {
  const AuthFrame({
    required this.title,
    required this.subtitle,
    required this.children,
    this.leading,
    super.key,
  });

  final String title;
  final String subtitle;
  final List<Widget> children;

  /// Optional back control shown above the lockup.
  final Widget? leading;

  static const double _columnMax = AppBreakpoints.contentMax * 0.65;

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: OmrEmberBackdrop(
        child: SafeArea(
          child: Center(
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: _columnMax),
              child: SingleChildScrollView(
                padding: const EdgeInsets.symmetric(
                  horizontal: AppSpacing.lg,
                  vertical: AppSpacing.md,
                ),
                child: _Entrance(
                  child: Stack(
                    children: [
                      Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          // With a back control, the language toggle shares its row.
                          if (leading != null)
                            Row(
                              children: [
                                Expanded(
                                  child: Align(
                                    alignment: AlignmentDirectional.centerStart,
                                    child: leading,
                                  ),
                                ),
                                const LanguageToggleButton(),
                              ],
                            ),
                          const SizedBox(height: AppSpacing.md),
                          const SpartanEmblem(size: 64, emphasis: 1.2),
                          const SizedBox(height: AppSpacing.lg),
                          OmrMetalText(
                            title,
                            style: AppText.headline.copyWith(
                              fontSize: AppFontSizes.headingLarge,
                              letterSpacing: 2,
                            ),
                          ),
                          const SizedBox(height: AppSpacing.xs),
                          Container(
                            width: AppSpacing.xxl,
                            height: AppNav.indicatorThickness,
                            decoration: BoxDecoration(
                              gradient: AppGradients.silver,
                              borderRadius: BorderRadius.circular(AppRadii.xs),
                            ),
                          ),
                          const SizedBox(height: AppSpacing.sm),
                          Text(subtitle, style: AppText.secondary),
                          const SizedBox(height: AppSpacing.lg),
                          ...children,
                        ],
                      ),
                      // Without one, it floats at the top end beside the
                      // emblem (start side), so the layout keeps its height.
                      if (leading == null)
                        const PositionedDirectional(
                          top: 0,
                          end: 0,
                          child: LanguageToggleButton(),
                        ),
                    ],
                  ),
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

/// One-shot fade and rise; renders the final state under reduced motion.
class _Entrance extends StatelessWidget {
  const _Entrance({required this.child});

  final Widget child;

  @override
  Widget build(BuildContext context) {
    if (AppMotion.reduced(context)) return child;
    return TweenAnimationBuilder<double>(
      tween: Tween(begin: 0, end: 1),
      duration: AppMotion.slow,
      curve: AppMotion.easeOutCubic,
      builder: (context, t, child) => Opacity(
        opacity: t,
        child: Transform.translate(
          offset: Offset(0, (1 - t) * AppSpacing.md),
          child: child,
        ),
      ),
      child: child,
    );
  }
}
