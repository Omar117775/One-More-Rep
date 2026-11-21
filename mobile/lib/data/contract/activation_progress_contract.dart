/// Models and JSON parsing for the activation gate, registration and the
/// performance-progress API (docs/architecture/ACTIVATION_AND_PROGRESS.md).
///
/// EVERY parser for these payloads lives in this one file so a later contract
/// change stays local. The server decides activation and every number shown;
/// nothing here validates or derives business rules.
library;

import '../../core/parsing.dart';

// ---------------------------------------------------------------------------
// Activation
// ---------------------------------------------------------------------------

/// Server-reported activation status. `active` covers activated, grandfathered
/// and exempt (coach/admin) accounts.
enum ActivationStatus { none, pending, active }

/// The user's open activation request (`pending_request`).
class ActivationRequestInfo {
  const ActivationRequestInfo({
    required this.id,
    required this.reference,
    this.status = 'pending',
    this.requestedPlanId,
    this.note,
    this.createdAt,
  });

  final Object? id;

  /// Non-secret reference (e.g. `AR-7K3F9Q`) shown to the user and quoted when the team is contacted.
  final String reference;
  final String status;
  final Object? requestedPlanId;
  final String? note;
  final DateTime? createdAt;
}

/// `activation` block of /auth/me, /auth/register, /activation and
/// /activation/requests.
class ActivationInfo {
  const ActivationInfo({required this.status, this.pendingRequest});

  static const active = ActivationInfo(status: ActivationStatus.active);
  static const none = ActivationInfo(status: ActivationStatus.none);

  final ActivationStatus status;

  final ActivationRequestInfo? pendingRequest;

  /// True when the gate must keep the user out of the shell.
  bool get blocksAccess => status != ActivationStatus.active;
}

ActivationStatus _statusOf(Object? raw) {
  switch (raw?.toString().trim().toLowerCase()) {
    case 'none':
      return ActivationStatus.none;
    case 'pending':
      return ActivationStatus.pending;
    default:
      return ActivationStatus.active;
  }
}

ActivationRequestInfo? _requestOf(dynamic raw) {
  if (raw is! Map) return null;
  final reference = raw['reference']?.toString() ?? '';
  if (reference.isEmpty) return null;
  return ActivationRequestInfo(
    id: raw['id'],
    reference: reference,
    status: raw['status']?.toString() ?? 'pending',
    requestedPlanId: raw['requested_plan_id'],
    note: raw['note']?.toString(),
    createdAt: parseDate(raw['created_at']),
  );
}

/// Parses an `activation` block; null when the block is absent (unknown).
/// Unknown fields are ignored so older servers still parse.
ActivationInfo? parseActivation(dynamic raw) {
  if (raw is! Map) return null;
  return ActivationInfo(
    status: _statusOf(raw['status']),
    pendingRequest: _requestOf(raw['pending_request']),
  );
}

/// `{data:{status, pending_request}}` of GET /activation and
/// POST /activation/requests.
ActivationInfo parseActivationResponse(dynamic body) {
  final data = body is Map ? body['data'] : null;
  return parseActivation(data) ?? ActivationInfo.none;
}

/// Activation block of a 403 `activation_required` body, when present.
ActivationInfo? parseActivationRequiredBody(dynamic body) =>
    body is Map ? parseActivation(body['activation']) : null;

/// `activation` block that follows a successful redeem (top level).
ActivationInfo? parseRedeemActivation(dynamic body) =>
    body is Map ? parseActivation(body['activation']) : null;

/// The backend returns 403 with the stable code `email_unverified` on every
/// `verified` route (EnsureApiEmailIsVerified). The message match is only a
/// fallback for older servers without the code.
bool isEmailUnverifiedError({int? statusCode, String? code, String? message}) {
  if (statusCode != 403) return false;
  if (code == 'email_unverified') return true;
  if (code != null && code.isNotEmpty) return false;
  final m = (message ?? '').toLowerCase();
  return m.contains('not verified') || m.contains('unverified');
}

// ---------------------------------------------------------------------------
// Performance progress (owner decision J)
// ---------------------------------------------------------------------------

/// One logged set of GET /trainee/performance/exercises/{id}/history. The
/// name is the snapshot taken when the set was logged.
class PerformanceSetEntry {
  const PerformanceSetEntry({
    required this.setId,
    this.sessionId,
    this.exerciseId,
    required this.exerciseName,
    this.programName,
    this.setNumber = 0,
    this.metricType = 'weight_reps',
    this.weightKg,
    this.addedLoadKg,
    this.reps,
    this.durationSeconds,
    this.distanceKm,
    this.performedAt,
    this.notes,
    this.revisionCount = 0,
  });

  final Object? setId;
  final Object? sessionId;
  final Object? exerciseId;
  final String exerciseName;
  final String? programName;
  final int setNumber;
  final String metricType;
  final double? weightKg;
  final double? addedLoadKg;
  final int? reps;
  final int? durationSeconds;
  final double? distanceKm;
  final DateTime? performedAt;
  final String? notes;
  final int revisionCount;

