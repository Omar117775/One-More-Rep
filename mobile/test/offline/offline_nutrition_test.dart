import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:mobile/core/api_exception.dart';
import 'package:mobile/core/offline/offline_store.dart';
import 'package:mobile/core/offline/outbox.dart';
import 'package:mobile/core/offline/sync_service.dart';
import 'package:mobile/design/app_theme.dart';
import 'package:mobile/features/food_log/food_log_models.dart';
import 'package:mobile/features/food_log/food_log_repository.dart';
import 'package:mobile/features/food_log/nutrition_day_models.dart';
import 'package:mobile/features/food_log/nutrition_day_repository.dart';
import 'package:mobile/features/food_log/nutrition_day_view_model.dart';
import 'package:mobile/features/food_log/nutrition_day_widgets.dart';
import 'package:mobile/features/food_log/offline_nutrition.dart';
import 'package:mobile/localization/app_strings.dart';
import 'package:mobile/localization/offline_strings.dart';

final _date = DateTime(2026, 12, 8);
const _ymd = '2026-12-08';

NutritionDay _cached() => NutritionDay.fromJson({
  'date': _ymd,
  'plan': {'id': 1, 'title': 'Cut'},
  'meals': [
    {'id': 1, 'name': 'Breakfast', 'sort_order': 1},
    {'id': 2, 'name': 'Lunch', 'sort_order': 2, 'status': 'skipped'},
  ],
  'water': {
    'goal_ml': 2000,
    'total_ml': 500,
    'remaining_ml': 1500,
    'reached': false,
    'entries': [
      {'id': 10, 'amount_ml': 500},
    ],
  },
});

class _Inner implements NutritionDayRepository {
  final deletedWater = <Object?>[];

  @override
  Future<NutritionDay> day(DateTime date) async => _cached();

  @override
  Future<void> setMealStatus(
    int mealId, {
    required DateTime date,
    required MealStatus status,
    required String clientEntryId,
  }) async => throw ApiException.failure(NetworkFailureKind.noNetwork);

  @override
  Future<void> undoMealStatus(int mealId, {required DateTime date}) async =>
      throw ApiException.failure(NetworkFailureKind.noNetwork);

  @override
  Future<WaterEntry> addWater(
    int amountMl, {
    required DateTime date,
    required String clientEntryId,
  }) async => throw ApiException.failure(NetworkFailureKind.noNetwork);

  @override
  Future<void> deleteWater(Object? id) async => deletedWater.add(id);

  @override
  Future<int> setWaterGoal(int goalMl) async => goalMl;
}

class _FoodInner implements FoodLogRepository {
  @override
  dynamic noSuchMethod(Invocation invocation) =>
      throw ApiException.failure(NetworkFailureKind.noNetwork);
}

class _Rig {
  _Rig() {
    sync = SyncService(
      outbox: Outbox(MemoryOfflineStore()),
      userId: () => 7,
      isOnline: () => online,
      send: (item) async {
        sent.add(item);
        final fail = failNext;
        if (fail != null) {
          failNext = null;
          throw fail;
        }
      },
    );
    repo = OfflineNutritionDayRepository(
      _Inner(),
      sync,
      isOffline: () => !online,
    );
  }

  bool online = false;
  final sent = <OutboxItem>[];
  ApiException? failNext;
  late final SyncService sync;
  late final OfflineNutritionDayRepository repo;
}

