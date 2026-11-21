import 'package:flutter/foundation.dart';

import '../../core/api_exception.dart';
import '../../data/models/assignment.dart';
import '../../data/models/workout_session.dart';
import '../../data/repositories/train_repository.dart';
import '../coach/coach_repository.dart';
import '../programs/program_repository.dart';
import '../programs/workout_program.dart';
import '../records/personal_record.dart';
import '../records/personal_records_repository.dart';
import '../schedule/schedule_entry.dart';
import '../schedule/schedule_repository.dart';
import 'workout_path.dart';

enum WorkoutHubStatus { loading, ready, error }

/// Aggregate numbers for one path (derived from that path's sessions only).
class WorkoutPathStats {
  const WorkoutPathStats({
    required this.sessions,
    required this.volumeKg,
    required this.records,
  });

  final int sessions;
  final double volumeKg;
  final int records;
}

/// A coach-scheduled entry that can be started.
class CoachScheduleItem {
  const CoachScheduleItem({
    required this.entry,
    required this.assignment,
    required this.day,
  });

  final ScheduleEntry entry;
  final Assignment assignment;
  final ProgramDay day;
}

/// State of the Workout tab. Composes the existing repositories only; the
/// path split is [WorkoutPathScope] (strict by program `owner_type` and
/// assignment ownership). Whether anything is allowed is the backend's call.
class WorkoutHubViewModel extends ChangeNotifier {
  WorkoutHubViewModel({
    required this.train,
    required this.programs,
    required this.pathStore,
    this.coaches,
    this.schedule,
    this.records,
    DateTime Function()? clock,
  }) : _clock = clock ?? DateTime.now;

  final TrainRepository train;
  final ProgramRepository programs;
  final WorkoutPathStore pathStore;
  final CoachRepository? coaches;
  final ScheduleRepository? schedule;
  final PersonalRecordsRepository? records;
  final DateTime Function() _clock;

  WorkoutHubStatus status = WorkoutHubStatus.loading;
  String? errorMessage;
  bool subscriptionRequired = false;

  List<Assignment> assignments = const [];
  List<WorkoutSessionModel> sessions = const [];
  ProgramCatalog catalog = const ProgramCatalog();
  Map<String, String> coachNames = const {};
  bool hasActiveRelationship = false;
  List<PersonalRecord> allRecords = const [];
  List<ScheduleEntry> upcoming = const [];
  WorkoutPathScope scope = WorkoutPathScope(assignments: const []);

  WorkoutPath? _path;
  bool _chosen = false;

  /// Selected path. Before the first choice or stored value it follows the
  /// data: coach when the trainee has one, otherwise personal.
  WorkoutPath get path =>
      _path ?? (hasCoach ? WorkoutPath.coach : WorkoutPath.personal);

  bool get hasCoach => coachAssignments.isNotEmpty || hasActiveRelationship;

  /// Assigned (owner_type coach) assignments, active first. Personal
  /// self-assignments are never included.
  List<Assignment> get coachAssignments {
    final list = [
      for (final a in assignments)
        if (!a.program.isOwn) a,
    ];
    int rank(Assignment a) => a.isActive ? 0 : (a.isUpcoming ? 1 : 2);
    list.sort((a, b) => rank(a).compareTo(rank(b)));
    return list;
  }

  /// Coach assignments grouped by owning coach in first-seen order.
  List<MapEntry<Object?, List<Assignment>>> get coachGroups {
    final groups = <String, List<Assignment>>{};
    final ids = <String, Object?>{};
    for (final a in coachAssignments) {
      final key = '${a.program.coachId}';
      ids[key] = a.program.coachId;
      (groups[key] ??= []).add(a);
    }
    return [for (final e in groups.entries) MapEntry(ids[e.key], e.value)];
  }

  String? coachName(Object? coachId) => coachNames['$coachId'];

