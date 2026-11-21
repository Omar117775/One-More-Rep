import 'package:flutter/foundation.dart';

import 'food_log_failure.dart';
import 'food_log_models.dart';
import 'food_log_repository.dart';

enum FoodLogStatus { loading, error, ready }

/// State of the day view: entries, server totals and optional targets.
class FoodLogViewModel extends ChangeNotifier {
  FoodLogViewModel({required this.repository, DateTime? today})
    : _date = _dateOnly(today ?? DateTime.now());

  final FoodLogRepository repository;

  FoodLogStatus status = FoodLogStatus.loading;
  FoodLogFailure? failure;
  FoodLogDay? day;

  /// Null when the backend returned no summary (or it failed): totals only.
  FoodSummary? summary;
  DateTime _date;
  int _loadSeq = 0;
  bool _disposed = false;

  DateTime get date => _date;

  static DateTime _dateOnly(DateTime d) => DateTime(d.year, d.month, d.day);

  bool get isToday => _date == _dateOnly(DateTime.now());

  FoodTotals get totals => day?.totals ?? const FoodTotals();

  /// Targets only when the server provided them; never invented.
  FoodTargets? get targets => summary?.targets;
  FoodTargets? get remaining => summary?.remaining;

  Map<FoodMeal, List<FoodLogEntry>> get byMeal {
    final result = <FoodMeal, List<FoodLogEntry>>{};
    for (final meal in FoodMeal.values) {
      final list = [
        for (final e in day?.entries ?? const <FoodLogEntry>[])
          if (e.meal == meal) e,
      ];
      if (list.isNotEmpty) result[meal] = list;
    }
    return result;
  }

  Future<void> setDate(DateTime value) {
    _date = _dateOnly(value);
    return load();
  }

  Future<void> shiftDays(int delta) =>
      setDate(DateTime(_date.year, _date.month, _date.day + delta));

  Future<void> load({bool silent = false}) async {
    final seq = ++_loadSeq;
    if (!silent) {
      status = FoodLogStatus.loading;
      failure = null;
      notifyListeners();
    }
    final requested = _date;
    try {
      final results = await Future.wait<Object?>([
        repository.day(requested),
        repository
            .summary(requested)
            .then<Object?>((s) => s)
            .catchError((Object _) => null),
      ]);
      if (_disposed || seq != _loadSeq) return;
      day = results[0] as FoodLogDay;
      summary = results[1] as FoodSummary?;
      status = FoodLogStatus.ready;
      failure = null;
    } catch (error) {
      if (_disposed || seq != _loadSeq) return;
      failure = FoodLogFailure.from(error);
      status = FoodLogStatus.error;
    }
    notifyListeners();
  }

  /// Deletes [entry] then reloads. Throws the repository error to the caller.
  Future<void> delete(FoodLogEntry entry) async {
    await repository.delete(entry.id);
    await load(silent: true);
  }

  Future<void> update(
    FoodLogEntry entry, {
    FoodMeal? meal,
    FoodAmount? amount,
  }) async {
    await repository.update(entry.id, meal: meal, amount: amount);
    await load(silent: true);
  }

  static FoodAmount amountOf(FoodLogEntry entry) =>
      entry.isPortion && entry.portionId != null
      ? FoodAmount.portion(entry.portionId!, entry.quantity)
      : FoodAmount.grams(entry.grams ?? entry.quantity);

  @override
  void dispose() {
    _disposed = true;
    super.dispose();
  }
}
