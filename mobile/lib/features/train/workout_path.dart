import 'package:shared_preferences/shared_preferences.dart';

import '../../data/models/assignment.dart';
import '../../data/models/workout_session.dart';
import '../programs/workout_program.dart';
import '../records/personal_record.dart';

/// The two training paths of the Workout tab. They never share plans,
/// history or progress.
enum WorkoutPath {
  coach,
  personal;

  static WorkoutPath? parse(String? raw) => switch (raw) {
    'coach' => coach,
    'personal' => personal,
    _ => null,
  };
}

/// Remembers the last-used path. Local only (SharedPreferences).
abstract class WorkoutPathStore {
  Future<WorkoutPath?> read();
  Future<void> write(WorkoutPath path);
}

const _pathKey = 'omr_workout_path';

class PrefsWorkoutPathStore implements WorkoutPathStore {
  @override
  Future<WorkoutPath?> read() async {
    try {
      final prefs = await SharedPreferences.getInstance();
      return WorkoutPath.parse(prefs.getString(_pathKey));
    } catch (_) {
      return null;
    }
  }

  @override
  Future<void> write(WorkoutPath path) async {
    try {
      final prefs = await SharedPreferences.getInstance();
      await prefs.setString(_pathKey, path.name);
    } catch (_) {
      // Remembering the path is a convenience only.
    }
  }
}

class MemoryWorkoutPathStore implements WorkoutPathStore {
  MemoryWorkoutPathStore([this.value]);

  WorkoutPath? value;

  @override
  Future<WorkoutPath?> read() async => value;

  @override
  Future<void> write(WorkoutPath path) async => value = path;
}

/// Strict ownership split of assignments, programs and sessions by path.
///
/// A program is "coach" when its `owner_type` is `coach`, "personal" when it
/// is `trainee`. A session belongs to the path of the assignment it was
/// logged against; a session whose assignment is unknown to both sets
/// belongs to neither path (never guessed).
class WorkoutPathScope {
  WorkoutPathScope({
    required Iterable<Assignment> assignments,
    ProgramCatalog catalog = const ProgramCatalog(),
  }) {
    for (final a in assignments) {
      (a.program.isOwn ? _personalIds : _coachIds).add('${a.id}');
    }
    for (final p in catalog.coachPrograms) {
      final id = p.assignment?.id;
      if (id != null) _coachIds.add('$id');
    }
    for (final p in catalog.ownPrograms) {
      final id = p.assignment?.id;
      if (id != null) _personalIds.add('$id');
    }
  }

  final Set<String> _coachIds = {};
  final Set<String> _personalIds = {};

  bool ownsAssignment(WorkoutPath path, Object? assignmentId) {
    if (assignmentId == null) return false;
    final key = '$assignmentId';
    return switch (path) {
      WorkoutPath.coach =>
        _coachIds.contains(key) && !_personalIds.contains(key),
      WorkoutPath.personal =>
        _personalIds.contains(key) && !_coachIds.contains(key),
    };
  }

  bool includesSession(WorkoutPath path, WorkoutSessionModel session) =>
      ownsAssignment(path, session.workoutAssignmentId);

  List<WorkoutSessionModel> sessionsFor(
    WorkoutPath path,
    Iterable<WorkoutSessionModel> sessions,
  ) => [
    for (final s in sessions)
      if (includesSession(path, s)) s,
  ];

  /// Records that were set in one of [sessions] (matched by session id).
  List<PersonalRecord> recordsFor(
    Iterable<PersonalRecord> records,
    Iterable<WorkoutSessionModel> sessions,
  ) {
    final ids = {for (final s in sessions) '${s.id}'};
    return [
      for (final r in records)
        if (r.sessionId != null && ids.contains('${r.sessionId}')) r,
    ];
  }
}
