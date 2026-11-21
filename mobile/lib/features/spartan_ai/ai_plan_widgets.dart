import 'package:flutter/material.dart';

import '../../components/buttons.dart';
import '../../components/common.dart';
import '../../components/meta_chip.dart';
import '../../components/status_chip.dart';
import '../../components/subscription_required.dart';
import '../../core/formatters.dart';
import '../../design/app_icons.dart';
import '../../design/motion/app_motion.dart';
import '../../design/tokens.dart';
import '../../localization/ai_strings.dart';
import '../../localization/app_strings.dart';
import '../../localization/count_strings.dart';
import '../nutrition/nutrition_ui.dart';
import '../programs/program_ui.dart';
import 'ai_chat_widgets.dart';
import 'ai_failure.dart';
import 'ai_models.dart';
import 'ai_view_model.dart';

/// Shared frame of both plan previews: label row, body and the single
/// primary action with its saved/failed feedback.
class _PlanFrame extends StatelessWidget {
  const _PlanFrame({
    required this.icon,
    required this.label,
    required this.state,
    required this.actionLabel,
    required this.onAction,
    required this.children,
  });

  final IconData icon;
  final String label;
  final AiAdoptionState state;
  final String actionLabel;
  final VoidCallback onAction;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final failure = state.failure;
    return OmrCard(
      metal: true,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Icon(icon, size: AppIconSizes.xs, color: AppColors.silver),
              const SizedBox(width: AppSpacing.xs),
              Expanded(child: Text(label, style: AppText.microLabel)),
              if (state.saved)
                OmrStatusChip(
                  label: strings.aiSavedBadge,
                  color: AppColors.success,
                ),
            ],
          ),
          const SizedBox(height: AppSpacing.sm),
          ...children,
          const SizedBox(height: AppSpacing.md),
          if (failure != null) ...[
            if (failure.kind == AiFailureKind.featureRequired)
              SubscriptionFeatureRequiredPanel(feature: failure.feature)
            else if (failure.kind == AiFailureKind.subscription)
              const SubscriptionRequiredPanel()
            else if (failure.kind == AiFailureKind.activation)
              const AiActivationPanel()
            else
              ErrorBanner(text: strings.aiFailureText(failure)),
            const SizedBox(height: AppSpacing.sm),
          ],
          OmrButton(
            key: const ValueKey('ai-plan-action'),
            label: actionLabel,
            icon: AppIcons.add,
            loading: state.busy,
            onPressed: onAction,
          ),
        ],
      ),
    );
  }
}

/// A collapsible day: header row with count, body when expanded. Animates
/// only when motion is allowed.
class _DayTile extends StatefulWidget {
  const _DayTile({
    required this.title,
    required this.subtitle,
    required this.child,
    this.initiallyExpanded = false,
    super.key,
  });

  final String title;
  final String subtitle;
  final Widget child;
  final bool initiallyExpanded;

  @override
  State<_DayTile> createState() => _DayTileState();
}

class _DayTileState extends State<_DayTile> {
  late bool _open = widget.initiallyExpanded;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(top: AppSpacing.xs),
      child: DecoratedBox(
        decoration: BoxDecoration(
          color: AppColors.surfaceLight,
          borderRadius: BorderRadius.circular(AppRadii.md),
          border: Border.all(color: AppColors.border),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Semantics(
              button: true,
              expanded: _open,
              child: InkWell(
                borderRadius: BorderRadius.circular(AppRadii.md),
                onTap: () => setState(() => _open = !_open),
                child: ConstrainedBox(
                  constraints: const BoxConstraints(
                    minHeight: AppSpacing.touchTarget,
                  ),
                  child: Padding(
                    padding: const EdgeInsets.symmetric(
                      horizontal: AppSpacing.sm,
                      vertical: AppSpacing.xs,
                    ),
                    child: Row(
                      children: [
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(
                                widget.title,
                                style: AppText.body.copyWith(
                                  color: AppColors.silverHigh,
                                  fontWeight: AppFontWeights.semibold,
                                ),
                              ),
                              Text(widget.subtitle, style: AppText.caption),
                            ],
                          ),
                        ),
                        Icon(
                          _open ? AppIcons.arrowUp : AppIcons.arrowDown,
                          size: AppIconSizes.sm,
                          color: AppColors.silver,
                        ),
                      ],
                    ),
                  ),
                ),
              ),
            ),
            AnimatedSize(
              duration: AppMotion.resolve(context, AppDurations.fast),
              curve: AppMotion.easeOutCubic,
              alignment: AlignmentDirectional.topStart,
              child: _open
                  ? Padding(
                      padding: const EdgeInsets.fromLTRB(
                        AppSpacing.sm,
                        0,
                        AppSpacing.sm,
                        AppSpacing.sm,
                      ),
                      child: widget.child,
                    )
                  : const SizedBox(width: double.infinity),
            ),
          ],
        ),
      ),
    );
  }
}

