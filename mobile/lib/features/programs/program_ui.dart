import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../../core/api_exception.dart';
import '../../core/formatters.dart';
import '../../data/models/assignment.dart';
import '../../data/models/workout_session.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import '../../localization/count_strings.dart';
import '../../localization/builder_strings.dart';
import 'program_draft.dart';
import 'programs_view_model.dart';

/// Localized label for an exercise metric type.
String metricLabel(AppStrings strings, String metricType) =>
    switch (metricType) {
      'bodyweight_reps' => strings.metricBodyweightReps,
      'duration' => strings.metricDuration,
      'distance_duration' => strings.metricDistanceDuration,
      _ => strings.metricWeightReps,
    };

/// Localized message for a local validation issue.
String issueText(AppStrings strings, DraftIssue issue) => switch (issue) {
  DraftIssue.required => strings.issueRequired,
  DraftIssue.nameLength => strings.issueNameLength,
  DraftIssue.dayNameLength => strings.issueDayNameLength,
  DraftIssue.tooManyDays => strings.issueTooManyDays,
  DraftIssue.noExercises => strings.issueNoExercises,
  DraftIssue.tooManyExercises => strings.issueTooManyExercises,
  DraftIssue.tooManyCardio => strings.issueTooManyCardio,
  DraftIssue.setsRange => strings.issueSets,
  DraftIssue.repsRange => strings.issueReps,
  DraftIssue.repsOrder => strings.issueRepsOrder,
  DraftIssue.weightRange => strings.issueWeight,
  DraftIssue.durationRange => strings.issueDuration,
  DraftIssue.distanceRange => strings.issueDistance,
  DraftIssue.restRange => strings.issueRest,
  DraftIssue.needsTarget => strings.issueNeedsTarget,
  DraftIssue.dayNumberTaken => strings.issueDayTaken,
  DraftIssue.exerciseNameLength => strings.pbIssueExerciseName,
  DraftIssue.notesLength => strings.pbIssueNotes,
};

String cardioActivityLabel(AppStrings strings, String value) => switch (value) {
  'running' => strings.activityRun,
  'walking' => strings.activityWalk,
  'cycling' => strings.activityCycling,
  'swimming' => strings.activitySwimming,
  'rowing' => strings.activityRowing,
  'jump_rope' => _title(value),
  'elliptical' => _title(value),
  'hiit' => 'HIIT',
  _ => strings.activityOther,
};

String _title(String value) {
  final spaced = value.replaceAll('_', ' ');
  return spaced.isEmpty
      ? spaced
      : spaced[0].toUpperCase() + spaced.substring(1);
}

/// Localized weekday name for a backend `day_number` (1 = Monday).
String weekdayName(String locale, int dayNumber) {
  // 2024-01-01 is a Monday.
  final date = DateTime(2024, 1, dayNumber.clamp(1, 7));
  return DateFormat.EEEE(locale == 'ar' ? 'ar' : 'en').format(date);
}

/// Short prescription tags for a planned exercise, depending on its metric.
List<String> exerciseTargetTags(
  AppStrings strings,
  String locale,
  ProgramExercise e,
) {
  final metric = e.exercise.metricType ?? 'weight_reps';
  final tags = <String>[
    if (e.targetSets != null) strings.countSets(e.targetSets!),
  ];
  if (metricUsesReps(metric) && e.repsLabel != '—') {
    tags.add(
      '${applyArabicDigitPolicy(e.repsLabel, locale: locale)} '
      '${strings.targetRepsShort}',
    );
  }
  if (e.targetWeightKg != null && e.targetWeightKg! > 0) {
    tags.add(
      withUnit(formatDecimal(e.targetWeightKg, locale: locale), strings.unitKg),
    );
  }
  if (e.targetDurationSeconds != null) {
    tags.add(formatSecondsCompact(e.targetDurationSeconds, locale: locale));
  }
  if (e.targetDistanceKm != null) {
    tags.add(
      '${formatDecimal(e.targetDistanceKm, locale: locale, maxDigits: 2)} ${strings.sessionKmShort}',
    );
  }
  if (e.restSeconds != null && e.restSeconds! > 0) {
    tags.add(
      '${strings.restShort} ${formatSecondsCompact(e.restSeconds, locale: locale)}',
    );
  }
  return tags;
}

/// Short tags for a planned cardio item.
String cardioTargetText(
  AppStrings strings,
  String locale,
  ProgramCardioItem item,
) {
  final parts = <String>[
    cardioActivityLabel(strings, item.activityType),
    if (item.targetDurationSeconds != null)
      formatSecondsCompact(item.targetDurationSeconds, locale: locale),
    if (item.targetDistanceKm != null)
      '${formatDecimal(item.targetDistanceKm, locale: locale, maxDigits: 2)} ${strings.sessionKmShort}',
  ];
  return parts.join('  •  ');
}

/// Banner for a failed program write. Subscription expiry is handled by the
/// caller with `SubscriptionRequiredPanel`.
class ProgramFailureBanner extends StatelessWidget {
  const ProgramFailureBanner({required this.failure, super.key});

  final ProgramWriteFailure failure;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final text =
        failure.message ??
        (failure.fieldErrors.isNotEmpty
            ? failure.fieldErrors.values.expand((e) => e).join(' ')
            : strings.programsWriteFailed);
    return ErrorBanner(text: strings.localizedError(text));
  }
}

/// Inline error box using the danger token.
class ErrorBanner extends StatelessWidget {
  const ErrorBanner({required this.text, super.key});

  final String text;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(AppSpacing.sm),
      decoration: BoxDecoration(
        color: AppColors.danger.withValues(alpha: 0.10),
        borderRadius: BorderRadius.circular(AppRadii.sm),
        border: Border.all(color: AppColors.danger.withValues(alpha: 0.5)),
      ),
      child: Text(
        text,
        style: AppText.secondary.copyWith(color: AppColors.danger),
      ),
    );
  }
}

/// Network-aware message for a thrown error (list/load failures).
String? apiMessage(Object error) =>
    error is ApiException ? error.message : null;

/// One-line summary of a logged set, shaped by its metric type.
String setSummary(AppStrings strings, String locale, SessionSet set) {
  String dec(double? v) => formatDecimal(v, locale: locale, maxDigits: 2);
  final reps = set.reps > 0
      ? '${formatInteger(set.reps, locale: locale)} ${strings.targetRepsShort}'
      : '—';
  switch (set.effectiveMetricType) {
    case 'bodyweight_reps':
      final load = set.addedLoadKg;
      return load != null && load > 0
          ? '$reps · ${withUnit('+${dec(load)}', strings.unitKg)}'
          : reps;
    case 'duration':
      return formatSecondsCompact(set.durationSeconds, locale: locale);
    case 'distance_duration':
      return '${dec(set.distanceKm)} ${strings.sessionKmShort}'
          ' · ${formatSecondsCompact(set.durationSeconds, locale: locale)}';
    default:
      return '$reps · ${set.weightKg != null ? dec(set.weightKg) : '—'} '
          '${strings.targetWeightShort}';
  }
}
