import 'package:flutter/foundation.dart';

import '../../core/api_exception.dart';
import 'custom_exercise_repository.dart';
import 'programs_view_model.dart';

enum MyExercisesStatus { loading, error, ready }

/// Lists and manages the trainee's custom exercises. What the backend did on
/// delete (`deleted` vs `retired`) is reported, never decided locally.
class MyExercisesViewModel extends ChangeNotifier {
  MyExercisesViewModel({required this.repository});

  final CustomExerciseRepository repository;

  MyExercisesStatus status = MyExercisesStatus.loading;
  String? errorMessage;
  List<CustomExercise> items = const [];
  bool busy = false;

  /// Failure of the last write (field errors keyed by request field).
  ProgramWriteFailure? failure;

  /// The last write hit the rate limit (HTTP 429).
  bool rateLimited = false;

  Future<void> load() async {
    status = MyExercisesStatus.loading;
    notifyListeners();
    try {
      items = await repository.list();
      status = MyExercisesStatus.ready;
    } catch (error) {
      errorMessage = error is ApiException ? error.message : null;
      status = MyExercisesStatus.error;
    }
    notifyListeners();
  }

  String? fieldError(String field) {
    final list = failure?.fieldErrors[field];
    return list == null || list.isEmpty ? null : list.join(' ');
  }

  void clearFailure() {
    failure = null;
    rateLimited = false;
  }

  /// Creates (or, with [id], updates) an exercise. True on success.
  Future<bool> save({
    Object? id,
    required String name,
    String? metricType,
    String? equipment,
    String? notes,
  }) async {
    if (busy) return false;
    busy = true;
    clearFailure();
    notifyListeners();
    var ok = false;
    try {
      if (id == null) {
        final created = await repository.create(
          name: name,
          metricType: metricType,
          equipment: equipment,
          notes: notes,
        );
        items = [created, ...items];
      } else {
        final updated = await repository.update(
          id,
          name: name,
          metricType: metricType,
          equipment: equipment,
          notes: notes,
        );
        items = [for (final i in items) '${i.id}' == '$id' ? updated : i];
      }
      ok = true;
    } catch (error) {
      _fail(error);
    }
    busy = false;
    notifyListeners();
    return ok;
  }

  /// Deletes [item]; returns the backend outcome, or null on failure. A
  /// retired exercise stays listed (flagged) because history references it.
  Future<CustomExerciseOutcome?> delete(CustomExercise item) async {
    if (busy) return null;
    busy = true;
    clearFailure();
    notifyListeners();
    CustomExerciseOutcome? outcome;
    try {
      outcome = await repository.delete(item.id);
      items = outcome == CustomExerciseOutcome.deleted
          ? [
              for (final i in items)
                if ('${i.id}' != '${item.id}') i,
            ]
          : [
              for (final i in items)
                if ('${i.id}' == '${item.id}')
                  CustomExercise(
                    id: i.id,
                    name: i.name,
                    metricType: i.metricType,
                    equipment: i.equipment,
                    notes: i.notes,
                    isRetired: true,
                  )
                else
                  i,
            ];
    } catch (error) {
      _fail(error);
    }
    busy = false;
    notifyListeners();
    return outcome;
  }

  void _fail(Object error) {
    failure = ProgramWriteFailure.from(error);
    rateLimited = error is ApiException && error.isRateLimited;
  }
}