// ---------------------------------------------------------------------------
// Workout
// ---------------------------------------------------------------------------

/// True when an AI day name adds nothing to the localized "Day N" label:
/// empty, the label itself, or a generic "Day N" / "اليوم N" for the same day
/// (D22: the header read "Day 2 • Day 2").
bool _isGenericDayName(String name, int dayNumber, String label) {
  final trimmed = name.trim();
  if (trimmed.isEmpty || trimmed == label.trim()) return true;
  final match = RegExp(
    r'^(?:day|اليوم)\s*(\d+)$',
    caseSensitive: false,
  ).firstMatch(trimmed);
  return match != null && int.tryParse(match.group(1)!) == dayNumber;
}

class AiWorkoutPlanCard extends StatelessWidget {
  const AiWorkoutPlanCard({
    required this.plan,
    required this.state,
    required this.onChoose,
    super.key,
  });

  final AiWorkoutPlan plan;
  final AiAdoptionState state;
  final VoidCallback onChoose;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return _PlanFrame(
      icon: AppIcons.workout,
      label: strings.aiWorkoutPlanLabel,
      state: state,
      actionLabel: strings.aiChooseWorkout,
      onAction: onChoose,
      children: [
        Text(plan.name, style: AppText.title),
        const SizedBox(height: AppSpacing.xs),
        Wrap(
          spacing: AppSpacing.xs,
          runSpacing: AppSpacing.xs,
          children: [
            if (plan.split.isNotEmpty)
              OmrMetaChip(
                icon: AppIcons.workout,
                text: '${strings.aiSplit}: ${plan.split}',
              ),
            OmrMetaChip(
              icon: AppIcons.calendarWeek,
              text: strings.countDays(plan.days.length),
            ),
            OmrMetaChip(
              icon: AppIcons.weight,
              text: strings.countExercises(plan.exerciseCount),
            ),
          ],
        ),
        if (plan.notes.isNotEmpty) ...[
          const SizedBox(height: AppSpacing.sm),
          Text(plan.notes, style: AppText.secondary),
        ],
        const SizedBox(height: AppSpacing.xs),
        for (final day in plan.days)
          _DayTile(
            key: ValueKey('ai-day-${day.dayNumber}'),
            initiallyExpanded: plan.days.length == 1,
            title:
                _isGenericDayName(
                  day.name,
                  day.dayNumber,
                  strings.aiDayLabel(day.dayNumber),
                )
                ? strings.aiDayLabel(day.dayNumber)
                : '${strings.aiDayLabel(day.dayNumber)}  •  ${day.name}',
            subtitle: strings.countExercises(day.exercises.length),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                for (final exercise in day.exercises)
                  _ExerciseRow(exercise: exercise),
              ],
            ),
          ),
      ],
    );
  }
}

class _ExerciseRow extends StatelessWidget {
  const _ExerciseRow({required this.exercise});

  final AiExercise exercise;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final locale = strings.localeName;
    final reps = exercise.repsMin == null && exercise.repsMax == null
        ? ''
        : (exercise.repsMin == exercise.repsMax ||
              exercise.repsMin == null ||
              exercise.repsMax == null)
        ? formatInteger(exercise.repsMin ?? exercise.repsMax, locale: locale)
        : '${formatInteger(exercise.repsMin, locale: locale)}-'
              '${formatInteger(exercise.repsMax, locale: locale)}';
    final sets = exercise.sets == null
        ? null
        : formatInteger(exercise.sets, locale: locale);
    final prescription = [
      if (sets != null && reps.isNotEmpty) '$sets × $reps',
      if (sets != null && reps.isEmpty) strings.countSets(exercise.sets!),
      if (sets == null && reps.isNotEmpty) '$reps ${strings.targetRepsShort}',
    ].join();
    return Padding(
      padding: const EdgeInsets.only(top: AppSpacing.sm),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            exercise.name,
            style: AppText.body.copyWith(color: AppColors.silverHigh),
          ),
          const SizedBox(height: AppSpacing.xxs),
          Wrap(
            spacing: AppSpacing.xs,
            runSpacing: AppSpacing.xs,
            children: [
              if (prescription.isNotEmpty) OmrMetaChip(text: prescription),
              if (exercise.restSeconds != null && exercise.restSeconds! > 0)
                OmrMetaChip(
                  icon: AppIcons.timer,
                  text:
                      '${strings.aiRestShort} ${formatSecondsCompact(exercise.restSeconds, locale: locale)}',
                ),
            ],
          ),
          if (exercise.instructions.isNotEmpty) ...[
            const SizedBox(height: AppSpacing.xxs),
            Text(exercise.instructions, style: AppText.secondary),
          ],
          if (exercise.notes.isNotEmpty) ...[
            const SizedBox(height: AppSpacing.xxs),
            Text(exercise.notes, style: AppText.caption),
          ],
        ],
      ),
    );
  }
}

