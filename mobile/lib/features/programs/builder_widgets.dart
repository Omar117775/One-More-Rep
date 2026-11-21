import 'package:flutter/material.dart';

import '../../components/status_chip.dart';
import '../../core/formatters.dart';
import '../../core/parsing.dart';
import '../../design/app_icons.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import '../../localization/count_strings.dart';
import '../../localization/builder_strings.dart';
import 'program_draft.dart';
import 'program_ui.dart';

/// Width of one numeric input inside the wrapping field grid.
const double builderFieldWidth = 104;

/// Width of one stepper (minus, value, plus).
const double builderStepperWidth = 152;

/// Labeled text input that reports changes and shows an external error.
class BuilderTextInput extends StatelessWidget {
  const BuilderTextInput({
    required this.label,
    required this.initial,
    required this.onChanged,
    this.hint,
    this.errorText,
    this.numeric = false,
    this.decimal = false,
    this.maxLines = 1,
    super.key,
  });

  final String label;
  final String initial;
  final ValueChanged<String> onChanged;
  final String? hint;
  final String? errorText;
  final bool numeric;
  final bool decimal;
  final int maxLines;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(label, style: AppText.caption),
        const SizedBox(height: AppSpacing.xs),
        TextFormField(
          initialValue: initial,
          maxLines: maxLines,
          keyboardType: numeric
              ? TextInputType.numberWithOptions(decimal: decimal)
              : (maxLines > 1 ? TextInputType.multiline : TextInputType.text),
          onChanged: onChanged,
          decoration: InputDecoration(hintText: hint, errorText: errorText),
        ),
      ],
    );
  }
}

/// Minus / value / plus control for small integers (sets, rest seconds).
/// The raw [value] string is shown as typed state; an empty value renders as
/// a dash until the first tap.
class BuilderStepper extends StatelessWidget {
  const BuilderStepper({
    required this.label,
    required this.value,
    required this.onChanged,
    required this.min,
    required this.max,
    required this.stepKey,
    this.step = 1,
    this.errorText,
    super.key,
  });

  final String label;
  final String value;
  final ValueChanged<String> onChanged;
  final int min;
  final int max;
  final int step;
  final String? errorText;

  /// Prefix for the `-dec` / `-inc` button keys (stable handles for tests).
  final String stepKey;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final current = parseInt(value);
    void change(int delta) {
      final base = current ?? (delta > 0 ? min - step : min + step);
      onChanged('${(base + delta).clamp(min, max)}');
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(label, style: AppText.caption),
        const SizedBox(height: AppSpacing.xs),
        Container(
          decoration: BoxDecoration(
            border: Border.all(
              color: errorText == null ? AppColors.border : AppColors.danger,
            ),
            borderRadius: BorderRadius.circular(AppRadii.md),
          ),
          child: Row(
            children: [
              IconButton(
                key: ValueKey('$stepKey-dec'),
                tooltip: strings.pbDecrease,
                icon: const Icon(AppIcons.remove, size: AppIconSizes.sm),
                onPressed: current != null && current <= min
                    ? null
                    : () => change(-step),
              ),
              Expanded(
                child: Text(
                  current == null
                      ? '—'
                      : formatInteger(current, locale: strings.localeName),
                  textAlign: TextAlign.center,
                  style: AppText.body,
                ),
              ),
              IconButton(
                key: ValueKey('$stepKey-inc'),
                tooltip: strings.pbIncrease,
                icon: const Icon(AppIcons.add, size: AppIconSizes.sm),
                onPressed: current != null && current >= max
                    ? null
                    : () => change(step),
              ),
            ],
          ),
        ),
        if (errorText != null)
          Padding(
            padding: const EdgeInsets.only(top: AppSpacing.xxs),
            child: Text(
              errorText!,
              style: AppText.secondary.copyWith(color: AppColors.danger),
            ),
          ),
      ],
    );
  }
}

/// Metric type plus custom / retired badges for an exercise.
class ExerciseBadges extends StatelessWidget {
  const ExerciseBadges({
    required this.metricType,
    this.isCustom = false,
    this.isRetired = false,
    super.key,
  });

  final String metricType;
  final bool isCustom;
  final bool isRetired;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    return Wrap(
      spacing: AppSpacing.xs,
      runSpacing: AppSpacing.xxs,
      children: [
        OmrStatusChip(
          label: metricLabel(strings, metricType),
          color: AppColors.silverMid,
        ),
        if (isCustom)
          OmrStatusChip(label: strings.pbCustom, color: AppColors.silver),
        if (isRetired)
          OmrStatusChip(label: strings.pbRetired, color: AppColors.warning),
      ],
    );
  }
}

/// One-line prescription of a draft row, e.g. `3 × 10 · 20 kg · rest 90 s`.
String draftSummary(AppStrings strings, DraftExercise e) {
  final locale = strings.localeName;
  String num(String raw) {
    final v = parseInt(raw);
    return v == null ? '—' : formatInteger(v, locale: locale);
  }

  final parts = <String>[];
  if (metricUsesReps(e.metricType)) {
    final reps = e.singleReps
        ? num(e.reps)
        : '${num(e.repsMin)}-${num(e.repsMax)}';
    parts.add('${num(e.sets)} × $reps');
  } else {
    final sets = parseInt(e.sets);
    parts.add(
      sets != null
          ? strings.countSets(sets)
          : '${num(e.sets)} ${strings.targetSetsShort}',
    );
  }
  final weight = parseDecimal(e.weightKg);
  if (metricUsesWeight(e.metricType) && weight != null && weight > 0) {
    parts.add(withUnit(formatDecimal(weight, locale: locale), strings.unitKg));
  }
  final duration = parseInt(e.durationSeconds);
  if (metricUsesDuration(e.metricType) && duration != null) {
    parts.add(formatSecondsCompact(duration, locale: locale));
  }
  final distance = parseDecimal(e.distanceKm);
  if (metricUsesDistance(e.metricType) && distance != null) {
    parts.add(
      '${formatDecimal(distance, locale: locale, maxDigits: 2)} ${strings.sessionKmShort}',
    );
  }
  final rest = parseInt(e.restSeconds);
  if (rest != null && rest > 0) {
    parts.add(
      '${strings.restShort} ${formatSecondsCompact(rest, locale: locale)}',
    );
  }
  return parts.join('  •  ');
}
