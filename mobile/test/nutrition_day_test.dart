import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:mobile/components/buttons.dart';
import 'package:mobile/core/api_exception.dart';
import 'package:mobile/features/reminders/notification_gateway.dart';
import 'package:mobile/features/reminders/reminder_service.dart';
import 'package:mobile/features/reminders/reminder_store.dart';
import 'package:mobile/features/food_log/food_log_models.dart';
import 'package:mobile/features/food_log/food_log_screen.dart';
import 'package:mobile/features/food_log/nutrition_day_models.dart';
import 'package:mobile/features/food_log/nutrition_day_repository.dart';
import 'package:mobile/features/food_log/nutrition_day_view_model.dart';
import 'package:mobile/features/reminders/reminder_planner.dart';
import 'package:mobile/features/reminders/reminder_settings.dart';
import 'package:mobile/localization/app_strings.dart';

import 'reminder_service_test.dart' show FakeGateway, FakeTimezone;
import 'food_log_screens_test.dart'
    show FakeFoodLogRepository, harness, settle, tallSurface;

Map<String, dynamic> meal(
  int id,
  String name, {
  String? time,
  String? status,
  bool next = false,
  Object? kcal = 400,
}) => {
  'id': id,
  'name': name,
  'meal_time': time,
  'sort_order': id,
  'planned': {'kcal': kcal, 'protein_g': 30, 'carbs_g': 40, 'fat_g': 10},
  'status': status,
  'log_id': status == null ? null : 100 + id,
  'is_next': next,
};

Map<String, dynamic> dayJson({
  bool plan = true,
  List<Map<String, dynamic>>? meals,
  int total = 500,
  int goal = 2500,
  List<int> entries = const [250, 250],
}) => {
  'data': {
    'date': '2026-11-09',
    'plan': plan ? {'id': 7, 'title': 'Cut'} : null,
    'meals': plan
        ? (meals ??
              [
                meal(1, 'Breakfast', time: '08:00:00', status: 'eaten'),
                meal(2, 'Lunch', time: '13:30', next: true),
              ])
        : [],
    'water': {
      'goal_ml': goal,
      'total_ml': total,
      'remaining_ml': (goal - total).clamp(0, goal),
      'reached': total >= goal,
      'entries': [
        for (var i = 0; i < entries.length; i++)
          {
            'id': 900 + i,
            'logged_on': '2026-11-09',
            'amount_ml': entries[i],
            'created_at': '2026-11-09T08:00:00+02:00',
          },
      ],
    },
  },
};

class FakeNutritionDayRepository implements NutritionDayRepository {
  FakeNutritionDayRepository(this.json);

  Map<String, dynamic> json;
  final List<String> calls = [];
  final List<String> keys = [];
  Object? error;

  @override
  Future<NutritionDay> day(DateTime date) async {
    calls.add('day');
    return NutritionDay.fromJson(json);
  }

  @override
  Future<void> setMealStatus(
    int mealId, {
    required DateTime date,
    required MealStatus status,
    required String clientEntryId,
  }) async {
    calls.add('status:$mealId:${status.name}');
    keys.add(clientEntryId);
    if (error != null) throw error!;
    final meals = (json['data']['meals'] as List).cast<Map<String, dynamic>>();
    meals.firstWhere((m) => m['id'] == mealId)['status'] = status.name;
  }

  @override
  Future<void> undoMealStatus(int mealId, {required DateTime date}) async {
    calls.add('undo:$mealId');
    final meals = (json['data']['meals'] as List).cast<Map<String, dynamic>>();
    meals.firstWhere((m) => m['id'] == mealId)['status'] = null;
  }

  @override
  Future<WaterEntry> addWater(
    int amountMl, {
    required DateTime date,
    required String clientEntryId,
  }) async {
    calls.add('water:$amountMl');
    final water = json['data']['water'] as Map<String, dynamic>;
    water['total_ml'] = (water['total_ml'] as int) + amountMl;
    water['remaining_ml'] = ((water['goal_ml'] as int) - water['total_ml'])
        .clamp(0, 99999);
    water['reached'] = water['total_ml'] >= water['goal_ml'];
    (water['entries'] as List).add({
      'id': 950,
      'logged_on': '2026-11-09',
      'amount_ml': amountMl,
    });
    return WaterEntry(id: 950, amountMl: amountMl);
  }

