import '../../core/parsing.dart';
import 'assignment.dart';

/// One logged set of a workout session.
class SessionSet {
  const SessionSet({
    required this.id,
    this.exerciseId,
    required this.setNumber,
    this.weightKg,
    this.addedLoadKg,
    required this.reps,
    this.durationSeconds,
    this.distanceKm,
    this.metricType,
    this.isCompleted = false,
    this.notes,
    required this.exercise,
  });

  final Object? id;
  final Object? exerciseId;
  final int setNumber;
  final double? weightKg;
  final double? addedLoadKg;
  final int reps;
  final int? durationSeconds;
  final double? distanceKm;

  /// Metric type snapshotted on the set by the backend (falls back to the
  /// exercise's current type).
  final String? metricType;
  final bool isCompleted;

  /// Optional per-set note (max 500 chars on the server).
  final String? notes;
  final ExerciseInfo exercise;

  /// Effective metric type for editing/rendering.
  String get effectiveMetricType =>
      metricType ?? exercise.metricType ?? 'weight_reps';

  double get volume => (weightKg ?? 0) * reps;

  factory SessionSet.fromJson(dynamic raw) {
    if (raw is! Map) throw const FormatException('session set');
    return SessionSet(
      id: raw['id'],
      exerciseId: raw['exercise_id'],
      setNumber: parseInt(raw['set_number']) ?? 0,
      weightKg: parseDecimal(raw['weight_kg']),
      addedLoadKg: parseDecimal(raw['added_load_kg']),
      reps: parseInt(raw['reps']) ?? 0,
      durationSeconds: parseInt(raw['duration_seconds']),
      distanceKm: parseDecimal(raw['distance_km']),
      metricType: raw['metric_type']?.toString(),
      isCompleted: parseBool(raw['is_completed']),
      notes: raw['notes']?.toString(),
      exercise: ExerciseInfo.fromJson(raw['exercise']),
    );
  }
}

/// Trainee workout session with its sets.
class WorkoutSessionModel {
  const WorkoutSessionModel({
    required this.id,
    this.workoutAssignmentId,
    this.traineeId,
    this.startedAt,
    this.completedAt,
    this.notes,
    required this.sets,
    this.isPending = false,
    this.clientSessionId,
  });

  final Object? id;
  final Object? workoutAssignmentId;
  final Object? traineeId;
  final DateTime? startedAt;
  final DateTime? completedAt;
  final String? notes;
  final List<SessionSet> sets;

  /// Finished offline and still waiting in the outbox: the server has not
  /// assigned an id yet, so it is read-only until it syncs.
  final bool isPending;

  /// Idempotency key of a pending session.
  final String? clientSessionId;

  WorkoutSessionModel asPending(String clientSessionId) => WorkoutSessionModel(
    id: null,
    workoutAssignmentId: workoutAssignmentId,
    traineeId: traineeId,
    startedAt: startedAt,
    completedAt: completedAt,
    notes: notes,
    sets: sets,
    isPending: true,
    clientSessionId: clientSessionId,
  );

  bool get isCompleted => completedAt != null;

  double get volume => sets.fold(0, (acc, s) => acc + s.volume);
  int get totalSets => sets.length;
  int get completedSets => sets.where((s) => s.isCompleted).length;

  factory WorkoutSessionModel.fromJson(dynamic raw) {
    if (raw is! Map) throw const FormatException('workout session');
    return WorkoutSessionModel(
      id: raw['id'],
      workoutAssignmentId: raw['workout_assignment_id'],
      traineeId: raw['trainee_id'],
      startedAt: parseDate(raw['started_at']),
      completedAt: parseDate(raw['completed_at']),
      notes: raw['notes']?.toString(),
      sets: mapList(raw['sets'], SessionSet.fromJson),
    );
  }
}

/// Payload body for POST /trainee/sessions.
Map<String, dynamic> buildSessionPayload({
  required Object? assignmentId,
  required DateTime startedAt,
  DateTime? completedAt,
  String? notes,
  Object? scheduleEntryId,
  String? clientSessionId,
  required List<Map<String, dynamic>> sets,
}) {
  return {
    'assignment_id': assignmentId,
    'client_session_id': ?clientSessionId,
    'schedule_entry_id': ?scheduleEntryId,
    'started_at': formatApiInstant(startedAt),
    if (completedAt != null) 'completed_at': formatApiInstant(completedAt),
    if (notes != null && notes.trim().isNotEmpty) 'notes': notes.trim(),
    'sets': sets,
  };
}

/// Payload body for PATCH /trainee/sessions/{id}.
Map<String, dynamic> buildSessionUpdatePayload({
  DateTime? startedAt,
  DateTime? completedAt,
  String? notes,
  String? reason,
  List<Map<String, dynamic>>? sets,
}) {
  return {
    if (startedAt != null) 'started_at': formatApiInstant(startedAt),
    if (completedAt != null) 'completed_at': formatApiInstant(completedAt),
    'notes': ?notes,
    if (reason != null && reason.trim().isNotEmpty) 'reason': reason.trim(),
    'sets': ?sets,
  };
}

/// Which set fields each exercise metric type may carry (mirrors the
/// backend's SetMetricValidator; the server stays the authority).
const Map<String, List<String>> setFieldsByMetric = {
  'weight_reps': ['reps', 'weight_kg'],
  'bodyweight_reps': ['reps', 'added_load_kg'],
  'duration': ['duration_seconds'],
  'distance_duration': ['duration_seconds', 'distance_km'],
};

/// Required set fields per metric type.
const Map<String, List<String>> requiredSetFieldsByMetric = {
  'weight_reps': ['reps'],
  'bodyweight_reps': ['reps'],
  'duration': ['duration_seconds'],
  'distance_duration': ['duration_seconds', 'distance_km'],
};

/// True when [values] carries every required field of [metricType] with a
/// positive value (rows without them are skipped by the form).
bool isSetComplete(String metricType, Map<String, num?> values) {
  final required =
      requiredSetFieldsByMetric[metricType] ??
      requiredSetFieldsByMetric['weight_reps']!;
  return required.every((field) => (values[field] ?? 0) > 0);
}

/// Builds one metric-type-correct set payload. Fields that the metric type
/// does not allow are never sent (the backend rejects them); optional fields
/// are omitted when null or non-positive.
Map<String, dynamic> buildSetPayload({
  required Object? exerciseId,
  required int setNumber,
  String metricType = 'weight_reps',
  int? reps,
  double? weightKg,
  double? addedLoadKg,
  int? durationSeconds,
  double? distanceKm,
  bool isCompleted = false,
  String? notes,
}) {
  final allowed =
      setFieldsByMetric[metricType] ?? setFieldsByMetric['weight_reps']!;
  final values = <String, num?>{
    'reps': reps,
    'weight_kg': weightKg,
    'added_load_kg': addedLoadKg,
    'duration_seconds': durationSeconds,
    'distance_km': distanceKm,
  };
  return {
    'exercise_id': exerciseId,
    'set_number': setNumber,
    for (final field in allowed)
      if (values[field] != null && values[field]! > 0) field: values[field],
    'is_completed': isCompleted,
    if (notes != null && notes.trim().isNotEmpty) 'notes': notes.trim(),
  };
}
