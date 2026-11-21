import 'package:flutter/material.dart';

import '../design/motion/progress_ring_bar.dart';
import '../design/tokens.dart';

/// Gold progress ring with a centered value (tabular numerals) and optional
/// caption. Animates once; static under reduced motion (via [ProgressRingBar]).
class OmrProgressRing extends StatelessWidget {
  const OmrProgressRing({
    required this.value,
    required this.centerLabel,
    this.caption,
    this.size = 96,
    this.strokeWidth = 8,
    super.key,
  });

  /// Progress in 0..1.
  final double value;
  final String centerLabel;
  final String? caption;
  final double size;
  final double strokeWidth;

  @override
  Widget build(BuildContext context) {
    return Semantics(
      label: caption == null ? centerLabel : '$centerLabel $caption',
      excludeSemantics: true,
      child: SizedBox.square(
        dimension: size,
        child: Stack(
          alignment: Alignment.center,
          children: [
            ProgressRingBar(value: value, size: size, strokeWidth: strokeWidth),
            Padding(
              padding: EdgeInsets.all(strokeWidth + AppSpacing.xxs),
              child: FittedBox(
                fit: BoxFit.scaleDown,
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Text(
                      centerLabel,
                      style: AppText.stat.copyWith(
                        fontSize: size * 0.28,
                        color: AppColors.silverHigh,
                      ),
                    ),
                    if (caption != null)
                      Text(caption!, style: AppText.microLabel),
                  ],
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}
