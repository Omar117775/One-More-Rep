import 'package:flutter/material.dart';

import '../../components/buttons.dart';
import '../../components/common.dart';
import '../../components/status_chip.dart';
import '../../core/formatters.dart';
import '../../core/parsing.dart';
import '../../design/app_icons.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import '../../localization/food_log_strings.dart';
import '../../localization/nutrition_day_strings.dart';
import '../../localization/offline_strings.dart';
import '../nutrition/nutrition_ui.dart';
import 'nutrition_day_models.dart';

/// Water limits mirrored from the API contract for form hints only; the
/// backend validates and decides.
const waterMinMl = 50;
const waterMaxMl = 2000;
const waterGoalMinMl = 500;
const waterGoalMaxMl = 8000;
const waterQuickAmounts = [250, 500];

/// Numbers and their unit read left to right in both languages, so an Arabic
/// layout never flips "150 / 200 جم" into "جم 200 / 150".
class LtrNumbers extends StatelessWidget {
  const LtrNumbers(this.text, {this.style = AppText.body, super.key});

  final String text;
  final TextStyle style;

  @override
  Widget build(BuildContext context) => Directionality(
    textDirection: TextDirection.ltr,
    child: Text(text, style: style, textDirection: TextDirection.ltr),
  );
}

String formatMl(AppStrings strings, num ml) =>
    '${formatDecimal(ml.toDouble(), locale: strings.localeName, maxDigits: 0)} '
    '${strings.foodUnitMl}';

String formatLiters(AppStrings strings, num ml, {bool unit = true}) {
  final number = formatDecimal(
    ml / 1000,
    locale: strings.localeName,
    maxDigits: 2,
  );
  return unit ? '$number ${strings.unitLiter}' : number;
}

/// Thin progress bar. [share] only draws the bar; amounts come from the server.
class _Bar extends StatelessWidget {
  const _Bar({required this.share, required this.reached});

  final double share;
  final bool reached;

  @override
  Widget build(BuildContext context) => ClipRRect(
    borderRadius: BorderRadius.circular(AppRadii.xs),
    child: LinearProgressIndicator(
      value: share.clamp(0.0, 1.0),
      minHeight: AppSpacing.xxs,
      backgroundColor: AppColors.surfaceHigh,
      valueColor: AlwaysStoppedAnimation(
        reached ? AppColors.success : AppColors.gold,
      ),
    ),
  );
}

bool _reached(double eaten, double? target) =>
    target != null && target > 0 && eaten >= target;

double _share(double eaten, double? target) =>
    target == null || target <= 0 ? 0 : eaten / target;

/// Calories ring: eaten kcal in the middle, target and remaining beside it.
class CaloriesRing extends StatelessWidget {
  const CaloriesRing({
    required this.kcal,
    required this.targetKcal,
    this.remainingKcal,
    super.key,
  });

  static const double diameter = 104;

  final double kcal;
  final double targetKcal;
  final double? remainingKcal;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final reached = _reached(kcal, targetKcal);
    return Row(
      children: [
        SizedBox(
          width: diameter,
          height: diameter,
          child: Stack(
            alignment: Alignment.center,
            children: [
              SizedBox.expand(
                child: CircularProgressIndicator(
                  key: const ValueKey('calories-ring'),
                  value: _share(kcal, targetKcal).clamp(0.0, 1.0),
                  strokeWidth: AppSpacing.sm,
                  backgroundColor: AppColors.surfaceHigh,
                  valueColor: AlwaysStoppedAnimation(
                    reached ? AppColors.success : AppColors.gold,
                  ),
                ),
              ),
              Padding(
                padding: const EdgeInsets.all(AppSpacing.md),
                child: FittedBox(
                  fit: BoxFit.scaleDown,
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      LtrNumbers(
                        formatDecimal(
                          kcal,
                          locale: strings.localeName,
                          maxDigits: 0,
                        ),
                        style: AppText.stat,
                      ),
                      Text(strings.unitKcal, style: AppText.secondary),
                    ],
                  ),
                ),
              ),
            ],
          ),
        ),
        const SizedBox(width: AppSpacing.md),
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(strings.foodLogTarget, style: AppText.secondary),
              LtrNumbers(formatKcal(strings, targetKcal)),
              if (remainingKcal != null) ...[
                const SizedBox(height: AppSpacing.xs),
                Text(strings.foodLogRemaining, style: AppText.secondary),
                LtrNumbers(formatKcal(strings, remainingKcal!)),
              ],
            ],
          ),
        ),
      ],
    );
  }
}

