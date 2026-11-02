import 'package:flutter/material.dart';

import '../design/tokens.dart';

/// Small pill label tinted with a semantic [color] (status, state badges).
class OmrStatusChip extends StatelessWidget {
  const OmrStatusChip({required this.label, required this.color, super.key});

  final String label;
  final Color color;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(
        horizontal: AppSpacing.sm,
        vertical: AppSpacing.xs / 2,
      ),
      decoration: BoxDecoration(
        color: color.withValues(alpha: 0.16),
        borderRadius: BorderRadius.circular(AppRadii.pill),
        border: Border.all(color: color.withValues(alpha: 0.5)),
      ),
      child: Text(label, style: AppText.microLabel.copyWith(color: color)),
    );
  }
}