void main() {
  setUpAll(() async {
    await initializeDateFormatting('en');
    await initializeDateFormatting('ar');
  });

  group('coalescing', () {
    test('two statuses for one meal and date: the latest wins', () async {
      final rig = _Rig();
      await rig.repo.setMealStatus(
        1,
        date: _date,
        status: MealStatus.eaten,
        clientEntryId: 'a',
      );
      await rig.repo.setMealStatus(
        1,
        date: _date,
        status: MealStatus.skipped,
        clientEntryId: 'b',
      );
      await rig.repo.setMealStatus(
        2,
        date: _date,
        status: MealStatus.eaten,
        clientEntryId: 'c',
      );
      expect(rig.sync.items, hasLength(2));
      expect(rig.sync.items.first.body['status'], 'skipped');
    });

    test('undo while the status is still queued just removes it', () async {
      final rig = _Rig();
      await rig.repo.setMealStatus(
        1,
        date: _date,
        status: MealStatus.eaten,
        clientEntryId: 'a',
      );
      await rig.repo.undoMealStatus(1, date: _date);
      expect(rig.sync.items, isEmpty);
    });

    test(
      'undo of a synced status queues one DELETE; a new status replaces it',
      () async {
        final rig = _Rig();
        await rig.repo.undoMealStatus(2, date: _date);
        await rig.repo.undoMealStatus(2, date: _date);
        expect(rig.sync.items.single.method, 'DELETE');
        expect(rig.sync.items.single.body['date'], _ymd);
        await rig.repo.setMealStatus(
          2,
          date: _date,
          status: MealStatus.eaten,
          clientEntryId: 'z',
        );
        expect(rig.sync.items.single.method, 'PUT');
      },
    );
  });

  group('water', () {
    test('a failed send is replayed with the same client_entry_id', () async {
      final rig = _Rig()..online = true;
      rig.failNext = ApiException.failure(NetworkFailureKind.noNetwork);
      final entry = await rig.repo.addWater(
        250,
        date: _date,
        clientEntryId: 'drink-1',
      );
      expect(entry.isPending, isTrue);
      await rig.sync.flush();
      await rig.sync.flush();
      expect(rig.sent.map((i) => i.body['client_entry_id']), [
        'drink-1',
        'drink-1',
      ]);
      expect(rig.sync.items, isEmpty, reason: 'delivered once, then removed');
    });

    test('deleting a pending drink removes it from the queue', () async {
      final rig = _Rig();
      final entry = await rig.repo.addWater(
        250,
        date: _date,
        clientEntryId: 'drink-2',
      );
      expect(rig.sync.items, hasLength(1));
      await rig.repo.deleteWater(entry.id);
      expect(rig.sync.items, isEmpty);
    });

    test('deleting a synced drink or changing the goal needs internet', () {
      final rig = _Rig();
      expect(
        () => rig.repo.deleteWater(10),
        throwsA(isA<ApiException>().having((e) => e.isNetwork, 'net', true)),
      );
      expect(() => rig.repo.setWaterGoal(2500), throwsA(isA<ApiException>()));
    });

    test('view model: undo removes the last pending drink', () async {
      final rig = _Rig();
      final vm = NutritionDayViewModel(repository: rig.repo, date: _date);
      await vm.load();
      await vm.addWater(250);
      expect(vm.water!.totalMl, 750);
      await vm.undoWater();
      expect(vm.water!.totalMl, 500);
      expect(rig.sync.items, isEmpty);
    });
  });

  group('offline day view', () {
    test('cached day with queued statuses and drinks on top', () async {
      final rig = _Rig();
      await rig.repo.setMealStatus(
        1,
        date: _date,
        status: MealStatus.eaten,
        clientEntryId: 'a',
      );
      await rig.repo.undoMealStatus(2, date: _date);
      await rig.repo.addWater(250, date: _date, clientEntryId: 'w');
      final day = await rig.repo.day(_date);
      expect(day.meals[0].status, MealStatus.eaten);
      expect(day.meals[0].isPending, isTrue);
      expect(day.meals[1].status, isNull, reason: 'queued undo');
      expect(day.meals[1].isPending, isTrue);
      expect(day.water!.totalMl, 750);
      expect(day.water!.remainingMl, 1250);
      expect(day.water!.hasPending, isTrue);
      // Another date is untouched.
      final other = await rig.repo.day(DateTime(2026, 12, 9));
      expect(other.water!.totalMl, 500, reason: 'queued drinks are per date');
      expect(
        OfflineNutritionDayRepository.overlay(
          _cached(),
          DateTime(2026, 12, 9),
          rig.sync.items,
        ).meals[0].isPending,
        isFalse,
      );
    });

    test('goal reached by queued drinks is shown', () {
      final water = _cached().water!.withPendingDrinks([
        const WaterEntry(id: 'p', amountMl: 2000, isPending: true),
      ]);
      expect(water.reached, isTrue);
      expect(water.remainingMl, 0);
    });

    testWidgets('the water card marks waiting entries', (tester) async {
      final water = _cached().water!.withPendingDrinks([
        const WaterEntry(id: 'p', amountMl: 250, isPending: true),
      ]);
      await tester.pumpWidget(
        MaterialApp(
          theme: buildAppTheme(),
          home: AppStringsScope(
            strings: AppStrings.english,
            child: Scaffold(
              body: SingleChildScrollView(
                child: WaterCard(
                  water: water,
                  busy: false,
                  onAdd: (_) {},
                  onCustom: () {},
                  onUndo: () {},
                  onEditGoal: () {},
                ),
              ),
            ),
          ),
        ),
      );
      expect(find.byKey(const ValueKey('water-pending')), findsOneWidget);
      expect(find.text(OfflineStrings.english.waitingToSync), findsOneWidget);
    });
  });

  group('reconnect', () {
    test('every queued item is sent exactly once', () async {
      final rig = _Rig();
      await rig.sync.userChanged();
      await rig.repo.setMealStatus(
        1,
        date: _date,
        status: MealStatus.eaten,
        clientEntryId: 'a',
      );
      await rig.repo.addWater(250, date: _date, clientEntryId: 'w');
      await rig.repo.undoMealStatus(2, date: _date);
      final food = OfflineFoodLogRepository(
        _FoodInner(),
        rig.sync,
        isOffline: () => !rig.online,
      );
      final entry = await food.add(
        foodId: 5,
        meal: FoodMeal.lunch,
        amount: const FoodAmount.grams(150),
        clientEntryId: 'f1',
        date: _date,
      );
      expect(entry.clientEntryId, 'f1');
      expect(rig.sent, isEmpty);
      expect(rig.sync.items, hasLength(4));

      rig.online = true;
      await rig.sync.flush();
      await rig.sync.flush();
      expect(rig.sent.map((i) => '${i.method} ${i.path}').toList(), [
        'PUT /trainee/nutrition/meals/1/status',
        'POST /trainee/water',
        'DELETE /trainee/nutrition/meals/2/status',
        'POST /trainee/food-log',
      ]);
      expect(rig.sync.items, isEmpty);
      expect(
        rig.sent.last.body['client_entry_id'],
        'f1',
        reason: 'food add keeps its stable id',
      );
    });

    test('online-only nutrition writes are refused while offline', () {
      final rig = _Rig();
      final food = OfflineFoodLogRepository(
        _FoodInner(),
        rig.sync,
        isOffline: () => true,
      );
      expect(() => food.delete(3), throwsA(isA<ApiException>()));
      expect(() => food.parse('rice'), throwsA(isA<ApiException>()));
    });
  });
}
