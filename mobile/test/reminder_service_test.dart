import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/core/device_timezone.dart';
import 'package:mobile/design/app_theme.dart';
import 'package:mobile/features/food_log/nutrition_day_models.dart';
import 'package:mobile/features/reminders/notification_gateway.dart';
import 'package:mobile/features/reminders/reminder_planner.dart';
import 'package:mobile/features/reminders/reminder_service.dart';
import 'package:mobile/features/reminders/reminder_settings.dart';
import 'package:mobile/features/reminders/reminder_settings_screen.dart';
import 'package:mobile/features/reminders/reminder_store.dart';
import 'package:mobile/localization/app_strings.dart';

class FakeGateway implements NotificationGateway {
  bool grant = true;
  bool systemEnabled = true;
  int permissionRequests = 0;
  int settingsOpened = 0;
  int cancelAllCalls = 0;
  List<String?> initZones = [];
  List<ScheduledNotification> scheduled = [];

  @override
  Future<void> init({
    required String? timezoneId,
    required void Function(String route) onTap,
  }) async => initZones.add(timezoneId);

  @override
  Future<bool> requestPermission() async {
    permissionRequests++;
    systemEnabled = grant;
    return grant;
  }

  @override
  Future<bool> enabled() async => systemEnabled;

  @override
  Future<void> replaceAll(List<ScheduledNotification> notifications) async =>
      scheduled = notifications;

  @override
  Future<void> cancelAll() async {
    cancelAllCalls++;
    scheduled = [];
  }

  @override
  Future<void> openSystemSettings() async => settingsOpened++;
}

class FakeTimezone implements DeviceTimezoneProvider {
  String? id = 'Africa/Cairo';

  @override
  Future<String?> localTimezone() async => id;
}