/// One macro: full name, "eaten / target unit", thin bar and a check when the
/// target is reached. Without a target only the eaten amount shows.
class MacroRow extends StatelessWidget {
  const MacroRow({
    required this.label,
    required this.eatenG,
    this.targetG,
    super.key,
  });

  final String label;
  final double eatenG;
  final double? targetG;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final locale = strings.localeName;
    String n(double v) => formatDecimal(v, locale: locale, maxDigits: 1);
    final hasTarget = targetG != null;
    final reached = _reached(eatenG, targetG);
    final value = hasTarget
        ? '${n(eatenG)} / ${n(targetG!)} ${strings.unitGrams}'
        : '${n(eatenG)} ${strings.unitGrams}';
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: AppSpacing.xs),
      child: Semantics(
        container: true,
        label: '$label $value${reached ? ', ${strings.foodLogReached}' : ''}',
        excludeSemantics: true,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Row(
              children: [
                Expanded(
                  child: Text(
                    label,
                    style: AppText.body,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                  ),
                ),
                if (reached) ...[
                  const Icon(
                    AppIcons.check,
                    key: ValueKey('macro-reached'),
                    size: AppIconSizes.sm,
                    color: AppColors.success,
                  ),
                  const SizedBox(width: AppSpacing.xs),
                ],
                LtrNumbers(value, style: AppText.secondary),
              ],
            ),
            if (hasTarget) ...[
              const SizedBox(height: AppSpacing.xxs),
              _Bar(share: _share(eatenG, targetG), reached: reached),
            ],
          ],
        ),
      ),
    );
  }
}

/// Number entry dialog. Returns the validated number, or null when cancelled.
Future<double?> showNumberDialog(
  BuildContext context, {
  required String title,
  required String label,
  required double min,
  required double max,
  required bool integer,
  required String Function() invalidText,
  String? initial,
}) => showDialog<double>(
  context: context,
  builder: (_) => _NumberDialog(
    title: title,
    label: label,
    min: min,
    max: max,
    integer: integer,
    invalidText: invalidText,
    initial: initial,
  ),
);

class _NumberDialog extends StatefulWidget {
  const _NumberDialog({
    required this.title,
    required this.label,
    required this.min,
    required this.max,
    required this.integer,
    required this.invalidText,
    this.initial,
  });

  final String title;
  final String label;
  final double min;
  final double max;
  final bool integer;
  final String Function() invalidText;
  final String? initial;

  @override
  State<_NumberDialog> createState() => _NumberDialogState();
}

class _NumberDialogState extends State<_NumberDialog> {
  late final TextEditingController _controller = TextEditingController(
    text: widget.initial,
  );
  String? _error;

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  void _submit() {
    final value = parseDecimal(_controller.text);
    final valid =
        value != null &&
        value >= widget.min &&
        value <= widget.max &&
        (!widget.integer || value == value.roundToDouble());
    if (!valid) {
      setState(() => _error = widget.invalidText());
      return;
    }
    Navigator.of(context).pop(value);
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return AlertDialog(
      title: Text(widget.title),
      content: SingleChildScrollView(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            OmrTextField(
              label: widget.label,
              controller: _controller,
              keyboardType: TextInputType.numberWithOptions(
                decimal: !widget.integer,
              ),
              textInputAction: TextInputAction.done,
              onChanged: (_) {
                if (_error != null) setState(() => _error = null);
              },
            ),
            if (_error != null)
              Padding(
                padding: const EdgeInsets.only(top: AppSpacing.xs),
                child: Text(
                  _error!,
                  key: const ValueKey('number-dialog-error'),
                  style: AppText.secondary.copyWith(color: AppColors.danger),
                ),
              ),
          ],
        ),
      ),
      actionsOverflowDirection: VerticalDirection.down,
      actions: [
        OmrButton(
          label: strings.cancel,
          variant: OmrButtonVariant.ghost,
          expand: false,
          onPressed: () => Navigator.of(context).pop(),
        ),
        OmrButton(
          key: const ValueKey('number-dialog-confirm'),
          label: strings.foodSave,
          expand: false,
          onPressed: _submit,
        ),
      ],
    );
  }
}

