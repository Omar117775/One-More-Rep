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
    this.accent = AppColors.silver,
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
      style: AppText.stat.copyWith(fontSize: AppFontSizes.headline),
      maxLines: 1,
      overflow: TextOverflow.ellipsis,
    );

    if (animated && countValue != null && countFormat != null) {
      valueWidget = CountUpNumber(
        value: countValue!,
        format: countFormat!,
        style: AppText.stat.copyWith(fontSize: AppFontSizes.headline),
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
        gradient: AppGradients.metal,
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
            child: Icon(icon, color: accent, size: AppIconSizes.md),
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

/// Static stat tile: caption label, large tabular value with optional unit,
/// and an optional delta/caption line. Use in grids of 2-3 across.
class OmrStatTile extends StatelessWidget {
  const OmrStatTile({
    required this.label,
    required this.value,
    this.unit,
    this.caption,
    this.captionColor = AppColors.muted,
    super.key,
  });

  final String label;
  final String value;
  final String? unit;
  final String? caption;
  final Color captionColor;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(AppSpacing.md),
      decoration: BoxDecoration(
        gradient: AppGradients.metal,
        borderRadius: BorderRadius.circular(AppRadii.md),
        border: Border.all(color: AppColors.border),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        mainAxisSize: MainAxisSize.min,
        children: [
          Text(
            label.toUpperCase(),
            style: AppText.caption,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
          ),
          const SizedBox(height: AppSpacing.xs),
          FittedBox(
            fit: BoxFit.scaleDown,
            alignment: AlignmentDirectional.centerStart,
            child: Row(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.baseline,
              textBaseline: TextBaseline.alphabetic,
              children: [
                Text(value, style: AppText.stat),
                if (unit != null) ...[
                  const SizedBox(width: AppSpacing.xxs),
                  Text(
                    unit!,
                    style: AppText.title.copyWith(color: AppColors.silverMid),
                  ),
                ],
              ],
            ),
          ),
          if (caption != null) ...[
            const SizedBox(height: AppSpacing.xxs),
            Text(
              caption!,
              style: AppText.secondary.copyWith(color: captionColor),
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
            ),
          ],
        ],
      ),
    );
  }
}