void main() {
  // Wednesday 2026-12-02 10:30.
  final now = DateTime(2026, 12, 2, 10, 30);
  late FakeGateway gateway;
  late MemoryReminderStore store;
  late FakeTimezone zone;
  late ReminderService service;

  setUp(() async {
    gateway = FakeGateway();
    store = MemoryReminderStore();
    zone = FakeTimezone();
    service = ReminderService(
      gateway: gateway,
      store: store,
      timezone: zone,
      clock: () => now,
    );
    await service.init(AppStrings.english);
  });

  test('turning on the first reminder asks for permission once', () async {
    final result = await service.update(
      service.settings.copyWith(waterEnabled: true),
    );
    expect(result, ReminderUpdate.saved);
    expect(gateway.permissionRequests, 1);
    expect(gateway.scheduled, isNotEmpty);
    expect(
      gateway.scheduled.every((n) => n.kind == ReminderKind.water),
      isTrue,
    );
    expect(store.settings.waterEnabled, isTrue);

    await service.update(service.settings.copyWith(workoutEnabled: true));
    expect(gateway.permissionRequests, 1, reason: 'already granted');
  });

  group('meal reminders default to on with a plan', () {
    NutritionDay planDay() => const NutritionDay(
      planId: 1,
      meals: [DayMeal(id: 3, name: 'Lunch', mealTime: '13:00')],
    );
    final today = DateTime(2026, 12, 2);

    test('unset + plan: on, saved, asks permission once', () async {
      await service.onNutritionDay(today, planDay());
      expect(service.settings.mealsOn, isTrue);
      expect(store.settings.mealsPlan, isTrue);
      expect(gateway.permissionRequests, 1);
      expect(gateway.scheduled.any((n) => n.kind == ReminderKind.meal), isTrue);

      await service.onNutritionDay(today, planDay());
      expect(gateway.permissionRequests, 1);
    });

    test('explicit off stays off with a plan', () async {
      await service.update(service.settings.copyWith(mealsEnabled: false));
      await service.onNutritionDay(today, planDay());
      expect(service.settings.mealsOn, isFalse);
      expect(gateway.scheduled, isEmpty);
      expect(gateway.permissionRequests, 0);
    });

    test('turning it off later is remembered', () async {
      await service.onNutritionDay(today, planDay());
      await service.update(service.settings.copyWith(mealsEnabled: false));
      await service.onNutritionDay(today, planDay());
      expect(service.settings.mealsOn, isFalse);
      expect(
        ReminderSettings.decode(store.settings.encode()).mealsOn,
        isFalse,
      );
    });

    test('no plan: unchanged behaviour (off)', () async {
      await service.onNutritionDay(today, const NutritionDay());
      expect(service.settings.mealsOn, isFalse);
      expect(service.settings.anyEnabled, isFalse);
      expect(gateway.permissionRequests, 0);
    });
  });

  test('a denied permission keeps reminders off and flags it', () async {
    gateway.grant = false;
    final result = await service.update(
      service.settings.copyWith(workoutEnabled: true),
    );
    expect(result, ReminderUpdate.permissionDenied);
    expect(service.permissionBlocked, isTrue);
    expect(service.settings.workoutEnabled, isFalse);
    expect(gateway.scheduled, isEmpty);
  });

  test('turning everything off cancels all pending reminders', () async {
    await service.update(service.settings.copyWith(waterEnabled: true));
    await service.update(service.settings.copyWith(waterEnabled: false));
    expect(gateway.scheduled, isEmpty);
    expect(gateway.cancelAllCalls, greaterThan(0));
  });

  test('texts follow the app language', () async {
    await service.update(service.settings.copyWith(waterEnabled: true));
    expect(gateway.scheduled.first.title, 'Drink some water 💧');

    await service.onLocaleChanged(AppStrings.arabic);
    expect(gateway.scheduled.first.title, 'اشرب مية 💧');
    expect(gateway.scheduled.first.channelName, 'الماء');
  });

  test('a logged workout moves the inactivity nudge', () async {
    store.lastWorkout = DateTime(2026, 11, 28, 9);
    await service.update(service.settings.copyWith(inactivityEnabled: true));
    final before = gateway.scheduled.single.fireAt;
    expect(before, DateTime(2026, 12, 2, 18), reason: 'overdue: tonight');

    await service.onWorkoutLogged(DateTime(2026, 12, 2, 9));
    final after = gateway.scheduled.single.fireAt;
    expect(after, DateTime(2026, 12, 5, 18));
    expect(after.isAfter(before), isTrue);
  });

  test(
    'subscription reminders use the loaded end date and refresh on resume',
    () async {
      var endsAt = DateTime(2026, 12, 20, 9);
      var loads = 0;
      service.loadSubscriptionEnd = () async {
        loads++;
        return endsAt;
      };
      await service.update(
        service.settings.copyWith(subscriptionEnabled: true),
      );
      expect(loads, 1);
      expect(gateway.scheduled.map((n) => n.fireAt), [
        DateTime(2026, 12, 17, 18),
        DateTime(2026, 12, 19, 18),
      ]);
      expect(gateway.scheduled.last.body, contains('tomorrow'));

      // Renewed while away: the next resume reloads and reschedules.
      endsAt = DateTime(2027, 1, 19, 9);
      await service.onResumed();
      expect(loads, 2);
      expect(gateway.scheduled.first.fireAt, DateTime(2027, 1, 16, 18));
    },
  );

  test('a timezone change re-initialises the zone on resume', () async {
    zone.id = 'Asia/Dubai';
    await service.onResumed();
    expect(gateway.initZones.last, 'Asia/Dubai');
  });

  test('sign-out cancels everything and forgets the settings', () async {
    await service.update(service.settings.copyWith(waterEnabled: true));
    await service.onWorkoutLogged();
    await service.onSignedOut();
    expect(gateway.scheduled, isEmpty);
    expect(service.settings.anyEnabled, isFalse);
    expect(store.settings.anyEnabled, isFalse);
    expect(store.lastWorkout, isNull);
  });

  test('sign-out still completes when the store fails', () async {
    final broken = ReminderService(
      gateway: gateway,
      store: _ThrowingStore(),
      timezone: zone,
      clock: () => now,
    );
    await broken.init(AppStrings.english);
    await expectLater(broken.onSignedOut(), completes);
  });

  test('notification texts never carry personal data', () async {
    await service.update(
      const ReminderSettings(
        workoutEnabled: true,
        mealsEnabled: true,
        waterEnabled: true,
        weighInEnabled: true,
        inactivityEnabled: true,
      ),
    );
    for (final n in gateway.scheduled) {
      expect(n.body, isNot(matches(RegExp(r'\d+(\.\d+)?\s?(kg|كجم|lb)'))));
    }
  });

  group('settings screen', () {
    Widget host(AppStrings strings) => MaterialApp(
      theme: buildAppTheme(),
      locale: Locale(strings.localeName),
      builder: (context, child) => AppStringsScope(
        strings: strings,
        child: Directionality(
          textDirection: strings.localeName == 'ar'
              ? TextDirection.rtl
              : TextDirection.ltr,
          child: child!,
        ),
      ),
      home: ReminderSettingsScreen(service: service),
    );

    testWidgets('toggling water schedules reminders', (tester) async {
      await tester.pumpWidget(host(AppStrings.english));
      await tester.tap(find.byKey(const ValueKey('reminder-toggle-water')));
      await tester.pumpAndSettle();

      expect(gateway.scheduled, isNotEmpty);
      expect(find.text('Every 2 hours'), findsOneWidget);

      await tester.tap(find.byKey(const ValueKey('reminder-water-more')));
      await tester.pumpAndSettle();
      expect(find.text('Every 3 hours'), findsOneWidget);
      expect(service.settings.waterEveryHours, 3);
    });

    testWidgets('denied permission shows the open-settings banner', (
      tester,
    ) async {
      gateway.grant = false;
      await tester.pumpWidget(host(AppStrings.english));
      await tester.tap(find.byKey(const ValueKey('reminder-toggle-workout')));
      await tester.pumpAndSettle();

      expect(
        find.byKey(const ValueKey('reminder-permission-banner')),
        findsOneWidget,
      );
      await tester.tap(find.text('Open settings'));
      expect(gateway.settingsOpened, 1);
    });

    testWidgets('Arabic renders right-to-left with Arabic labels', (
      tester,
    ) async {
      await tester.pumpWidget(host(AppStrings.arabic));
      await tester.pumpAndSettle();

      expect(find.text('التذكيرات'), findsOneWidget);
      expect(find.text('تذكير التمرين'), findsOneWidget);
      final direction = Directionality.of(
        tester.element(find.text('تذكير التمرين')),
      );
      expect(direction, TextDirection.rtl);

      await tester.tap(find.byKey(const ValueKey('reminder-toggle-workout')));
      await tester.pumpAndSettle();
      expect(find.text('جمعة'), findsOneWidget);
    });
  });
}

class _ThrowingStore extends MemoryReminderStore {
  @override
  Future<void> clear() async => throw StateError('no prefs');
}
