import '../../core/parsing.dart';

/// One set of an exercise's most recent completed performance
/// (`GET /trainee/performance/last`). Decimals arrive as strings.
class LastSet {
  const LastSet({
    required this.setNumber,
    this.metricType,
    this.weightKg,
    this.addedLoadKg,
    this.reps,
    this.durationSeconds,
    this.distanceKm,
  });

  final int setNumber;
  final String? metricType;
  final double? weightKg;
  final double? addedLoadKg;
  final int? reps;
  final int? durationSeconds;
  final double? distanceKm;

  /// Load that is edited in the weight field (added load for bodyweight).
  double? get load => metricType == 'bodyweight_reps' ? addedLoadKg : weightKg;

  factory LastSet.fromJson(dynamic raw) {
    if (raw is! Map) throw const FormatException('last set');
    return LastSet(
      setNumber: parseInt(raw['set_number']) ?? 0,
      metricType: raw['metric_type']?.toString(),
      weightKg: parseDecimal(raw['weight_kg']),
      addedLoadKg: parseDecimal(raw['added_load_kg']),
      reps: parseInt(raw['reps']),
      durationSeconds: parseInt(raw['duration_seconds']),
      distanceKm: parseDecimal(raw['distance_km']),
    );
  }
}

/// Last completed performance of one exercise.
class LastPerformance {
  const LastPerformance({
    required this.exerciseId,
    this.sessionId,
    this.performedAt,
    required this.sets,
  });

  final Object? exerciseId;
  final Object? sessionId;
  final DateTime? performedAt;
  final List<LastSet> sets;

  /// The set to compare/prefill for [setNumber]; the last known set when the
  /// program now has more sets than last time. Null when there are none.
  LastSet? forSet(int setNumber) {
    if (sets.isEmpty) return null;
    for (final set in sets) {
      if (set.setNumber == setNumber) return set;
    }
    return sets.last;
  }

  factory LastPerformance.fromJson(dynamic raw) {
    if (raw is! Map) throw const FormatException('last performance');
    final sets = mapList(raw['sets'], LastSet.fromJson)
      ..sort((a, b) => a.setNumber.compareTo(b.setNumber));
    return LastPerformance(
      exerciseId: raw['exercise_id'],
      sessionId: raw['session_id'],
      performedAt: parseDate(raw['performed_at']),
      sets: sets,
    );
  }
}
