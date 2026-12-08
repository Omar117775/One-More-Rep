import '../../core/offline/outbox.dart';
import '../../data/models/assignment.dart';
import '../../data/models/workout_session.dart';

/// Local, display-only snapshot of a session finished offline, stored in the
/// outbox item's `meta` (never sent). Shaped like the server JSON so
/// [WorkoutSessionModel.fromJson] reads it; exercise names come from the plan
/// the user trained with.
Map<String, dynamic> pendingSessionSnapshot({
  required Map<String, dynamic> payload,
  required Map<String, ExerciseInfo> exercisesById,
}) {
  final sets = <Map<String, dynamic>>[];
  for (final raw in (payload['sets'] as List? ?? const [])) {
    if (raw is! Map) continue;
    final set = Map<String, dynamic>.from(raw);
    final info = exercisesById['${set['exercise_id']}'];
    sets.add({
      ...set,
      'metric_type': ?info?.metricType,
      'exercise': {
        'id': set['exercise_id'],
        'name': info?.name ?? '',
        'metric_type': ?info?.metricType,
      },
    });
  }
  return {
    'workout_assignment_id': payload['assignment_id'],
    'started_at': payload['started_at'],
    'completed_at': payload['completed_at'],
    'notes': payload['notes'],
    'sets': sets,
  };
}

/// Sessions still waiting in the outbox, newest first, marked pending.
List<WorkoutSessionModel> pendingSessionsFrom(List<OutboxItem> items) {
  final result = <WorkoutSessionModel>[];
  for (final item in items) {
    final key = item.clientSessionId;
    final snapshot = item.meta['session'];
    if (key == null || snapshot is! Map) continue;
    try {
      result.add(WorkoutSessionModel.fromJson(snapshot).asPending(key));
    } catch (_) {
      // A damaged snapshot is not shown; the item itself still syncs.
    }
  }
  return result.reversed.toList();
}