/// "Today's meals" checklist from the active plan. Hidden hint without a plan.
class MealChecklistCard extends StatelessWidget {
  const MealChecklistCard({
    required this.meals,
    required this.hasPlan,
    required this.busy,
    required this.onStatus,
    required this.onUndo,
    this.isToday = true,
    super.key,
  });

  final List<DayMeal> meals;
  final bool hasPlan;
  final bool isToday;
  final Set<int> busy;
  final void Function(DayMeal meal, MealStatus status) onStatus;
  final ValueChanged<DayMeal> onUndo;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return OmrCard(
      key: const ValueKey('meal-checklist'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(
            (isToday ? strings.mealsTodayTitle : strings.mealsDayTitle)
                .toUpperCase(),
            style: AppText.caption,
          ),
          const SizedBox(height: AppSpacing.xs),
          if (!hasPlan || meals.isEmpty)
            Text(
              strings.mealsNoPlanHint,
              key: const ValueKey('meal-checklist-hint'),
              style: AppText.secondary,
            )
          else
            for (final meal in meals)
              _MealRow(
                meal: meal,
                busy: busy.contains(meal.id),
                onStatus: (s) => onStatus(meal, s),
                onUndo: () => onUndo(meal),
              ),
        ],
      ),
    );
  }
}

class _MealRow extends StatelessWidget {
  const _MealRow({
    required this.meal,
    required this.busy,
    required this.onStatus,
    required this.onUndo,
  });

  final DayMeal meal;
  final bool busy;
  final ValueChanged<MealStatus> onStatus;
  final VoidCallback onUndo;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final locale = strings.localeName;
    final kcal = meal.planned?.kcal;
    final status = meal.status;
    final highlight = meal.isNext && status == null;
    return Padding(
      padding: const EdgeInsets.only(top: AppSpacing.xs),
      child: DecoratedBox(
        key: ValueKey('meal-${meal.id}'),
        decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(AppRadii.md),
          border: Border.all(
            color: highlight ? AppColors.gold : AppColors.border,
          ),
        ),
        child: Padding(
          padding: const EdgeInsets.all(AppSpacing.sm),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  Expanded(
                    child: Text(
                      meal.name,
                      style: AppText.body,
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                    ),
                  ),
                  if (highlight) ...[
                    Text(
                      strings.mealNext,
                      key: const ValueKey('meal-next'),
                      style: AppText.caption.copyWith(color: AppColors.gold),
                    ),
                    const SizedBox(width: AppSpacing.xs),
                  ],
                  if (meal.isPending) ...[
                    OmrStatusChip(
                      key: ValueKey('meal-pending-${meal.id}'),
                      label: OfflineStrings.of(context).waitingToSync,
                      color: AppColors.warning,
                    ),
                    const SizedBox(width: AppSpacing.xs),
                  ],
                  if (meal.mealTime != null)
                    LtrNumbers(
                      localizedDigits(meal.mealTime!, locale: locale),
                      style: AppText.secondary,
                    ),
                ],
              ),
              if (kcal != null)
                LtrNumbers(formatKcal(strings, kcal), style: AppText.secondary),
              const SizedBox(height: AppSpacing.xs),
              if (status == null)
                Wrap(
                  spacing: AppSpacing.xs,
                  runSpacing: AppSpacing.xs,
                  children: [
                    OmrButton(
                      key: ValueKey('meal-eaten-${meal.id}'),
                      label: strings.mealEaten,
                      icon: AppIcons.check,
                      expand: false,
                      loading: busy,
                      onPressed: () => onStatus(MealStatus.eaten),
                    ),
                    OmrButton(
                      key: ValueKey('meal-skipped-${meal.id}'),
                      label: strings.mealSkipped,
                      variant: OmrButtonVariant.secondary,
                      expand: false,
                      onPressed: busy
                          ? null
                          : () => onStatus(MealStatus.skipped),
                    ),
                  ],
                )
              else
                Wrap(
                  spacing: AppSpacing.xs,
                  runSpacing: AppSpacing.xs,
                  crossAxisAlignment: WrapCrossAlignment.center,
                  children: [
                    Icon(
                      status == MealStatus.eaten
                          ? AppIcons.checkCircle
                          : AppIcons.cancelCircle,
                      size: AppIconSizes.sm,
                      color: status == MealStatus.eaten
                          ? AppColors.success
                          : AppColors.muted,
                    ),
                    Text(
                      key: ValueKey('meal-status-${meal.id}'),
                      status == MealStatus.eaten
                          ? strings.mealStatusEaten
                          : strings.mealStatusSkipped,
                      style: AppText.secondary,
                    ),
                    OmrButton(
                      key: ValueKey('meal-undo-${meal.id}'),
                      label: strings.mealUndo,
                      variant: OmrButtonVariant.ghost,
                      expand: false,
                      loading: busy,
                      onPressed: onUndo,
                    ),
                  ],
                ),
            ],
          ),
        ),
      ),
    );
  }
}

