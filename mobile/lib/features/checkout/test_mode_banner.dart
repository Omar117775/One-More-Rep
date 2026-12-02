import 'package:flutter/material.dart';

import '../../design/app_icons.dart';
import '../../design/tokens.dart';

/// Prominent notice that a payment step is a TEST (no real payment).
class TestModeBanner extends StatelessWidget {
  const TestModeBanner({required this.text, super.key});

  final String text;

  @override
  Widget build(BuildContext context) {
    return Semantics(
      liveRegion: true,
      container: true,
      child: DecoratedBox(
        decoration: BoxDecoration(
          color: AppColors.warning.withValues(alpha: 0.16),
          borderRadius: BorderRadius.circular(AppRadii.md),
          border: Border.all(color: AppColors.warning),
        ),
        child: Padding(
          padding: const EdgeInsets.all(AppSpacing.md),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              const Icon(
                AppIcons.info,
                color: AppColors.warning,
                size: AppIconSizes.md,
              ),
              const SizedBox(width: AppSpacing.sm),
              Expanded(
                child: Text(
                  text,
                  style: AppText.body.copyWith(color: AppColors.warning),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
