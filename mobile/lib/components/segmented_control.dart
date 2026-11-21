import 'package:flutter/material.dart';

import '../design/motion/app_motion.dart';
import '../design/tokens.dart';

/// One option of an [OmrSegmentedControl].
class OmrSegment<T> {
  const OmrSegment({required this.value, required this.label, this.icon});

  final T value;
  final String label;
  final IconData? icon;
}

/// Compact segmented control: graphite track, gold-edged selected segment.
/// Labels are condensed and ellipsized, so it holds up at 320dp and with
/// large text. Segments flip order automatically in RTL.
class OmrSegmentedControl<T> extends StatelessWidget {
  const OmrSegmentedControl({
    required this.segments,
    required this.selected,
    required this.onChanged,
    super.key,
  });

  final List<OmrSegment<T>> segments;
  final T selected;
  final ValueChanged<T> onChanged;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(AppSpacing.xxs),
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(AppRadii.md),
        border: Border.all(color: AppColors.border),
      ),
      child: Row(
        children: [
          for (final segment in segments)
            Expanded(
              child: _SegmentButton(
                segment: segment,
                selected: segment.value == selected,
                onTap: () => onChanged(segment.value),
              ),
            ),
        ],
      ),
    );
  }
}

class _SegmentButton<T> extends StatelessWidget {
  const _SegmentButton({
    required this.segment,
    required this.selected,
    required this.onTap,
  });

  final OmrSegment<T> segment;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final color = selected ? AppColors.silver : AppColors.muted;
    return Semantics(
      button: true,
      selected: selected,
      label: segment.label,
      // excludeSemantics drops the InkWell's tap action, so expose it here or
      // TalkBack/VoiceOver cannot activate the segment (QA 2026-11-17).
      onTap: onTap,
      excludeSemantics: true,
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(AppRadii.sm),
        child: AnimatedContainer(
          duration: AppMotion.resolve(context, AppDurations.fast),
          constraints: const BoxConstraints(
            minHeight: AppSpacing.touchTarget - AppSpacing.xs,
          ),
          padding: const EdgeInsets.symmetric(horizontal: AppSpacing.xs),
          alignment: AlignmentDirectional.center,
          decoration: BoxDecoration(
            color: selected ? AppColors.surfaceHigh : AppColors.transparent,
            borderRadius: BorderRadius.circular(AppRadii.sm),
            border: Border.all(
              color: selected ? AppColors.silver : AppColors.transparent,
            ),
          ),
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              if (segment.icon != null) ...[
                Icon(segment.icon, size: AppIconSizes.xs, color: color),
                const SizedBox(width: AppSpacing.xxs),
              ],
              Flexible(
                child: Text(
                  segment.label,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: AppText.title.copyWith(
                    fontSize: AppFontSizes.subtitle,
                    color: color,
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
