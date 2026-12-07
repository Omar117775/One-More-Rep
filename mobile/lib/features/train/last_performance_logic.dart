import 'package:intl/intl.dart';

import '../../core/formatters.dart';
import '../../data/models/assignment.dart';
import '../../data/models/last_performance.dart';
import '../../data/models/workout_session.dart';
import '../../localization/app_strings.dart';
import '../../localization/performance_strings.dart';

/// Raw field text of one set row.
class PrefillValues {
  const PrefillValues({
    this.reps = '',
    this.weight = '',
    this.duration = '',
    this.distance = '',
  });

  final String reps;
  final String weight;
  final String duration;
  final String distance;
}

/// Editable text of a number: empty for null/non-positive, no trailing ".0".
String prefillText(num? value) => value == null || value <= 0
    ? ''
    : value is double && value != value.roundToDouble()
    ? value.toString()
    : value.round().toString();

/// Initial values of one set row, per set. Priority:
/// 1. the set already saved in the in-progress [session] (server);
/// 2. [last] performance (same set number, else its last known set);
/// 3. the program targets of [planned].
/// A local unsent draft is layered on top by the screen's restore flow.
PrefillValues resolvePrefill({
  required ProgramExercise planned,
  required int setNumber,
  required String metricType,
  SessionSet? session,
  LastPerformance? last,
}) {
  if (session != null) {
    return PrefillValues(
      reps: prefillText(session.reps),
      weight: prefillText(
        metricType == 'bodyweight_reps'
            ? session.addedLoadKg
            : session.weightKg,
      ),
      duration: prefillText(session.durationSeconds),
      distance: prefillText(session.distanceKm),
    );
  }
  final reps = planned.targetRepsMin ?? planned.targetRepsMax;
  final lastSet = last?.forSet(setNumber);
  if (lastSet != null) {
    return PrefillValues(
      reps: prefillText(lastSet.reps ?? reps),
      weight: prefillText(lastSet.load ?? planned.targetWeightKg),
      duration: prefillText(
        lastSet.durationSeconds ?? planned.targetDurationSeconds,
      ),
      distance: prefillText(lastSet.distanceKm ?? planned.targetDistanceKm),
    );
  }
  return PrefillValues(
    reps: prefillText(reps),
    weight: prefillText(planned.targetWeightKg),
    duration: prefillText(planned.targetDurationSeconds),
    distance: prefillText(planned.targetDistanceKm),
  );
}

String _kg(AppStrings s, double v) => isolated(
  '${formatDecimal(v, locale: s.localeName, maxDigits: 2)} ${s.targetWeightShort}',
);

String _reps(AppStrings s, num v) =>
    isolated('${formatInteger(v, locale: s.localeName)} ${s.lastTimeRepsUnit}');

String _km(AppStrings s, double v) => isolated(
  '${formatDecimal(v, locale: s.localeName, maxDigits: 2)} ${s.sessionKmShort}',
);

String _secs(AppStrings s, int v) =>
    isolated(formatSecondsCompact(v, locale: s.localeName));

/// "Last time: 12 reps × 40 kg · Dec 3" (cardio: duration / distance).
String lastTimeText(
  AppStrings s,
  LastSet set,
  DateTime? performedAt,
  String metricType,
) {
  final parts = <String>[];
  switch (metricType) {
    case 'bodyweight_reps':
      if (set.reps != null && set.reps! > 0) parts.add(_reps(s, set.reps!));
      if ((set.addedLoadKg ?? 0) > 0) parts.add('+${_kg(s, set.addedLoadKg!)}');
    case 'duration':
      if ((set.durationSeconds ?? 0) > 0) {
        parts.add(_secs(s, set.durationSeconds!));
      }
    case 'distance_duration':
      if ((set.distanceKm ?? 0) > 0) parts.add(_km(s, set.distanceKm!));
      if ((set.durationSeconds ?? 0) > 0) {
        parts.add(_secs(s, set.durationSeconds!));
      }
    default:
      if (set.reps != null && set.reps! > 0) parts.add(_reps(s, set.reps!));
      if ((set.weightKg ?? 0) > 0) parts.add(_kg(s, set.weightKg!));
  }
  if (parts.isEmpty) return '';
  var value = parts.join(' × ');
  if (performedAt != null) {
    final date = applyArabicDigitPolicy(
      DateFormat.MMMd(s.localeName == 'ar' ? 'ar' : 'en')
          .format(performedAt.isUtc ? performedAt.toLocal() : performedAt),
      locale: s.localeName,
    );
    value = '$value · $date';
  }
  return s.lastTimeLabel.replaceAll('{value}', value);
}

/// "+2 reps vs last time" / "+2.5 kg vs last time" when the current values
/// beat [last]; null when nothing improved or nothing is comparable.
String? improvementText(
  AppStrings s,
  LastSet last,
  String metricType, {
  int? reps,
  double? load,
  int? duration,
  double? distance,
}) {
  const eps = 0.0001;
  final parts = <String>[];
  void plus(String text) => parts.add(isolated('+$text'));
  final usesLoad =
      metricType == 'weight_reps' || metricType == 'bodyweight_reps';
  if (usesLoad) {
    final before = last.load ?? 0;
    if (load != null && before > 0 && load - before > eps) {
      plus(_kg(s, load - before));
    }
    final beforeReps = last.reps ?? 0;
    if (reps != null && beforeReps > 0 && reps > beforeReps) {
      plus(_reps(s, reps - beforeReps));
    }
  } else {
    final beforeD = last.distanceKm ?? 0;
    if (metricType == 'distance_duration' &&
        distance != null &&
        beforeD > 0 &&
        distance - beforeD > eps) {
      plus(_km(s, distance - beforeD));
    }
    final beforeT = last.durationSeconds ?? 0;
    if (duration != null && beforeT > 0 && duration > beforeT) {
      plus(_secs(s, duration - beforeT));
    }
  }
  if (parts.isEmpty) return null;
  return '${parts.join(' · ')} ${s.vsLastTimeSuffix}';
}
