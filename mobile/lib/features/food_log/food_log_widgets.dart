import 'package:flutter/material.dart';

import '../../components/meta_chip.dart';
import '../../components/status_chip.dart';
import '../../components/subscription_required.dart';
import '../../core/formatters.dart';
import '../../design/app_icons.dart';
import '../../design/tokens.dart';
import '../../localization/account_strings.dart';
import '../../localization/app_strings.dart';
import '../../localization/food_log_strings.dart';
import '../nutrition/nutrition_ui.dart';
import 'food_log_failure.dart';
import 'food_log_models.dart';

/// Parses a typed amount ("12", "12.5", "12,5"); null when not above zero.
double? parseAmountInput(String? raw) {
  final value = double.tryParse((raw ?? '').trim().replaceAll(',', '.'));
  return value != null && value > 0 && value.isFinite ? value : null;
}

String formatMg(AppStrings strings, double mg) =>
    '${formatDecimal(mg, locale: strings.localeName, maxDigits: 0)} '
    '${strings.unitMg}';

/// Single-select meal chips (Breakfast, Lunch, Dinner, Snack, Other).
class MealChips extends StatelessWidget {
  const MealChips({
    required this.selected,
    required this.onSelected,
    super.key,
  });

  final FoodMeal selected;
  final ValueChanged<FoodMeal> onSelected;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return Wrap(
      spacing: AppSpacing.xs,
      runSpacing: AppSpacing.xs,
      children: [
        for (final meal in FoodMeal.values)
          ChoiceChip(
            label: Text(strings.foodMealLabel(meal)),
            selected: meal == selected,
            onSelected: (_) => onSelected(meal),
          ),
      ],
    );
  }
}

/// kcal + macro chips for one set of nutrient values.
class FoodNutrientChips extends StatelessWidget {
  const FoodNutrientChips({required this.nutrients, super.key});

  final FoodNutrients nutrients;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return Wrap(
      spacing: AppSpacing.xs,
      runSpacing: AppSpacing.xs,
      children: [
        OmrMetaChip(
          icon: AppIcons.fire,
          text: formatKcal(strings, nutrients.kcal),
        ),
        OmrMetaChip(
          text:
              '${strings.nutritionProteinShort} ${formatGrams(strings, nutrients.proteinG)}',
        ),
        OmrMetaChip(
          text:
              '${strings.nutritionCarbsShort} ${formatGrams(strings, nutrients.carbsG)}',
        ),
        OmrMetaChip(
          text:
              '${strings.nutritionFatShort} ${formatGrams(strings, nutrients.fatG)}',
        ),
      ],
    );
  }
}

/// Engine-calculated preview of a parsed AI line before confirmation. Only
/// the values the server sent are shown (null is omitted, never zero); shows
/// nothing at all when there is nothing to show.
class FoodPreviewChips extends StatelessWidget {
  const FoodPreviewChips({required this.preview, super.key});

  final ParsedPreview preview;

  @override
  Widget build(BuildContext context) {
    if (preview.isEmpty) return const SizedBox.shrink();
    final strings = AppStrings.of(context);
    return Column(
      key: const ValueKey('food-preview'),
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Wrap(
          spacing: AppSpacing.xs,
          runSpacing: AppSpacing.xs,
          children: [
            if (preview.kcal != null)
              OmrMetaChip(
                icon: AppIcons.fire,
                text: formatKcal(strings, preview.kcal!),
              ),
            if (preview.proteinG != null)
              OmrMetaChip(
                text:
                    '${strings.nutritionProteinShort} ${formatGrams(strings, preview.proteinG!)}',
              ),
            if (preview.carbsG != null)
              OmrMetaChip(
                text:
                    '${strings.nutritionCarbsShort} ${formatGrams(strings, preview.carbsG!)}',
              ),
            if (preview.fatG != null)
              OmrMetaChip(
                text:
                    '${strings.nutritionFatShort} ${formatGrams(strings, preview.fatG!)}',
              ),
          ],
        ),
        const SizedBox(height: AppSpacing.xxs),
        Text(strings.foodPreviewSource, style: AppText.caption),
      ],
    );
  }
}

/// Data-quality / "Unreviewed" badge. Unreviewed foods are flagged so the user
/// knows the values are not verified.
class FoodQualityBadge extends StatelessWidget {
  const FoodQualityBadge({
    required this.reviewed,
    required this.quality,
    super.key,
  });

  final bool reviewed;
  final String? quality;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return reviewed
        ? OmrStatusChip(
            label: strings.foodQualityLabel(quality),
            color: AppColors.success,
          )
        : OmrStatusChip(
            label: strings.foodUnreviewed,
            color: AppColors.warning,
          );
  }
}

/// Failure text for a write, or the plan-required panel for a 403
/// `subscription_feature_required`.
class FoodFailureView extends StatelessWidget {
  const FoodFailureView({required this.failure, super.key});

  final FoodLogFailure failure;

  @override
  Widget build(BuildContext context) {
    if (failure.isFeatureRequired) {
      return SubscriptionFeatureRequiredPanel(feature: failure.feature);
    }
    final strings = AppStrings.of(context);
    return Semantics(
      liveRegion: true,
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Icon(
            AppIcons.error,
            color: AppColors.danger,
            size: AppIconSizes.sm,
          ),
          const SizedBox(width: AppSpacing.xs),
          Expanded(
            child: Text(
              strings.foodFailureText(failure),
              style: AppText.secondary.copyWith(color: AppColors.danger),
            ),
          ),
        ],
      ),
    );
  }
}
