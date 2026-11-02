import 'package:flutter/material.dart';

import '../design/motion/app_motion.dart';
import '../design/motion/count_up_number.dart';
import '../design/tokens.dart';

/// Animated summary tile used on the home dashboard. The value slides in with
/// a single-shot motion; static when reduced motion is enabled. When
/// [countValue] is provided the number counts up through [countFormat] and
/// settles on [value] (the exact same final string in both cases).
class AnimatedStatTile extends StatelessWidget {
  const AnimatedStatTile({
    required this.icon,
    required this.label,
    required this.value,
    this.caption,
    this.accent = AppColors.goldLight,
    this.countValue,
    this.countFormat,
    super.key,
  });

  final IconData icon;
  final String label;
  final String value;
  final String? caption;
  final Color accent;

  /// Numeric source for the count-up reveal; the final frame formats this
  /// value so the visible end state matches [value] exactly.
  final double? countValue;

  /// Formats the interpolated number (e.g. localized decimal + unit).
  final String Function(double value)? countFormat;

  @override
  Widget build(BuildContext context) {
    final animated = !MediaQuery.of(context).disableAnimations;

    final header = Text(
      label,
      style: AppText.caption,
      maxLines: 1,
      overflow: TextOverflow.ellipsis,
    );

    Widget valueWidget = Text(
      value,
      style: AppText.headline.copyWith(fontSize: AppFontSizes.headingLarge),
      maxLines: 1,
      overflow: TextOverflow.ellipsis,
    );

    if (animated && countValue != null && countFormat != null) {
      valueWidget = CountUpNumber(
        value: countValue!,
        format: countFormat!,
        style: AppText.headline.copyWith(fontSize: AppFontSizes.headingLarge),
      );
    } else if (animated) {
      valueWidget = TweenAnimationBuilder<double>(
        tween: Tween(begin: 0, end: 1),
        duration: AppMotion.statReveal,
        curve: AppMotion.easeOutCubic,
        builder: (context, t, child) {
          return Transform.translate(
            offset: Offset(0, (1 - t) * 8),
            child: Opacity(opacity: t, child: child),
          );
        },
        child: valueWidget,
      );
    }

    return Container(
      padding: const EdgeInsets.all(AppSpacing.md),
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(AppRadii.md),
        border: Border.all(color: AppColors.border),
      ),
      child: Row(
        children: [
          Container(
            width: 44,
            height: 44,
            decoration: BoxDecoration(
              borderRadius: BorderRadius.circular(AppRadii.sm),
              color: accent.withValues(alpha: 0.14),
              border: Border.all(color: accent.withValues(alpha: 0.4)),
            ),
            child: Icon(icon, color: accent, size: 24),
          ),
          const SizedBox(width: AppSpacing.md),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                header,
                valueWidget,
                if (caption != null)
                  Text(
                    caption!,
                    style: AppText.secondary.copyWith(
                      fontSize: AppFontSizes.small,
                    ),
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                  ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}
