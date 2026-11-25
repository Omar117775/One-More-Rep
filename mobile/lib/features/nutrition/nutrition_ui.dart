import 'dart:math' as math;

import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../../components/common.dart';
import '../../components/meta_chip.dart';
import '../../components/status_chip.dart';
import '../../core/formatters.dart';
import '../../design/tokens.dart';
import '../../localization/ai_strings.dart';
import '../../localization/app_strings.dart';
import 'nutrition.dart';
import 'nutrition_draft.dart';
import '../../design/app_icons.dart';

/// Localized label of a food unit.
String foodUnitLabel(AppStrings strings, FoodUnit unit) => switch (unit) {
  FoodUnit.g => strings.foodUnitG,
  FoodUnit.kg => strings.foodUnitKg,
  FoodUnit.ml => strings.foodUnitMl,
  FoodUnit.l => strings.foodUnitL,
  FoodUnit.piece => strings.foodUnitPiece,
  FoodUnit.cup => strings.foodUnitCup,
  FoodUnit.tbsp => strings.foodUnitTbsp,
  FoodUnit.tsp => strings.foodUnitTsp,
  FoodUnit.serving => strings.foodUnitServing,
};

/// Localized abbreviated weekday for a backend `day_of_week` (1 = Monday).
String weekdayShort(String locale, int dayOfWeek) {
  // 2024-01-01 is a Monday.
  final date = DateTime(2024, 1, dayOfWeek.clamp(1, 7));
  return DateFormat.E(locale == 'ar' ? 'ar' : 'en').format(date);
}

/// Label of a plan day: weekday name, or "Every day" for a null day.
String planDayLabel(AppStrings strings, int? dayOfWeek) => dayOfWeek == null
    ? strings.nutritionEveryDay
    : weekdayShort(strings.localeName, dayOfWeek);

String nutritionIssueText(AppStrings strings, NutritionIssue issue) =>
    switch (issue) {
      NutritionIssue.required => strings.issueRequired,
      NutritionIssue.titleLength => strings.nutIssueTitle,
      NutritionIssue.notesLength => strings.nutIssueNotes,
      NutritionIssue.textLength => strings.nutIssueText,
      NutritionIssue.number => strings.nutIssueNumber,
      NutritionIssue.time => strings.nutIssueTime,
      NutritionIssue.dateOrder => strings.nutIssueDates,
      NutritionIssue.noDays => strings.nutIssueNoDays,
      NutritionIssue.noMeals => strings.nutIssueNoMeals,
      NutritionIssue.noItems => strings.nutIssueNoItems,
      NutritionIssue.tooManyMeals ||
      NutritionIssue.tooManyItems => strings.nutIssueTooMany,
    };

String formatKcal(AppStrings strings, double kcal) =>
    '${formatDecimal(kcal, locale: strings.localeName, maxDigits: 0)} '
    '${strings.unitKcal}';

String formatGrams(AppStrings strings, double grams) =>
    '${formatDecimal(grams, locale: strings.localeName, maxDigits: 1)} '
    '${strings.unitGrams}';

/// kcal + protein/carbs/fat chips for a set of totals.
class MacroChips extends StatelessWidget {
  const MacroChips({required this.totals, super.key});

  final NutritionTotals totals;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return Wrap(
      spacing: AppSpacing.sm,
      runSpacing: AppSpacing.xs,
      children: [
        OmrMetaChip(
          icon: AppIcons.fire,
          text: formatKcal(strings, totals.kcal),
        ),
        OmrMetaChip(
          text:
              '${strings.nutritionProteinShort} ${formatGrams(strings, totals.proteinG)}',
        ),
        OmrMetaChip(
          text:
              '${strings.nutritionCarbsShort} ${formatGrams(strings, totals.carbsG)}',
        ),
        OmrMetaChip(
          text:
              '${strings.nutritionFatShort} ${formatGrams(strings, totals.fatG)}',
        ),
      ],
    );
  }
}

/// A plan in a list: title, source + coach badge, active state, totals.
/// [readOnlyHistory] marks a coach plan whose nutrition service has lapsed.
class NutritionPlanCard extends StatelessWidget {
  const NutritionPlanCard({
    required this.plan,
    required this.onTap,
    this.coachName,
    this.readOnlyHistory = false,
    super.key,
  });