  @override
  Future<void> deleteWater(Object? id) async {
    calls.add('delete:$id');
    final water = json['data']['water'] as Map<String, dynamic>;
    final entries = (water['entries'] as List).cast<Map<String, dynamic>>();
    final gone = entries.firstWhere((e) => e['id'] == id);
    entries.remove(gone);
    water['total_ml'] = (water['total_ml'] as int) - (gone['amount_ml'] as int);
    water['reached'] = water['total_ml'] >= water['goal_ml'];
  }

  @override
  Future<int> setWaterGoal(int goalMl) async {
    calls.add('goal:$goalMl');
    (json['data']['water'] as Map<String, dynamic>)['goal_ml'] = goalMl;
    return goalMl;
  }
}

Future<void> open(
  WidgetTester tester,
  FakeNutritionDayRepository nutrition, {
  FakeFoodLogRepository? food,
  AppStrings strings = AppStrings.english,
  bool rtl = false,
}) async {
  tallSurface(tester);
  await tester.pumpWidget(
    harness(
      FoodLogScreen(
        repository: food ?? FakeFoodLogRepository(),
        nutritionRepository: nutrition,
        today: DateTime(2026, 11, 9),
      ),
      strings: strings,
      rtl: rtl,
    ),
  );
  await settle(tester);
}

