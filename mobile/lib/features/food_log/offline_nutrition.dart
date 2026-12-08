import '../../core/api_exception.dart';
import '../../core/offline/outbox.dart';
import '../../core/offline/sync_service.dart';
import '../../core/parsing.dart';
import 'food_log_models.dart';
import 'food_log_repository.dart';
import 'nutrition_day_models.dart';
import 'nutrition_day_repository.dart';

final _mealPath = RegExp(r'^/trainee/nutrition/meals/(\d+)/status$');
const _pendingPrefix = 'pending:';

ApiException _needsInternet() =>
    ApiException.failure(NetworkFailureKind.noNetwork);

/// Meal status and water of the day tracker with offline support (phase 1b).
///
/// Writes that fail because the network is down (or while the app already
/// knows it is offline) go to the outbox and are sent later; reads come from
/// the cached day with the queued changes laid over it (display only: the
/// server's day replaces everything after the sync). Water goal changes and
/// deleting an already-synced drink stay online-only.
class OfflineNutritionDayRepository implements NutritionDayRepository {
  OfflineNutritionDayRepository(
    this._inner,
    this._sync, {
    required this.isOffline,
  });

  final NutritionDayRepository _inner;
  final SyncService _sync;
  final bool Function() isOffline;

  @override
  Future<NutritionDay> day(DateTime date) async =>
      overlay(await _inner.day(date), date, _sync.items);

  /// Lays queued meal statuses and drinks of [date] over [loaded].
  static NutritionDay overlay(
    NutritionDay loaded,
    DateTime date,
    List<OutboxItem> queued,
  ) {
    final ymd = formatDateYdm(date);
    final statuses = <int, MealStatus?>{};
    final drinks = <WaterEntry>[];
    for (final item in queued) {
      if (item.body['date'] != ymd) continue;
      if (item.kind == OutboxKind.mealStatus ||
          item.kind == OutboxKind.mealUndo) {
        final id = int.tryParse(
          _mealPath.firstMatch(item.path)?.group(1) ?? '',
        );
        if (id == null) continue;
        statuses[id] = item.kind == OutboxKind.mealUndo
            ? null
            : MealStatus.parse(item.body['status']);
      } else if (item.kind == OutboxKind.waterAdd) {
        drinks.add(
          WaterEntry(
            id: '$_pendingPrefix${item.body['client_entry_id']}',
            amountMl: parseInt(item.body['amount_ml']) ?? 0,
            loggedOn: ymd,
            isPending: true,
          ),
        );
      }
    }
    if (statuses.isEmpty && drinks.isEmpty) return loaded;
    return NutritionDay(
      date: loaded.date,
      planId: loaded.planId,
      planTitle: loaded.planTitle,
      meals: [
        for (final meal in loaded.meals)
          statuses.containsKey(meal.id)
              ? meal.withPendingStatus(statuses[meal.id])
              : meal,
      ],
      water: loaded.water?.withPendingDrinks(drinks),
    );
  }

  Future<void> _queueStatus(
    int mealId,
    String ymd,
    MealStatus status,
    String key,
  ) => _sync.enqueue(
    method: 'PUT',
    path: '/trainee/nutrition/meals/$mealId/status',
    body: {'date': ymd, 'status': status.name, 'client_entry_id': key},
    kind: OutboxKind.mealStatus,
  );

  @override
  Future<void> setMealStatus(
    int mealId, {
    required DateTime date,
    required MealStatus status,
    required String clientEntryId,
  }) async {
    final ymd = formatDateYdm(date)!;
    if (isOffline()) {
      await _queueStatus(mealId, ymd, status, clientEntryId);
      return;
    }
    // A queued change for this meal and date would override this one later.
    await _sync.removeQueued(OutboxPolicy.mealKey(mealId, ymd));
    try {
      await _inner.setMealStatus(
        mealId,
        date: date,
        status: status,
        clientEntryId: clientEntryId,
      );
    } on ApiException catch (error) {
      if (!error.isNetwork) rethrow;
      await _queueStatus(mealId, ymd, status, clientEntryId);
    }
  }

  Future<void> _queueUndo(int mealId, String ymd) => _sync.enqueue(
    method: 'DELETE',
    path: '/trainee/nutrition/meals/$mealId/status',
    body: {'date': ymd},
    kind: OutboxKind.mealUndo,
  );

  @override
  Future<void> undoMealStatus(int mealId, {required DateTime date}) async {
    final ymd = formatDateYdm(date)!;
    final key = OutboxPolicy.mealKey(mealId, ymd);
    final queued = _sync.queued(key);
    // Undo of a status that never reached the server: just forget it.
    if (queued != null && queued.kind == OutboxKind.mealStatus) {
      await _sync.removeQueued(key);
      return;
    }
    if (isOffline()) {
      await _queueUndo(mealId, ymd);
      return;
    }
    try {
      await _inner.undoMealStatus(mealId, date: date);
      await _sync.removeQueued(key);
    } on ApiException catch (error) {
      if (!error.isNetwork) rethrow;
      await _queueUndo(mealId, ymd);
    }
  }

