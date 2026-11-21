import 'package:flutter/foundation.dart';

import 'program_draft.dart';
import 'program_repository.dart';
import 'programs_view_model.dart';
import 'workout_program.dart';

/// State for creating/editing an own program. Local validation is a UX
/// courtesy; server 422 errors are kept per field path and shown inline.
class ProgramBuilderViewModel extends ChangeNotifier {
  ProgramBuilderViewModel({
    required this.repository,
    required this.draft,
    this.editingId,
  });

  final ProgramRepository repository;
  final ProgramDraft draft;

  /// Null when creating.
  final Object? editingId;

  bool get isEditing => editingId != null;

  bool saving = false;

  /// Local issues by backend path, shown after the first save attempt.
  Map<String, DraftIssue> issues = const {};

  /// Server-side failure of the last save.
  ProgramWriteFailure? failure;

  bool _attempted = false;
  bool get attempted => _attempted;

  /// First server message for [path] (exact key), if any.
  String? serverError(String path) {
    final list = failure?.fieldErrors[path];
    return list == null || list.isEmpty ? null : list.join(' ');
  }

  /// Server errors that do not belong to a visible field (e.g. `program`,
  /// `days`, unknown keys), shown in a banner.
  List<String> get unattachedServerErrors {
    final errors = failure?.fieldErrors;
    if (errors == null) return const [];
    final out = <String>[];
    errors.forEach((key, value) {
      if (!_isFieldKey(key)) out.addAll(value);
    });
    return out;
  }

  static bool _isFieldKey(String key) =>
      key == 'name' ||
      key == 'description' ||
      RegExp(
        r'^days\.\d+\.(name|day_number|exercises\.\d+\.[\w.]+|cardio_items\.\d+\.\w+)$',
      ).hasMatch(key);

  void touch() => notifyListeners();

  void revalidate() {
    if (_attempted) {
      issues = draft.validate();
      notifyListeners();
    }
  }

  // --- structure editing ---------------------------------------------------

  bool get canAddDay => draft.nextFreeDayNumber != null;

  void addDay() {
    final number = draft.nextFreeDayNumber;
    if (number == null) return;
    draft.days.add(DraftDay(dayNumber: number));
    draft.sortDays();
    _afterStructureChange();
  }

  /// Moves a day to another weekday; the list stays ordered by weekday.
  void setDayNumber(DraftDay day, int number) {
    day.dayNumber = number;
    draft.sortDays();
    _afterStructureChange();
  }

  void removeDay(int index) {
    if (draft.days.length <= 1) return;
    draft.days.removeAt(index);
    _afterStructureChange();
  }

  /// Swaps the weekdays of two neighbouring days (their content trades
  /// places in the week).
  void moveDay(int index, int delta) {
    final target = index + delta;
    if (target < 0 || target >= draft.days.length) return;
    final a = draft.days[index];
    final b = draft.days[target];
    final number = a.dayNumber;
    a.dayNumber = b.dayNumber;
    b.dayNumber = number;
    draft.sortDays();
    _afterStructureChange();
  }

  void addExercise(int dayIndex, DraftExercise exercise) {
    final day = draft.days[dayIndex];
    if (day.exercises.length >= ProgramLimits.maxExercisesPerDay) return;
    day.exercises.add(exercise);
    _afterStructureChange();
  }

  /// Removes a row and returns it so the caller can offer an undo.
  DraftExercise removeExercise(int dayIndex, int index) {
    final removed = draft.days[dayIndex].exercises.removeAt(index);
    _afterStructureChange();
    return removed;
  }

  /// Puts a removed row back (undo). No-op when its day is gone.
  void restoreExercise(DraftDay day, int index, DraftExercise exercise) {
    if (!draft.days.contains(day)) return;
    day.exercises.insert(index.clamp(0, day.exercises.length), exercise);
    _afterStructureChange();
  }

  /// Drag-to-reorder callback (`onReorderItem` semantics: [newIndex] is the
  /// final position after the move). The request order of
  /// the rows becomes the new `sort_order` on save.
  void reorderExercise(int dayIndex, int oldIndex, int newIndex) {
    final list = draft.days[dayIndex].exercises;
    if (oldIndex < 0 || oldIndex >= list.length) return;
    final target = newIndex.clamp(0, list.length - 1);
    if (target == oldIndex) return;
    list.insert(target, list.removeAt(oldIndex));
    _afterStructureChange();
  }

  void toggleExpanded(DraftExercise exercise) {
    exercise.expanded = !exercise.expanded;
    notifyListeners();
  }

  /// True when a local or server error points into this row.
  bool rowHasProblem(int dayIndex, int index) {
    final prefix = 'days.$dayIndex.exercises.$index.';
    return issues.keys.any((k) => k.startsWith(prefix)) ||
        (failure?.fieldErrors.keys.any((k) => k.startsWith(prefix)) ?? false);
  }

  /// Opens the editors of rows with errors so the messages are visible.
  void _expandProblemRows() {
    final keys = [...issues.keys, ...?failure?.fieldErrors.keys];
    final pattern = RegExp(r'^days\.(\d+)\.exercises\.(\d+)\.');
    for (final key in keys) {
      final m = pattern.firstMatch(key);
      if (m == null) continue;
      final d = int.parse(m.group(1)!);
      final e = int.parse(m.group(2)!);
      if (d < draft.days.length && e < draft.days[d].exercises.length) {
        draft.days[d].exercises[e].expanded = true;
      }
    }
  }

  void moveExercise(int dayIndex, int index, int delta) {
    final list = draft.days[dayIndex].exercises;
    final target = index + delta;
    if (target < 0 || target >= list.length) return;
    final item = list.removeAt(index);
    list.insert(target, item);
    _afterStructureChange();
  }

  void addCardio(int dayIndex) {
    final list = draft.days[dayIndex].cardio;
    if (list.length >= ProgramLimits.maxCardioItemsPerDay) return;
    list.add(DraftCardio());
    _afterStructureChange();
  }

  void removeCardio(int dayIndex, int index) {
    draft.days[dayIndex].cardio.removeAt(index);
    _afterStructureChange();
  }

  /// Positions shift on reorder/removal, so stale server errors would point
  /// at the wrong rows: drop them.
  void _afterStructureChange() {
    failure = null;
    if (_attempted) issues = draft.validate();
    notifyListeners();
  }

  // --- saving ----------------------------------------------------------------

  /// Returns the saved program, or null when validation/the server rejected.
  Future<WorkoutProgram?> save() async {
    if (saving) return null;
    _attempted = true;
    failure = null;
    issues = draft.validate();
    if (issues.isNotEmpty) {
      _expandProblemRows();
      notifyListeners();
      return null;
    }
    saving = true;
    notifyListeners();
    WorkoutProgram? saved;
    try {
      saved = isEditing
          ? await repository.update(editingId, draft)
          : await repository.create(draft);
    } catch (error) {
      failure = ProgramWriteFailure.from(error);
      _expandProblemRows();
    }
    saving = false;
    notifyListeners();
    return saved;
  }
}