  /// Own programs only (owner_type trainee), active first.
  List<WorkoutProgram> get personalPlans {
    final list = [
      for (final p in catalog.ownPrograms)
        if (p.isOwn) p,
    ];
    list.sort((a, b) => (a.isActive ? 0 : 1).compareTo(b.isActive ? 0 : 1));
    return list;
  }

  List<WorkoutSessionModel> sessionsOf(WorkoutPath p) {
    final list = scope.sessionsFor(p, sessions);
    DateTime at(WorkoutSessionModel s) =>
        s.startedAt ?? DateTime.fromMillisecondsSinceEpoch(0);
    list.sort((a, b) => at(b).compareTo(at(a)));
    return list;
  }

  WorkoutPathStats statsOf(WorkoutPath p) {
    final own = sessionsOf(p);
    return WorkoutPathStats(
      sessions: own.length,
      volumeKg: own.fold(0.0, (sum, s) => sum + s.volume),
      records: scope.recordsFor(allRecords, own).length,
    );
  }

  /// Upcoming scheduled entries that belong to a coach assignment.
  List<CoachScheduleItem> get coachSchedule {
    final byId = {for (final a in coachAssignments) '${a.id}': a};
    final items = <CoachScheduleItem>[];
    for (final e in upcoming) {
      if (e.status != ScheduleStatus.scheduled) continue;
      final assignment = byId['${e.assignmentId}'];
      if (assignment == null) continue;
      final day = assignment.program.days
          .where((d) => '${d.id}' == '${e.dayId}')
          .firstOrNull;
      if (day == null || day.exercises.isEmpty) continue;
      items.add(CoachScheduleItem(entry: e, assignment: assignment, day: day));
    }
    return items;
  }

  Future<void> restorePath() async {
    final stored = await pathStore.read();
    if (stored != null && !_chosen) {
      _path = stored;
      notifyListeners();
    }
  }

  void selectPath(WorkoutPath next) {
    _chosen = true;
    if (_path == next) return;
    _path = next;
    notifyListeners();
    pathStore.write(next);
  }

  Future<void> load() async {
    final keepReady = status == WorkoutHubStatus.ready;
    if (!keepReady) {
      status = WorkoutHubStatus.loading;
      notifyListeners();
    }
    try {
      final core = await Future.wait<Object>([
        train.assignments(),
        train.sessions(),
        programs.programs(),
      ]);
      assignments = core[0] as List<Assignment>;
      sessions = core[1] as List<WorkoutSessionModel>;
      catalog = core[2] as ProgramCatalog;
      scope = WorkoutPathScope(assignments: assignments, catalog: catalog);
      status = WorkoutHubStatus.ready;
      errorMessage = null;
      subscriptionRequired = false;
      await _loadOptional();
    } on ApiException catch (error) {
      errorMessage = error.message;
      subscriptionRequired = error.isSubscriptionExpired;
      if (!keepReady) status = WorkoutHubStatus.error;
    } catch (_) {
      errorMessage = null;
      if (!keepReady) status = WorkoutHubStatus.error;
    }
    notifyListeners();
  }

  /// Decorations that must never block the tab: coach names, records and the
  /// coach schedule window.
  Future<void> _loadOptional() async {
    final names = <String, String>{};
    var active = false;
    try {
      for (final r in await coaches?.relationships() ?? const []) {
        if (r.isActive) active = true;
        if (r.label.isNotEmpty) names['${r.coachId}'] = r.label;
      }
    } catch (_) {}
    coachNames = names;
    hasActiveRelationship = active;
    try {
      allRecords = await records?.records() ?? const [];
    } catch (_) {
      allRecords = const [];
    }
    try {
      final now = _clock();
      final from = DateTime(now.year, now.month, now.day);
      upcoming =
          await schedule?.range(
            from: from,
            to: from.add(const Duration(days: 14)),
          ) ??
          const [];
    } catch (_) {
      upcoming = const [];
    }
  }
}
