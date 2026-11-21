import 'package:flutter/material.dart';

import '../design/tokens.dart';

/// Small pill with an optional leading icon, used for metadata (muscle group,
/// duration, counts) on cards and detail screens.
class OmrMetaChip extends StatelessWidget {
  const OmrMetaChip({required this.text, this.icon, super.key});

  final String text;
  final IconData? icon;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(
        horizontal: AppSpacing.sm,
        vertical: AppSpacing.xxs,
      ),
      decoration: BoxDecoration(
        color: AppColors.surfaceLight,
        borderRadius: BorderRadius.circular(AppRadii.pill),
        border: Border.all(color: AppColors.border),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          if (icon != null) ...[
            Icon(icon, size: 13, color: AppColors.silver),
            const SizedBox(width: AppSpacing.xxs),
          ],
          Flexible(
            child: Text(
              text,
              maxLines: 2,
              overflow: TextOverflow.ellipsis,
              style: AppText.microLabel.copyWith(
                fontSize: AppFontSizes.small,
                letterSpacing: 0.2,
              ),
            ),
          ),
        ],
      ),
    );
  }
}