  final NutritionPlan plan;
  final VoidCallback onTap;
  final String? coachName;
  final bool readOnlyHistory;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return Padding(
      padding: const EdgeInsets.only(bottom: AppSpacing.md),
      child: OmrCard(
        metal: true,
        onTap: onTap,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Expanded(
                  child: Text(
                    plan.title,
                    style: AppText.title.copyWith(fontSize: AppFontSizes.title),
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                  ),
                ),
                const SizedBox(width: AppSpacing.sm),
                OmrStatusChip(
                  label: plan.isActive
                      ? strings.trainActive
                      : strings.programsInactive,
                  color: plan.isActive ? AppColors.silver : AppColors.muted,
                ),
              ],
            ),
            const SizedBox(height: AppSpacing.sm),
            Wrap(
              spacing: AppSpacing.sm,
              runSpacing: AppSpacing.xs,
              children: [
                OmrMetaChip(
                  icon: plan.isCoach ? AppIcons.groups : AppIcons.profile,
                  text: plan.isCoach
                      ? (coachName ?? strings.nutritionSourceCoach)
                      : strings.nutritionSourceOwn,
                ),
                if (plan.isAi)
                  OmrMetaChip(icon: AppIcons.ai, text: strings.aiAiBadge),
                if (plan.isCoach)
                  OmrMetaChip(
                    icon: AppIcons.lock,
                    text: readOnlyHistory
                        ? strings.nutritionHistoryReadOnly
                        : strings.programsReadOnlyChip,
                  ),
              ],
            ),
            const SizedBox(height: AppSpacing.md),
            _PlanFigure(figure: plan.dailyFigure),
          ],
        ),
      ),
    );
  }
}

/// Macro chips for a plan's per-day figure with an explicit label, so a
/// weekly sum is never shown as a daily amount.
class _PlanFigure extends StatelessWidget {
  const _PlanFigure({required this.figure});

  final NutritionDailyFigure figure;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final label = switch (figure.kind) {
      DailyFigureKind.perDay => strings.nutritionPerDay,
      DailyFigureKind.averagePerDay => strings.nutritionAvgPerDay,
      DailyFigureKind.planTotal => strings.nutritionPlanTotal,
    };
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(label, style: AppText.caption),
        const SizedBox(height: AppSpacing.xs),
        MacroSummary(totals: figure.totals, ringSize: 76),
      ],
    );
  }
}

/// Calorie shares of the three macros (4/4/9 kcal per gram). Display only:
/// the figures themselves always come from the backend totals.
({double protein, double carbs, double fat}) macroShares(
  NutritionTotals totals,
) {
  final p = totals.proteinG * 4;
  final c = totals.carbsG * 4;
  final f = totals.fatG * 9;
  final sum = p + c + f;
  if (sum <= 0) return (protein: 0, carbs: 0, fat: 0);
  return (protein: p / sum, carbs: c / sum, fat: f / sum);
}

/// Colors for protein, carbohydrates and fat (tokens only).
abstract final class MacroColors {
  static const protein = AppColors.silver;
  static const carbs = AppColors.silver;
  static const fat = AppColors.silverDim;
}

/// Kcal ring (macro split as arcs, kcal in the center) beside macro bars.
class MacroSummary extends StatelessWidget {
  const MacroSummary({required this.totals, this.ringSize = 96, super.key});

  final NutritionTotals totals;
  final double ringSize;

  @override
  Widget build(BuildContext context) {
    return Row(
      children: [
        MacroRing(totals: totals, size: ringSize),
        const SizedBox(width: AppSpacing.md),
        Expanded(child: MacroBars(totals: totals)),
      ],
    );
  }
}

/// Segmented ring: arc length is each macro's calorie share; the center shows
/// the kcal figure in tabular numerals. Static (no animation).
class MacroRing extends StatelessWidget {
  const MacroRing({required this.totals, this.size = 96, super.key});