// ---------------------------------------------------------------------------
// Nutrition
// ---------------------------------------------------------------------------

class AiNutritionPlanCard extends StatelessWidget {
  const AiNutritionPlanCard({
    required this.plan,
    required this.state,
    required this.onAdd,
    super.key,
  });

  final AiNutritionPlan plan;
  final AiAdoptionState state;
  final VoidCallback onAdd;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return _PlanFrame(
      icon: AppIcons.nutrition,
      label: strings.aiNutritionPlanLabel,
      state: state,
      actionLabel: strings.aiAddNutrition,
      onAction: onAdd,
      children: [
        Text(plan.name, style: AppText.title),
        const SizedBox(height: AppSpacing.sm),
        Text(strings.aiDailyTargets, style: AppText.caption),
        const SizedBox(height: AppSpacing.xs),
        MacroSummary(totals: plan.targets, ringSize: 76),
        const SizedBox(height: AppSpacing.xs),
        // D29: values come from the food database, never from the model.
        Text(
          plan.fromFoodDatabase
              ? strings.aiNutritionFromDatabase
              : strings.aiLegacyNutritionPlan,
          key: const ValueKey('ai-nutrition-source'),
          style: AppText.caption.copyWith(
            color: plan.fromFoodDatabase ? null : AppColors.warning,
          ),
        ),
        if (plan.notes.isNotEmpty) ...[
          const SizedBox(height: AppSpacing.sm),
          Text(plan.notes, style: AppText.secondary),
        ],
        const SizedBox(height: AppSpacing.xs),
        for (var i = 0; i < plan.days.length; i++)
          _DayTile(
            key: ValueKey('ai-nutrition-day-$i'),
            initiallyExpanded: plan.days.length == 1,
            title: planDayLabel(strings, plan.days[i].dayOfWeek),
            subtitle: strings.countMeals(plan.days[i].meals.length),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                for (final meal in plan.days[i].meals) _MealBlock(meal: meal),
              ],
            ),
          ),
        if (plan.unmatchedItems.isNotEmpty) ...[
          const SizedBox(height: AppSpacing.sm),
          Text(
            strings.aiUnmatchedTitle,
            key: const ValueKey('ai-nutrition-unmatched'),
            style: AppText.caption,
          ),
          for (final item in plan.unmatchedItems)
            Text(
              item.quantity == null
                  ? item.food
                  : '${item.food}  •  ${formatDecimal(item.quantity!, locale: strings.localeName)}'
                        '${item.unit == null ? '' : ' ${foodUnitLabel(strings, item.unit!)}'}',
              style: AppText.secondary,
            ),
        ],
      ],
    );
  }
}

class _MealBlock extends StatelessWidget {
  const _MealBlock({required this.meal});

  final AiMeal meal;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final locale = strings.localeName;
    return Padding(
      padding: const EdgeInsets.only(top: AppSpacing.sm),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(
                child: Text(
                  meal.name,
                  style: AppText.body.copyWith(
                    color: AppColors.silverHigh,
                    fontWeight: AppFontWeights.semibold,
                  ),
                ),
              ),
              if (meal.time != null)
                OmrMetaChip(icon: AppIcons.schedule, text: meal.time!),
            ],
          ),
          for (final item in meal.items)
            Padding(
              padding: const EdgeInsets.only(top: AppSpacing.xxs),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Expanded(
                    child: Text(
                      [
                        item.food,
                        if (item.quantity != null)
                          '${formatDecimal(item.quantity, locale: locale)}'
                              '${item.unit == null ? '' : ' ${foodUnitLabel(strings, item.unit!)}'}',
                      ].join('  •  '),
                      style: AppText.secondary,
                    ),
                  ),
                  const SizedBox(width: AppSpacing.sm),
                  Text(
                    formatKcal(strings, item.kcal),
                    style: AppText.secondary.copyWith(
                      color: AppColors.silver,
                      fontFeatures: kTabularFigures,
                    ),
                  ),
                ],
              ),
            ),
          const SizedBox(height: AppSpacing.xxs),
          Text(formatKcal(strings, meal.totals.kcal), style: AppText.caption),
        ],
      ),
    );
  }
}
