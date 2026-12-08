import 'package:flutter/foundation.dart';

import '../../core/uuid.dart';
import 'nutrition_day_models.dart';
import 'nutrition_day_repository.dart';

/// State of the meal checklist and water card for one day. Every number comes
/// from the backend: after each write the day is fetched again.
class NutritionDayViewModel extends ChangeNotifier {
  NutritionDayViewModel({
    required this.repository,
    required DateTime date,
    this.onDayLoaded,
    // ignore: prefer_initializing_formals
  }) : _date = date;

  final NutritionDayRepository repository;

  /// Called with every fresh server day (reminders re-plan from it).
  final void Function(DateTime date, NutritionDay day)? onDayLoaded;

  DateTime _date;
  NutritionDay? day;
  bool loading = false;

  /// Meal ids with a request in flight (their buttons are disabled).
  final Set<int> busyMeals = {};
  bool waterBusy = false;
  int _seq = 0;
  bool _disposed = false;

  /// Idempotency keys, stable across retries of the same unchanged action.
  final Map<String, String> _keys = {};

  DateTime get date => _date;
  bool get hasPlan => day?.hasPlan ?? false;
  WaterDay? get water => day?.water;

  Future<void> setDate(DateTime value) {
    _date = value;
    return load();
  }

  Future<void> load() async {
    final seq = ++_seq;
    final requested = _date;
    loading = true;
    notifyListeners();
    try {
      final loaded = await repository.day(requested);
      if (_disposed || seq != _seq) return;
      day = loaded;
      onDayLoaded?.call(requested, loaded);
    } catch (_) {
      if (_disposed || seq != _seq) return;
      // The checklist and water are optional extras: the food log stays usable.
      day = null;
    }
    loading = false;
    notifyListeners();
  }

  Future<void> _refresh() async {
    try {
      final loaded = await repository.day(_date);
      if (_disposed) return;
      day = loaded;
      onDayLoaded?.call(_date, loaded);
    } catch (_) {
      // Keep the last known day; the write itself succeeded.
    }
    notifyListeners();
  }

  /// Marks [meal] eaten or skipped. Throws the repository error.
  Future<void> setMealStatus(DayMeal meal, MealStatus status) async {
    if (busyMeals.contains(meal.id)) return;
    busyMeals.add(meal.id);
    notifyListeners();
    try {
      final key = _keys.putIfAbsent(
        'meal:${meal.id}:${status.name}',
        generateUuidV4,
      );
      await repository.setMealStatus(
        meal.id,
        date: _date,
        status: status,
        clientEntryId: key,
      );
      _keys.remove('meal:${meal.id}:${status.name}');
      await _refresh();
    } finally {
      busyMeals.remove(meal.id);
      if (!_disposed) notifyListeners();
    }
  }

  /// Removes the status of [meal] (server removes the entries it created).
  Future<void> undoMeal(DayMeal meal) async {
    if (busyMeals.contains(meal.id)) return;
    busyMeals.add(meal.id);
    notifyListeners();
    try {
      await repository.undoMealStatus(meal.id, date: _date);
      await _refresh();
    } finally {
      busyMeals.remove(meal.id);
      if (!_disposed) notifyListeners();
    }
  }

  Future<void> addWater(int amountMl) async {
    if (waterBusy) return;
    waterBusy = true;
    notifyListeners();
    try {
      final key = _keys.putIfAbsent('water:$amountMl', generateUuidV4);
      await repository.addWater(amountMl, date: _date, clientEntryId: key);
      _keys.remove('water:$amountMl');
      await _refresh();
    } finally {
      waterBusy = false;
      if (!_disposed) notifyListeners();
    }
  }

  /// Deletes the last water entry of the day. No-op without entries.
  Future<void> undoWater() async {
    final last = water?.lastEntry;
    if (last == null || waterBusy) return;
    waterBusy = true;
    notifyListeners();
    try {
      await repository.deleteWater(last.id);
      await _refresh();
    } finally {
      waterBusy = false;
      if (!_disposed) notifyListeners();
    }
  }

  Future<void> setGoal(int goalMl) async {
    if (waterBusy) return;
    waterBusy = true;
    notifyListeners();
    try {
      await repository.setWaterGoal(goalMl);
      await _refresh();
    } finally {
      waterBusy = false;
      if (!_disposed) notifyListeners();
    }
  }

  @override
  void dispose() {
    _disposed = true;
    super.dispose();
  }
}