/// Water card: total / goal in liters, quick adds, custom amount, undo, goal.
class WaterCard extends StatelessWidget {
  const WaterCard({
    required this.water,
    required this.busy,
    required this.onAdd,
    required this.onCustom,
    required this.onUndo,
    required this.onEditGoal,
    super.key,
  });

  final WaterDay water;
  final bool busy;
  final ValueChanged<int> onAdd;
  final VoidCallback onCustom;
  final VoidCallback onUndo;
  final VoidCallback onEditGoal;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final share = water.goalMl <= 0 ? 0.0 : water.totalMl / water.goalMl;
    return OmrCard(
      key: const ValueKey('water-card'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              Expanded(
                child: Text(
                  strings.waterTitle.toUpperCase(),
                  style: AppText.caption,
                ),
              ),
              if (water.hasPending) ...[
                OmrStatusChip(
                  key: const ValueKey('water-pending'),
                  label: OfflineStrings.of(context).waitingToSync,
                  color: AppColors.warning,
                ),
                const SizedBox(width: AppSpacing.xs),
              ],
              if (water.reached) ...[
                const Icon(
                  AppIcons.check,
                  key: ValueKey('water-reached'),
                  size: AppIconSizes.sm,
                  color: AppColors.success,
                ),
                const SizedBox(width: AppSpacing.xs),
                Text(strings.waterGoalReached, style: AppText.secondary),
              ],
            ],
          ),
          const SizedBox(height: AppSpacing.xs),
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: LtrNumbers(
              '${formatLiters(strings, water.totalMl, unit: false)} / '
              '${formatLiters(strings, water.goalMl)}',
              style: AppText.stat,
            ),
          ),
          const SizedBox(height: AppSpacing.xs),
          _Bar(share: share, reached: water.reached),
          const SizedBox(height: AppSpacing.sm),
          Wrap(
            spacing: AppSpacing.xs,
            runSpacing: AppSpacing.xs,
            children: [
              for (final ml in waterQuickAmounts)
                OmrButton(
                  key: ValueKey('water-add-$ml'),
                  label: '+${formatMl(strings, ml)}',
                  variant: OmrButtonVariant.secondary,
                  expand: false,
                  onPressed: busy ? null : () => onAdd(ml),
                ),
              OmrButton(
                key: const ValueKey('water-custom'),
                label: strings.waterCustom,
                icon: AppIcons.add,
                variant: OmrButtonVariant.secondary,
                expand: false,
                onPressed: busy ? null : onCustom,
              ),
            ],
          ),
          const SizedBox(height: AppSpacing.xs),
          Wrap(
            spacing: AppSpacing.xs,
            runSpacing: AppSpacing.xs,
            children: [
              OmrButton(
                key: const ValueKey('water-undo'),
                label: strings.waterUndoLast,
                variant: OmrButtonVariant.ghost,
                expand: false,
                onPressed: busy || water.entries.isEmpty ? null : onUndo,
              ),
              OmrButton(
                key: const ValueKey('water-goal'),
                label: strings.waterEditGoal,
                icon: AppIcons.edit,
                variant: OmrButtonVariant.ghost,
                expand: false,
                onPressed: busy ? null : onEditGoal,
              ),
            ],
          ),
        ],
      ),
    );
  }
}
