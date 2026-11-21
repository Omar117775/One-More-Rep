import 'package:flutter/material.dart';

import '../design/tokens.dart';

/// Text filled with a named gradient (default: metallic silver). Use for
/// wordmarks and hero numerals only; body copy stays flat for legibility.
class OmrMetalText extends StatelessWidget {
  const OmrMetalText(
    this.text, {
    this.style = AppText.display,
    this.gradient = AppGradients.silver,
    this.textAlign,
    this.maxLines,
    super.key,
  });

  final String text;
  final TextStyle style;
  final Gradient gradient;
  final TextAlign? textAlign;
  final int? maxLines;

  @override
  Widget build(BuildContext context) {
    return ShaderMask(
      blendMode: BlendMode.srcIn,
      shaderCallback: (bounds) => gradient.createShader(bounds),
      child: Text(
        text,
        style: style.copyWith(color: AppColors.silverHigh),
        textAlign: textAlign,
        maxLines: maxLines,
        overflow: maxLines == null ? null : TextOverflow.ellipsis,
      ),
    );
  }
}
