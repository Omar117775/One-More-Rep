import '../../core/parsing.dart';

/// Record kinds from `GET /trainee/personal-records`.
enum PersonalRecordType {
  maxWeight,
  estimated1rm,
  maxBodyweightReps,
  unknown;

  static PersonalRecordType parse(String? raw) => switch (raw) {
    'max_weight' => maxWeight,
    'estimated_1rm' => estimated1rm,
    'max_bodyweight_reps' => maxBodyweightReps,
    _ => unknown,
  };

  /// Estimated 1RM is a calculation, not a measured lift.
  bool get isEstimate => this == estimated1rm;

  /// Whether [PersonalRecord.value] is a weight in kg (else a rep count).
  bool get isWeight => this == maxWeight || this == estimated1rm;
}

class PersonalRecord {
  const PersonalRecord({
    required this.id,
    required this.exerciseId,
    required this.exerciseName,
    required this.type,
    required this.value,
    this.reps,
    this.sessionId,
    this.achievedAt,
  });

  final Object? id;
  final Object? exerciseId;
  final String exerciseName;
  final PersonalRecordType type;
  final double value;

  /// Repetitions the record was set with (max weight / estimates).
  final int? reps;

  /// Workout session the record came from.
  final Object? sessionId;
  final DateTime? achievedAt;

  factory PersonalRecord.fromJson(dynamic raw) {
    if (raw is! Map) throw const FormatException('personal record');
    final value = parseDecimal(raw['value']);
    if (value == null) throw const FormatException('record value');
    return PersonalRecord(
      id: raw['id'],
      exerciseId: raw['exercise_id'],
      exerciseName: raw['exercise_name']?.toString() ?? '',
      type: PersonalRecordType.parse(raw['record_type']?.toString()),
      value: value,
      reps: parseInt(raw['reps']),
      sessionId: raw['workout_session_id'],
      achievedAt: parseDate(raw['achieved_at']),
    );
  }
}

/// Records of one exercise, for grouped display.
class ExerciseRecords {
  const ExerciseRecords({
    required this.exerciseId,
    required this.exerciseName,
    required this.records,
  });

  final Object? exerciseId;
  final String exerciseName;
  final List<PersonalRecord> records;
}

/// Groups records per exercise (name order, stable record order).
List<ExerciseRecords> groupRecordsByExercise(List<PersonalRecord> records) {
  final grouped = <String, List<PersonalRecord>>{};
  for (final record in records) {
    grouped.putIfAbsent('${record.exerciseId}', () => []).add(record);
  }
  final out = [
    for (final list in grouped.values)
      ExerciseRecords(
        exerciseId: list.first.exerciseId,
        exerciseName: list.first.exerciseName,
        records: list,
      ),
  ];
  out.sort(
    (a, b) =>
        a.exerciseName.toLowerCase().compareTo(b.exerciseName.toLowerCase()),
  );
  return out;
}