  /// True when the set was corrected after it was logged.
  bool get wasCorrected => revisionCount > 0;
}

/// One keyset page of history; [nextCursor] is null on the last page.
class PerformanceHistoryPage {
  const PerformanceHistoryPage({required this.entries, this.nextCursor});

  final List<PerformanceSetEntry> entries;
  final String? nextCursor;
}

PerformanceSetEntry? _entryOf(dynamic raw) {
  if (raw is! Map) return null;
  return PerformanceSetEntry(
    setId: raw['set_id'],
    sessionId: raw['session_id'],
    exerciseId: raw['exercise_id'],
    exerciseName: raw['exercise_name']?.toString() ?? '',
    programName: raw['program_name']?.toString(),
    setNumber: parseInt(raw['set_number']) ?? 0,
    metricType: raw['metric_type']?.toString() ?? 'weight_reps',
    weightKg: parseDecimal(raw['weight_kg']),
    addedLoadKg: parseDecimal(raw['added_load_kg']),
    reps: parseInt(raw['reps']),
    durationSeconds: parseInt(raw['duration_seconds']),
    distanceKm: parseDecimal(raw['distance_km']),
    performedAt: parseDate(raw['performed_at']),
    notes: raw['notes']?.toString(),
    revisionCount: parseInt(raw['revision_count']) ?? 0,
  );
}

PerformanceHistoryPage parsePerformanceHistory(dynamic body) {
  final data = body is Map ? body['data'] : null;
  final meta = body is Map ? body['meta'] : null;
  final cursor = meta is Map ? meta['next_cursor']?.toString() : null;
  return PerformanceHistoryPage(
    entries: [for (final raw in data is List ? data : const []) ?_entryOf(raw)],
    nextCursor: (cursor == null || cursor.isEmpty) ? null : cursor,
  );
}

/// One comparable configuration inside a session: the same weight (or added
/// load / distance). Reps are only ever compared within a configuration.
class PerformanceConfiguration {
  const PerformanceConfiguration({
    this.metricType = 'weight_reps',
    this.weightKg,
    this.addedLoadKg,
    this.distanceKm,
    this.sets = 0,
    this.bestReps,
    this.totalReps = 0,
    this.repsDelta,
    this.bestDurationSeconds,
    this.durationDeltaSeconds,
    this.volumeKg = 0,
  });

  final String metricType;
  final double? weightKg;
  final double? addedLoadKg;
  final double? distanceKm;
  final int sets;
  final int? bestReps;
  final int totalReps;

  /// Change in best reps vs the previous session at the same load; null when
  /// never done at this load before.
  final int? repsDelta;
  final int? bestDurationSeconds;
  final int? durationDeltaSeconds;
  final double volumeKg;

  /// The load that identifies this configuration (weight or added load).
  double? get loadKg =>
      metricType == 'bodyweight_reps' ? addedLoadKg : weightKg;
}

/// Per-session aggregates of GET .../progress.
class PerformanceSession {
  const PerformanceSession({
    this.sessionId,
    this.performedAt,
    this.programName,
    this.sets = 0,
    this.volumeKg = 0,
    this.maxWeightKg,
    this.maxWeightDeltaKg,
    this.estimatedOneRmKg,
    this.estimatedOneRmDeltaKg,
    this.configurations = const [],
  });

  final Object? sessionId;
  final DateTime? performedAt;
  final String? programName;
  final int sets;
  final double volumeKg;
  final double? maxWeightKg;
  final double? maxWeightDeltaKg;
  final double? estimatedOneRmKg;
  final double? estimatedOneRmDeltaKg;
  final List<PerformanceConfiguration> configurations;
}

/// A personal record (`record_type`: max_weight, estimated_1rm,
/// max_bodyweight_reps).
class PerformanceRecord {
  const PerformanceRecord({
    required this.recordType,
    this.value,
    this.reps,
    this.exerciseId,
    this.exerciseName,
    this.achievedAt,
  });

  final String recordType;
  final double? value;
  final int? reps;
  final Object? exerciseId;
  final String? exerciseName;
  final DateTime? achievedAt;
}

class ExercisePerformance {
  const ExercisePerformance({
    this.exerciseId,
    this.sessions = const [],
    this.records = const [],
  });

  final Object? exerciseId;

  /// Chronological (oldest first).
  final List<PerformanceSession> sessions;
  final List<PerformanceRecord> records;

  bool get isEmpty => sessions.isEmpty;
}