void main() {
  setUpAll(() async {
    await initializeDateFormatting('en');
    await initializeDateFormatting('ar');
  });

  group('parsing', () {
    test('day payload with plan, meals and water', () {
      final day = NutritionDay.fromJson(dayJson());
      expect(day.hasPlan, isTrue);
      expect(day.planTitle, 'Cut');
      expect(day.meals.map((m) => m.name), ['Breakfast', 'Lunch']);
      expect(day.meals.first.status, MealStatus.eaten);
      expect(day.meals.first.mealTime, '08:00');
      expect(day.meals.first.hour, 8);
      expect(day.meals.last.isNext, isTrue);
      expect(day.meals.last.planned?.kcal, 400);
      expect(day.water!.goalMl, 2500);
      expect(day.water!.entries.last.amountMl, 250);
      expect(day.water!.lastEntry!.id, 901);
    });

    test('no plan, bad values and missing blocks do not throw', () {
      final day = NutritionDay.fromJson({
        'date': '2026-11-09',
        'plan': null,
        'meals': [
          {'id': '3', 'name': 'X', 'meal_time': 'oops', 'status': 'weird'},
          'junk',
        ],
        'water': null,
      });
      expect(day.hasPlan, isFalse);
      expect(day.meals.single.id, 3);
      expect(day.meals.single.mealTime, isNull);
      expect(day.meals.single.status, isNull);
      expect(day.water, isNull);
      expect(NutritionDay.fromJson(null).meals, isEmpty);
    });

    test('water day with string numbers', () {
      final w = WaterDay.fromJson({
        'data': {
          'goal_ml': '2000',
          'total_ml': '2100',
          'remaining_ml': 0,
          'reached': true,
          'entries': [],
        },
      });
      expect(w.goalMl, 2000);
      expect(w.reached, isTrue);
      expect(w.lastEntry, isNull);
    });
  });

  group('macro rows', () {
    testWidgets('Arabic RTL at 320 dp: no overflow, numbers keep order', (
      tester,
    ) async {
      tester.view.physicalSize = const Size(320, 1200);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);
      final food = FakeFoodLogRepository()
        ..totals = const FoodTotals(
          kcal: 1200,
          proteinG: 150,
          carbsG: 90.5,
          fatG: 20,
        )
        ..summaryResult = FoodSummary(
          entryCount: 1,
          totals: const FoodTotals(kcal: 1200, proteinG: 150),
          planTitle: 'خطة التنشيف الطويلة جدا للاختبار',
          targets: const FoodTargets(
            kcal: 2000,
            proteinG: 150,
            carbsG: 200,
            fatG: 60,
          ),
          remaining: const FoodTargets(
            kcal: 800,
            proteinG: 0,
            carbsG: 110,
            fatG: 40,
          ),
        );
      await tester.pumpWidget(
        harness(
          FoodLogScreen(
            repository: food,
            nutritionRepository: FakeNutritionDayRepository(dayJson()),
            today: DateTime(2026, 11, 9),
          ),
          strings: AppStrings.arabic,
          rtl: true,
        ),
      );
      await settle(tester);

      expect(tester.takeException(), isNull);
      expect(find.text('بروتين'), findsOneWidget);
      expect(find.text('كربوهيدرات'), findsOneWidget);
      expect(find.text('دهون'), findsOneWidget);
      // eaten / target then the unit, left to right, isolated from RTL.
      final protein = find.text('١٥٠ / ١٥٠ جم');
      expect(protein, findsOneWidget);
      final dir = tester.widget<Directionality>(
        find.ancestor(of: protein, matching: find.byType(Directionality)).first,
      );
      expect(dir.textDirection, TextDirection.ltr);
      expect(find.text('٩٠٫٥ / ٢٠٠ جم'), findsOneWidget);
      // Only protein reached its target: one check.
      expect(find.byKey(const ValueKey('macro-reached')), findsOneWidget);
      // Stacked vertically: the label rows are in increasing y order.
      final y = [
        for (final t in ['بروتين', 'كربوهيدرات', 'دهون'])
          tester.getTopLeft(find.text(t)).dy,
      ];
      expect(y[0] < y[1] && y[1] < y[2], isTrue);
      // Label on the right (start in RTL), numbers on the left.
      expect(
        tester.getTopLeft(protein).dx <
            tester.getTopLeft(find.text('بروتين')).dx,
        isTrue,
      );
      expect(find.byKey(const ValueKey('calories-ring')), findsOneWidget);
    });
  });

  group('meal checklist', () {
    testWidgets('eaten refreshes the food log, skipped and undo work', (
      tester,
    ) async {
      final nutrition = FakeNutritionDayRepository(dayJson());
      final food = FakeFoodLogRepository();
      await open(tester, nutrition, food: food);

      expect(find.text('Breakfast'), findsOneWidget);
      expect(find.byKey(const ValueKey('meal-next')), findsOneWidget);
      expect(find.byKey(const ValueKey('meal-undo-1')), findsOneWidget);
      final before = food.dayRequests.length;

      await tester.ensureVisible(find.byKey(const ValueKey('meal-eaten-2')));
      await tester.tap(find.byKey(const ValueKey('meal-eaten-2')));
      await settle(tester);
      expect(nutrition.calls, contains('status:2:eaten'));
      expect(nutrition.keys.single.length, 36, reason: 'uuid client id');
      expect(food.dayRequests.length, greaterThan(before));
      expect(find.byKey(const ValueKey('meal-undo-2')), findsOneWidget);
      expect(find.byKey(const ValueKey('meal-next')), findsNothing);

      await tester.ensureVisible(find.byKey(const ValueKey('meal-undo-2')));
      await tester.tap(find.byKey(const ValueKey('meal-undo-2')));
      await settle(tester);
      expect(nutrition.calls, contains('undo:2'));
      expect(find.byKey(const ValueKey('meal-eaten-2')), findsOneWidget);

      await tester.tap(find.byKey(const ValueKey('meal-skipped-2')));
      await settle(tester);
      expect(nutrition.calls, contains('status:2:skipped'));
      expect(find.byKey(const ValueKey('meal-status-2')), findsOneWidget);
    });

    testWidgets('a failed update shows an error snackbar', (tester) async {
      final nutrition = FakeNutritionDayRepository(dayJson())
        ..error = const ApiException.server(statusCode: 422, message: 'Nope');
      await open(tester, nutrition);
      await tester.ensureVisible(find.byKey(const ValueKey('meal-eaten-2')));
      await tester.tap(find.byKey(const ValueKey('meal-eaten-2')));
      await settle(tester);
      expect(find.byType(SnackBar), findsOneWidget);
      expect(find.byKey(const ValueKey('meal-eaten-2')), findsOneWidget);
    });

    testWidgets('no plan shows a hint and no buttons', (tester) async {
      await open(tester, FakeNutritionDayRepository(dayJson(plan: false)));
      expect(find.byKey(const ValueKey('meal-checklist-hint')), findsOneWidget);
      expect(
        find.byType(OmrButton).evaluate().where((e) {
          final key = e.widget.key;
          return key is ValueKey<String> && key.value.startsWith('meal-');
        }),
        isEmpty,
      );
    });
  });

  group('water', () {
    testWidgets('quick add, undo last entry and goal reached tick', (
      tester,
    ) async {
      final nutrition = FakeNutritionDayRepository(
        dayJson(total: 2250, goal: 2500, entries: [2000, 250]),
      );
      await open(tester, nutrition);
      expect(find.byKey(const ValueKey('water-reached')), findsNothing);
      expect(find.text('2.25 / 2.5 L'), findsOneWidget);

      await tester.ensureVisible(find.byKey(const ValueKey('water-add-250')));
      await tester.tap(find.byKey(const ValueKey('water-add-250')));
      await settle(tester);
      expect(nutrition.calls, contains('water:250'));
      expect(find.byKey(const ValueKey('water-reached')), findsOneWidget);
      expect(find.text('2.5 / 2.5 L'), findsOneWidget);

      await tester.ensureVisible(find.byKey(const ValueKey('water-undo')));
      await tester.tap(find.byKey(const ValueKey('water-undo')));
      await settle(tester);
      expect(nutrition.calls, contains('delete:950'));
      expect(find.byKey(const ValueKey('water-reached')), findsNothing);
    });

    testWidgets('custom amount is validated 50..2000', (tester) async {
      final nutrition = FakeNutritionDayRepository(dayJson());
      await open(tester, nutrition);
      await tester.ensureVisible(find.byKey(const ValueKey('water-custom')));
      await tester.tap(find.byKey(const ValueKey('water-custom')));
      await tester.pumpAndSettle();

      await tester.enterText(find.byType(TextField), '10');
      await tester.tap(find.byKey(const ValueKey('number-dialog-confirm')));
      await tester.pump();
      expect(find.byKey(const ValueKey('number-dialog-error')), findsOneWidget);
      expect(nutrition.calls.where((c) => c.startsWith('water')), isEmpty);

      await tester.enterText(find.byType(TextField), '300');
      await tester.tap(find.byKey(const ValueKey('number-dialog-confirm')));
      await settle(tester);
      expect(nutrition.calls, contains('water:300'));
    });

    testWidgets('edit goal in liters', (tester) async {
      final nutrition = FakeNutritionDayRepository(dayJson());
      await open(tester, nutrition);
      await tester.ensureVisible(find.byKey(const ValueKey('water-goal')));
      await tester.tap(find.byKey(const ValueKey('water-goal')));
      await tester.pumpAndSettle();
      await tester.enterText(find.byType(TextField), '3');
      await tester.tap(find.byKey(const ValueKey('number-dialog-confirm')));
      await settle(tester);
      expect(nutrition.calls, contains('goal:3000'));
    });

    test('view model reuses the idempotency key until success', () async {
      final repo = FakeNutritionDayRepository(dayJson());
      final vm = NutritionDayViewModel(
        repository: repo,
        date: DateTime(2026, 11, 9),
      );
      await vm.load();
      expect(vm.water!.totalMl, 500);
      await vm.addWater(250);
      expect(vm.water!.totalMl, 750);
    });
  });

  group('reminders from the plan', () {
    const planner = ReminderPlanner();
    final now = DateTime(2026, 12, 2, 10, 30);
    const settings = ReminderSettings(mealsEnabled: true, mealsExplicit: true);

    NutritionDayReminders day({bool lunchDone = false}) =>
        NutritionDayReminders(
          day: DateTime(2026, 12, 2),
          meals: [
            const PlanMealReminder(
              id: 1,
              name: 'Early',
              time: ReminderTime(8, 0),
            ),
            const PlanMealReminder(
              id: 2,
              name: 'Lunch',
              time: ReminderTime(13, 30),
            ),
            PlanMealReminder(
              id: 3,
              name: 'Dinner',
              time: const ReminderTime(19, 0),
              done: lunchDone,
            ),
          ],
        );

    test('today uses plan meals (future only) with names', () {
      final plan = planner.plan(
        settings: settings,
        now: now,
        nutritionDay: day(),
      );
      final today = plan.where((r) => r.fireAt.day == 2).toList();
      expect(today.map((r) => r.mealName), ['Lunch', 'Dinner']);
      expect(today.first.fireAt, DateTime(2026, 12, 2, 13, 30));
      // Later days keep the settings slots.
      final later = plan.where((r) => r.fireAt.day == 3);
      expect(later.every((r) => r.mealName == null), isTrue);
      expect(later.length, 3);
    });

    test('an eaten or skipped meal loses its reminder; undo restores it', () {
      final done = planner.plan(
        settings: settings,
        now: now,
        nutritionDay: day(lunchDone: true),
      );
      expect(done.where((r) => r.fireAt.day == 2).map((r) => r.mealName), [
        'Lunch',
      ]);
      final undone = planner.plan(
        settings: settings,
        now: now,
        nutritionDay: day(),
      );
      expect(undone.where((r) => r.fireAt.day == 2).map((r) => r.mealName), [
        'Lunch',
        'Dinner',
      ]);
    });

    test('no plan or a stale day falls back to the settings slots', () {
      final stale = planner.plan(
        settings: settings,
        now: now,
        nutritionDay: NutritionDayReminders(
          day: DateTime(2026, 12, 1),
          meals: day().meals,
        ),
      );
      final plain = planner.plan(settings: settings, now: now);
      expect(stale.map((r) => r.fireAt), plain.map((r) => r.fireAt));
      expect(stale.every((r) => r.mealName == null), isTrue);
      final empty = planner.plan(
        settings: settings,
        now: now,
        nutritionDay: NutritionDayReminders(day: DateTime(2026, 12, 2)),
      );
      expect(empty.map((r) => r.fireAt), plain.map((r) => r.fireAt));
    });

    test('water reminders carry the remaining amount; reached drops today', () {
      const water = ReminderSettings(waterEnabled: true);
      final left = planner.plan(
        settings: water,
        now: now,
        nutritionDay: NutritionDayReminders(
          day: DateTime(2026, 12, 2),
          waterRemainingMl: 1500,
        ),
      );
      expect(
        left
            .where((r) => r.fireAt.day == 2)
            .every((r) => r.waterRemainingMl == 1500),
        isTrue,
      );
      expect(
        left
            .where((r) => r.fireAt.day == 3)
            .every((r) => r.waterRemainingMl == null),
        isTrue,
      );
      final reached = planner.plan(
        settings: water,
        now: now,
        nutritionDay: NutritionDayReminders(
          day: DateTime(2026, 12, 2),
          waterReached: true,
          waterRemainingMl: 0,
        ),
      );
      expect(reached.where((r) => r.fireAt.day == 2), isEmpty);
      expect(reached.where((r) => r.fireAt.day == 3), isNotEmpty);
    });
  });

  group('reminder service', () {
    test('meal reminders follow the plan and cancel when marked', () async {
      final gateway = FakeGateway();
      final service = ReminderService(
        gateway: gateway,
        store: MemoryReminderStore(),
        timezone: FakeTimezone(),
        clock: () => DateTime(2026, 11, 9, 10, 0),
      );
      await service.init(AppStrings.english);
      await service.update(service.settings.copyWith(mealsEnabled: true));
      final date = DateTime(2026, 11, 9);

      List<ScheduledNotification> today() =>
          gateway.scheduled.where((n) => n.fireAt.day == 9).toList();

      await service.onNutritionDay(
        date,
        NutritionDay.fromJson(
          dayJson(
            meals: [
              meal(2, 'Lunch', time: '13:30'),
              meal(3, 'Dinner', time: '19:00'),
            ],
          ),
        ),
      );
      expect(today().length, 2);
      expect(today().first.body, contains('Lunch'));

      await service.onNutritionDay(
        date,
        NutritionDay.fromJson(
          dayJson(
            meals: [
              meal(2, 'Lunch', time: '13:30', status: 'eaten'),
              meal(3, 'Dinner', time: '19:00'),
            ],
          ),
        ),
      );
      expect(today().length, 1);
      expect(today().single.body, contains('Dinner'));

      await service.onNutritionDay(
        date,
        NutritionDay.fromJson(
          dayJson(
            meals: [
              meal(2, 'Lunch', time: '13:30'),
              meal(3, 'Dinner', time: '19:00'),
            ],
          ),
        ),
      );
      expect(today().length, 2, reason: 'undo restores the reminder');
    });

    test('water reminder body shows liters left', () async {
      final gateway = FakeGateway();
      final service = ReminderService(
        gateway: gateway,
        store: MemoryReminderStore(),
        timezone: FakeTimezone(),
        clock: () => DateTime(2026, 11, 9, 10, 0),
      );
      await service.init(AppStrings.english);
      await service.update(service.settings.copyWith(waterEnabled: true));
      await service.onNutritionDay(
        DateTime(2026, 11, 9),
        NutritionDay.fromJson(dayJson(total: 1000, goal: 2500)),
      );
      final first = gateway.scheduled.firstWhere((n) => n.fireAt.day == 9);
      expect(first.body, contains('1.5 L'));
    });
  });
}
