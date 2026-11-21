import 'package:flutter/material.dart';

import '../core/formatters.dart';
import '../design/tokens.dart';
import '../localization/app_strings.dart';

/// Program-day header: gold "Day N" badge plus the day name (falls back to
/// "Day N" when the day is unnamed). Shared by the program and assignment
/// detail day cards.
class OmrDayHeader extends StatelessWidget {
  const OmrDayHeader({required this.dayNumber, required this.name, super.key});

  final int dayNumber;
  final String name;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final label =
        '${strings.dayLabel} ${formatInteger(dayNumber, locale: strings.localeName)}';
    return Row(
      children: [
        Container(
          width: 44,
          height: 44,
          alignment: Alignment.center,
          decoration: BoxDecoration(
            color: AppColors.silver.withValues(alpha: 0.18),
            borderRadius: BorderRadius.circular(AppRadii.sm),
            border: Border.all(color: AppColors.silver.withValues(alpha: 0.4)),
          ),
          child: Text(
            label,
            textAlign: TextAlign.center,
            style: AppText.microLabel.copyWith(
              color: AppColors.silver,
              fontSize: AppFontSizes.micro,
              letterSpacing: 0,
            ),
          ),
        ),
        const SizedBox(width: AppSpacing.md),
        Expanded(
          child: Text(
            name.isEmpty ? label : name,
            style: AppText.title,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
          ),
        ),
      ],
    );
  }
}