PerformanceConfiguration? _configOf(dynamic raw) {
  if (raw is! Map) return null;
  return PerformanceConfiguration(
    metricType: raw['metric_type']?.toString() ?? 'weight_reps',
    weightKg: parseDecimal(raw['weight_kg']),
    addedLoadKg: parseDecimal(raw['added_load_kg']),
    distanceKm: parseDecimal(raw['distance_km']),
    sets: parseInt(raw['sets']) ?? 0,
    bestReps: parseInt(raw['best_reps']),
    totalReps: parseInt(raw['total_reps']) ?? 0,
    repsDelta: parseInt(raw['reps_delta']),
    bestDurationSeconds: parseInt(raw['best_duration_seconds']),
    durationDeltaSeconds: parseInt(raw['duration_delta_seconds']),
    volumeKg: parseDecimal(raw['volume_kg']) ?? 0,
  );
}

PerformanceSession? _sessionOf(dynamic raw) {
  if (raw is! Map) return null;
  final configs = raw['configurations'];
  return PerformanceSession(
    sessionId: raw['session_id'],
    performedAt: parseDate(raw['performed_at']),
    programName: raw['program_name']?.toString(),
    sets: parseInt(raw['sets']) ?? 0,
    volumeKg: parseDecimal(raw['volume_kg']) ?? 0,
    maxWeightKg: parseDecimal(raw['max_weight_kg']),
    maxWeightDeltaKg: parseDecimal(raw['max_weight_delta_kg']),
    estimatedOneRmKg: parseDecimal(raw['estimated_1rm_kg']),
    estimatedOneRmDeltaKg: parseDecimal(raw['estimated_1rm_delta_kg']),
    configurations: [
      for (final c in configs is List ? configs : const []) ?_configOf(c),
    ],
  );
}

PerformanceRecord? _recordOf(dynamic raw) {
  if (raw is! Map) return null;
  final type = raw['record_type']?.toString() ?? '';
  if (type.isEmpty) return null;
  return PerformanceRecord(
    recordType: type,
    value: parseDecimal(raw['value']),
    reps: parseInt(raw['reps']),
    exerciseId: raw['exercise_id'],
    exerciseName: raw['exercise_name']?.toString(),
    achievedAt: parseDate(raw['achieved_at']),
  );
}

List<T> _listOf<T>(dynamic raw, T? Function(dynamic) map) => [
  for (final item in raw is List ? raw : const []) ?map(item),
];

ExercisePerformance parseExercisePerformance(dynamic body) {
  final data = body is Map ? body['data'] : null;
  if (data is! Map) return const ExercisePerformance();
  return ExercisePerformance(
    exerciseId: data['exercise_id'],
    sessions: _listOf(data['sessions'], _sessionOf),
    records: _listOf(data['personal_records'], _recordOf),
  );
}

/// One of the most-trained exercises of a period.
class PerformanceTopExercise {
  const PerformanceTopExercise({
    this.exerciseId,
    required this.exerciseName,
    this.sets = 0,
    this.reps = 0,
    this.volumeKg = 0,
  });

  final Object? exerciseId;
  final String exerciseName;
  final int sets;
  final int reps;
  final double volumeKg;
}

/// GET /trainee/performance/summary.
class PerformanceSummary {
  const PerformanceSummary({
    required this.period,
    this.sets = 0,
    this.reps = 0,
    this.volumeKg = 0,
    this.sessions = 0,
    this.activeDays = 0,
    this.sessionsPerWeek = 0,
    this.topExercises = const [],
    this.records = const [],
  });

  final String period;
  final int sets;
  final int reps;
  final double volumeKg;
  final int sessions;

  /// Distinct calendar days with at least one completed set.
  final int activeDays;
  final double sessionsPerWeek;
  final List<PerformanceTopExercise> topExercises;
  final List<PerformanceRecord> records;

  bool get isEmpty => sets == 0 && sessions == 0;
}

PerformanceTopExercise? _topOf(dynamic raw) {
  if (raw is! Map) return null;
  return PerformanceTopExercise(
    exerciseId: raw['exercise_id'],
    exerciseName: raw['exercise_name']?.toString() ?? '',
    sets: parseInt(raw['sets']) ?? 0,
    reps: parseInt(raw['reps']) ?? 0,
    volumeKg: parseDecimal(raw['volume_kg']) ?? 0,
  );
}

PerformanceSummary parsePerformanceSummary(dynamic body, String period) {
  final data = body is Map ? body['data'] : null;
  if (data is! Map) return PerformanceSummary(period: period);
  return PerformanceSummary(
    period: data['period']?.toString() ?? period,
    sets: parseInt(data['sets']) ?? 0,
    reps: parseInt(data['reps']) ?? 0,
    volumeKg: parseDecimal(data['volume_kg']) ?? 0,
    sessions: parseInt(data['sessions']) ?? 0,
    activeDays: parseInt(data['active_days']) ?? 0,
    sessionsPerWeek: parseDecimal(data['sessions_per_week']) ?? 0,
    topExercises: _listOf(data['top_exercises'], _topOf),
    records: _listOf(data['personal_records'], _recordOf),
  );
}
