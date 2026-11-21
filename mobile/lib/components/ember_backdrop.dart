import 'package:flutter/material.dart';

import '../design/tokens.dart';

/// Full-bleed ember wash (warm near-black fading to deep black) used behind
/// hero areas and the auth/onboarding screens. Pure decoration: it adds no
/// semantics and no animation.
class OmrEmberBackdrop extends StatelessWidget {
  const OmrEmberBackdrop({required this.child, this.fadeHeight, super.key});

  final Widget child;

  /// When set, the wash covers only this height from the top and the rest is
  /// the plain page background.
  final double? fadeHeight;

  @override
  Widget build(BuildContext context) {
    if (fadeHeight == null) {
      return DecoratedBox(
        decoration: const BoxDecoration(gradient: AppGradients.ember),
        child: child,
      );
    }
    return Stack(
      children: [
        PositionedDirectional(
          start: 0,
          end: 0,
          top: 0,
          height: fadeHeight,
          child: const ExcludeSemantics(
            child: DecoratedBox(
              decoration: BoxDecoration(gradient: AppGradients.ember),
            ),
          ),
        ),
        child,
      ],
    );
  }
}
