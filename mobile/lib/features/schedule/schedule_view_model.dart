import 'package:flutter/foundation.dart';

import '../../core/api_exception.dart';
import '../../data/models/assignment.dart';
import '../programs/program_repository.dart';
import '../programs/programs_view_model.dart';
import '../programs/workout_program.dart';
import 'schedule_entry.dart';
import 'schedule_repository.dart';

enum ScheduleLoadStatus { loading, error, ready }

/// Month-by-month schedule with generate/cancel actions. All eligibility
/// (ownership, window limits, subscription, status transitions) is decided by
/// the backend; failures are surfaced through [writeFailure].
class ScheduleViewModel extends ChangeNotifier {
  ScheduleViewModel({
    required this.repository,
    required this.programs,
    DateTime Function()? clock,
  }) : _clock = clock ?? DateTime.now {
    final now = _clock();
    month = DateTime(now.year, now.month);
  }

  final ScheduleRepository repository;
  final ProgramRepository programs;
  final DateTime Function() _clock;

  /// First day of the displayed month.
  late DateTime month;

  ScheduleLoadStatus status = ScheduleLoadStatus.loading;
  String? errorMessage;
  List<ScheduleEntry> entries = const [];

  /// Programs used to resolve "start session" and generation targets.
  ProgramCatalog catalog = const ProgramCatalog();

  bool busy = false;
  ProgramWriteFailure? writeFailure;

  /// Today as a calendar date in the device clock.
  DateTime get today {
    final now = _clock();
    return DateTime(now.year, now.month, now.day);
  }

  DateTime get _monthEnd => DateTime(month.year, month.month + 1, 0);

  /// Entries grouped by date (sorted ascending).
  List<MapEntry<String, List<ScheduleEntry>>> get byDate {
    final grouped = <String, List<ScheduleEntry>>{};
    for (final entry in entries) {
      grouped.putIfAbsent(entry.dateKey, () => []).add(entry);
    }
    final keys = grouped.keys.toList()..sort();
    return [for (final k in keys) MapEntry(k, grouped[k]!)];
  }

  /// Own, active programs with a usable assignment (generation targets).
  List<WorkoutProgram> get generatablePrograms => [
    for (final p in catalog.ownPrograms)
      if (p.canStartSession) p,
  ];

  Future<void> load() async {
    final keepReady = status == ScheduleLoadStatus.ready;
    if (!keepReady) {
      status = ScheduleLoadStatus.loading;
      notifyListeners();
    }
    try {
      entries = await repository.range(
        from: DateTime(month.year, month.month, 1),
        to: _monthEnd,
      );
      errorMessage = null;
      status = ScheduleLoadStatus.ready;
    } on ApiException catch (error) {
      errorMessage = error.message;
      status = ScheduleLoadStatus.error;
    } catch (_) {
      errorMessage = null;
      status = ScheduleLoadStatus.error;
    }
    notifyListeners();
    _loadPrograms();
  }

  /// Programs only enrich actions; failing here must not block the calendar.
  Future<void> _loadPrograms() async {
    try {
      catalog = await programs.programs();
      notifyListeners();
    } catch (_) {
      // Start/generate simply stay unavailable.
    }
  }

  Future<void> shiftMonth(int delta) {
    month = DateTime(month.year, month.month + delta);
    status = ScheduleLoadStatus.loading;
    return load();
  }

  Future<void> showMonthOf(DateTime date) {
    month = DateTime(date.year, date.month);
    status = ScheduleLoadStatus.loading;
    return load();
  }

  /// (program, day) the entry points to, when both can be resolved.
  ({WorkoutProgram program, ProgramDay day})? resolveStart(
    ScheduleEntry entry,
  ) => resolveScheduleStart(catalog, entry);

  Future<bool> cancel(ScheduleEntry entry) =>
      _write(() => repository.cancel(entry.id));

  Future<ScheduleGenerateResult?> generate({
    required WorkoutProgram program,
    required DateTime from,
    required DateTime to,
  }) async {
    ScheduleGenerateResult? result;
    final ok = await _write(() async {
      result = await repository.generate(
        assignmentId: program.assignment!.id,
        from: from,
        to: to,
      );
      return null;
    });
    if (!ok) return null;
    // Show the month the new entries start in.
    await showMonthOf(from);
    return result;
  }

  Future<bool> _write(Future<Object?> Function() action) async {
    if (busy) return false;
    busy = true;
    writeFailure = null;
    notifyListeners();
    var ok = false;
    try {
      await action();
      ok = true;
    } catch (error) {
      writeFailure = ProgramWriteFailure.from(error);
    }
    busy = false;
    notifyListeners();
    if (ok) await load();
    return ok;
  }
}

/// (program, day) a scheduled entry points to, when the entry can still be
/// started and both are in [catalog]. Eligibility is re-checked by the
/// backend when the session is saved.
({WorkoutProgram program, ProgramDay day})? resolveScheduleStart(
  ProgramCatalog catalog,
  ScheduleEntry entry,
) {
  if (entry.status != ScheduleStatus.scheduled) return null;
  for (final program in catalog.all) {
    final assignment = program.assignment;
    if (assignment == null || !program.canStartSession) continue;
    if ('${assignment.id}' != '${entry.assignmentId}') continue;
    for (final day in program.days) {
      if ('${day.id}' == '${entry.dayId}') {
        return (program: program, day: day);
      }
    }
  }
  return null;
}