  Future<WaterEntry> _queueWater(int amountMl, String ymd, String key) async {
    await _sync.enqueue(
      method: 'POST',
      path: '/trainee/water',
      body: {'amount_ml': amountMl, 'date': ymd, 'client_entry_id': key},
      kind: OutboxKind.waterAdd,
    );
    return WaterEntry(
      id: '$_pendingPrefix$key',
      amountMl: amountMl,
      loggedOn: ymd,
      isPending: true,
    );
  }

  @override
  Future<WaterEntry> addWater(
    int amountMl, {
    required DateTime date,
    required String clientEntryId,
  }) async {
    final ymd = formatDateYdm(date)!;
    if (isOffline()) return _queueWater(amountMl, ymd, clientEntryId);
    try {
      return await _inner.addWater(
        amountMl,
        date: date,
        clientEntryId: clientEntryId,
      );
    } on ApiException catch (error) {
      if (!error.isNetwork) rethrow;
      return _queueWater(amountMl, ymd, clientEntryId);
    }
  }

  @override
  Future<void> deleteWater(Object? id) async {
    if (id is String && id.startsWith(_pendingPrefix)) {
      // Never synced: removing it from the queue is the whole delete.
      await _sync.removeQueued(
        OutboxPolicy.waterKey(id.substring(_pendingPrefix.length)),
      );
      return;
    }
    if (isOffline()) throw _needsInternet();
    await _inner.deleteWater(id);
  }

  @override
  Future<int> setWaterGoal(int goalMl) {
    if (isOffline()) throw _needsInternet();
    return _inner.setWaterGoal(goalMl);
  }
}

/// Food log with offline add (the stable `client_entry_id` makes a replay
/// harmless). Everything else, including the AI parse/confirm flow, is
/// online-only and fails fast with a friendly network error while offline.
class OfflineFoodLogRepository implements FoodLogRepository {
  OfflineFoodLogRepository(this._inner, this._sync, {this.isOffline = _never});

  static bool _never() => false;

  final FoodLogRepository _inner;
  final SyncService _sync;
  final bool Function() isOffline;

  T _online<T>(T Function() call) {
    if (isOffline()) throw _needsInternet();
    return call();
  }

  @override
  Future<List<Food>> searchFoods(String query, {String locale = 'en'}) =>
      _online(() => _inner.searchFoods(query, locale: locale));

  @override
  Future<FoodLogDay> day(DateTime date) => _inner.day(date);

  @override
  Future<FoodSummary> summary(DateTime date) => _inner.summary(date);

  Future<FoodLogEntry> _queue({
    required Object? foodId,
    required FoodMeal meal,
    required FoodAmount amount,
    required String clientEntryId,
    DateTime? date,
  }) async {
    await _sync.enqueue(
      method: 'POST',
      path: '/trainee/food-log',
      body: {
        'food_id': foodId,
        'meal': meal.name,
        ...amount.toJson(),
        // Always the local day at queue time: a sync after midnight must not
        // move the entry to the next day.
        'date': formatDateYdm(date ?? DateTime.now()),
        'client_entry_id': clientEntryId,
      },
      kind: OutboxKind.foodLogAdd,
    );
    // Nutrients are the server's to compute: none are shown until it syncs.
    return FoodLogEntry(
      id: '$_pendingPrefix$clientEntryId',
      foodId: foodId,
      foodName: '',
      meal: meal,
      quantity: amount.count ?? amount.grams ?? 0,
      unit: amount.portionId == null ? 'g' : 'portion',
      nutrients: const FoodNutrients(kcal: 0, proteinG: 0, carbsG: 0, fatG: 0),
      clientEntryId: clientEntryId,
    );
  }

  @override
  Future<FoodLogEntry> add({
    required Object? foodId,
    required FoodMeal meal,
    required FoodAmount amount,
    required String clientEntryId,
    DateTime? date,
  }) async {
    Future<FoodLogEntry> queue() => _queue(
      foodId: foodId,
      meal: meal,
      amount: amount,
      clientEntryId: clientEntryId,
      date: date,
    );
    if (isOffline()) return queue();
    try {
      return await _inner.add(
        foodId: foodId,
        meal: meal,
        amount: amount,
        clientEntryId: clientEntryId,
        date: date,
      );
    } on ApiException catch (error) {
      if (!error.isNetwork) rethrow;
      return queue();
    }
  }

  @override
  Future<FoodLogEntry> update(
    Object? id, {
    FoodMeal? meal,
    DateTime? date,
    FoodAmount? amount,
  }) =>
      _online(() => _inner.update(id, meal: meal, date: date, amount: amount));

  @override
  Future<void> delete(Object? id) => _online(() => _inner.delete(id));

  @override
  Future<FoodParse> parse(String text, {FoodMeal? meal, DateTime? date}) =>
      _online(() => _inner.parse(text, meal: meal, date: date));

  @override
  Future<FoodLogDay> confirm(
    Object? parseId, {
    required List<ConfirmLine> items,
    FoodMeal? meal,
    DateTime? date,
  }) => _online(
    () => _inner.confirm(parseId, items: items, meal: meal, date: date),
  );
}