  final NutritionTotals totals;
  final double size;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final shares = macroShares(totals);
    final stroke = size * 0.1;
    return Semantics(
      label: formatKcal(strings, totals.kcal),
      excludeSemantics: true,
      child: SizedBox.square(
        dimension: size,
        child: Stack(
          alignment: Alignment.center,
          children: [
            CustomPaint(
              size: Size.square(size),
              painter: _MacroRingPainter(
                shares: [shares.protein, shares.carbs, shares.fat],
                colors: const [
                  MacroColors.protein,
                  MacroColors.carbs,
                  MacroColors.fat,
                ],
                track: AppColors.surfaceHigh,
                stroke: stroke,
              ),
            ),
            Padding(
              padding: EdgeInsets.all(stroke + AppSpacing.xxs),
              child: FittedBox(
                fit: BoxFit.scaleDown,
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Text(
                      formatDecimal(
                        totals.kcal,
                        locale: strings.localeName,
                        maxDigits: 0,
                      ),
                      style: AppText.stat.copyWith(
                        fontSize: size * 0.26,
                        color: AppColors.silverHigh,
                      ),
                    ),
                    Text(strings.unitKcal, style: AppText.microLabel),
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

class _MacroRingPainter extends CustomPainter {
  _MacroRingPainter({
    required this.shares,
    required this.colors,
    required this.track,
    required this.stroke,
  });

  final List<double> shares;
  final List<Color> colors;
  final Color track;
  final double stroke;

  @override
  void paint(Canvas canvas, Size size) {
    final rect = Offset.zero & size;
    final arc = rect.deflate(stroke / 2);
    final paint = Paint()
      ..style = PaintingStyle.stroke
      ..strokeWidth = stroke
      ..color = track;
    canvas.drawArc(arc, 0, math.pi * 2, false, paint);
    const gap = 0.04;
    var start = -math.pi / 2;
    for (var i = 0; i < shares.length; i++) {
      final sweep = shares[i] * math.pi * 2;
      if (sweep <= 0) continue;
      paint.color = colors[i];
      final drawn = sweep > gap * 2 ? sweep - gap : sweep;
      canvas.drawArc(arc, start + (sweep - drawn) / 2, drawn, false, paint);
      start += sweep;
    }
  }

  @override
  bool shouldRepaint(_MacroRingPainter old) =>
      old.shares != shares || old.stroke != stroke || old.track != track;
}

/// Three labelled bars (protein, carbs, fat): fill is the calorie share,
/// the value is the gram amount.
class MacroBars extends StatelessWidget {
  const MacroBars({required this.totals, super.key});

  final NutritionTotals totals;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final shares = macroShares(totals);
    return Column(
      mainAxisSize: MainAxisSize.min,
      children: [
        _MacroBarRow(
          label: strings.nutritionProteinShort,
          grams: formatGrams(strings, totals.proteinG),
          share: shares.protein,
          color: MacroColors.protein,
        ),
        const SizedBox(height: AppSpacing.xs),
        _MacroBarRow(
          label: strings.nutritionCarbsShort,
          grams: formatGrams(strings, totals.carbsG),
          share: shares.carbs,
          color: MacroColors.carbs,
        ),
        const SizedBox(height: AppSpacing.xs),
        _MacroBarRow(
          label: strings.nutritionFatShort,
          grams: formatGrams(strings, totals.fatG),
          share: shares.fat,
          color: MacroColors.fat,
        ),
      ],
    );
  }
}

class _MacroBarRow extends StatelessWidget {
  const _MacroBarRow({
    required this.label,
    required this.grams,
    required this.share,
    required this.color,
  });

  final String label;
  final String grams;
  final double share;
  final Color color;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        // The value never overflows: capped at the row width and scaled down
        // only when it does not fit (320 dp at large text, Arabic "جم").
        LayoutBuilder(
          builder: (context, constraints) => Row(
            children: [
              Expanded(
                child: Text(
                  label,
                  style: AppText.microLabel,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                ),
              ),
              ConstrainedBox(
                constraints: BoxConstraints(maxWidth: constraints.maxWidth),
                child: FittedBox(
                  fit: BoxFit.scaleDown,
                  alignment: AlignmentDirectional.centerEnd,
                  child: Text(
                    grams,
                    style: AppText.secondary.copyWith(
                      color: AppColors.white,
                      fontFeatures: kTabularFigures,
                    ),
                  ),
                ),
              ),
            ],
          ),
        ),
        const SizedBox(height: AppSpacing.hairline),
        ClipRRect(
          borderRadius: BorderRadius.circular(AppRadii.xs),
          child: LinearProgressIndicator(
            value: share.clamp(0.0, 1.0),
            minHeight: AppSpacing.xxs,
            backgroundColor: AppColors.surfaceHigh,
            valueColor: AlwaysStoppedAnimation(color),
          ),
        ),
      ],
    );
  }
}
