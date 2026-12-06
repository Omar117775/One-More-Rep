import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/reminders/reminder_planner.dart';
import 'package:mobile/features/reminders/reminder_settings.dart';

void main() {
  const planner = ReminderPlanner();
  // Wednesday 2026-12-02 10:30 local.
  final now = DateTime(2026, 12, 2, 10, 30);

  group('workout', () {
    test('fires on the chosen weekdays at the chosen time, future only', () {
      final plan = planner.plan(
        settings: const ReminderSettings(
          workoutEnabled: true,
          workoutDays: {DateTime.wednesday, DateTime.saturday},
          workoutTime: ReminderTime(9, 0),
        ),
        now: now,
      );
      // Wednesday 09:00 is already past; next are Sat 5th and Wed 9th... but
      // the horizon is 7 days (2nd–8th), so only Saturday.
      expect(plan.map((r) => r.fireAt), [DateTime(2026, 12, 5, 9, 0)]);
      expect(plan.single.kind.route, 'workout');
    });
  });

  group('water window', () {
    test('every 2 hours from 9:00 to 22:00 inclusive', () {
      final times = ReminderPlanner.waterTimes(
        const ReminderSettings(
          waterEveryHours: 2,
          waterStart: ReminderTime(9, 0),
          waterEnd: ReminderTime(22, 0),
        ),
      );
      expect(times.map((t) => t.hour), [9, 11, 13, 15, 17, 19, 21]);
    });

    test('an end equal to or before the start yields only the start', () {
      final times = ReminderPlanner.waterTimes(
        const ReminderSettings(
          waterStart: ReminderTime(20, 0),
          waterEnd: ReminderTime(8, 0),
        ),
      );
      expect(times, [const ReminderTime(20, 0)]);
    });

    test('today skips slots that are already past', () {
      final plan = const ReminderPlanner(horizonDays: 1)
          .plan(settings: const ReminderSettings(waterEnabled: true), now: now);
      expect(plan.map((r) => r.fireAt.hour), [11, 13, 15, 17, 19, 21]);
    });
  });

  group('64-cap prioritisation', () {
    test('keeps one-offs and the nearest recurring reminders', () {
      final plan = planner.plan(
        settings: const ReminderSettings(
          waterEnabled: true,
          waterEveryHours: 1,
          mealsEnabled: true,
          subscriptionEnabled: true,
          inactivityEnabled: true,
        ),
        now: now,
        subscriptionEndsAt: DateTime(2026, 12, 8, 12),
        lastWorkoutAt: DateTime(2026, 12, 1, 19),
      );
      expect(plan.length, 64);
      final kinds = plan.map((r) => r.kind).toSet();
      expect(kinds, contains(ReminderKind.subscriptionEnding));
      expect(kinds, contains(ReminderKind.inactivity));
      // Sorted, and the recurring ones kept are the earliest.
      for (var i = 1; i < plan.length; i++) {
        expect(plan[i].fireAt.isBefore(plan[i - 1].fireAt), isFalse);
      }
      final latestRecurring = plan
          .where((r) => !r.kind.isOneOff)
          .map((r) => r.fireAt)
          .reduce((a, b) => a.isAfter(b) ? a : b);
      expect(latestRecurring.isBefore(DateTime(2026, 12, 8)), isTrue);
      expect(plan.map((r) => r.id).toSet().length, 64, reason: 'unique ids');
    });
  });

  group('subscription ending', () {
    test('3 days and 1 day before the end date at 18:00', () {
      final plan = planner.plan(
        settings: const ReminderSettings(subscriptionEnabled: true),
        now: now,
        subscriptionEndsAt: DateTime(2026, 12, 20, 9),
      );
      expect(plan.map((r) => (r.fireAt, r.daysLeft)), [
        (DateTime(2026, 12, 17, 18), 3),
        (DateTime(2026, 12, 19, 18), 1),
      ]);
    });

    test('a renewed end date moves the reminders; past ones are dropped', () {
      final plan = planner.plan(
        settings: const ReminderSettings(subscriptionEnabled: true),
        now: now,
        subscriptionEndsAt: DateTime(2026, 12, 4, 9),
      );
      // 3-days-before (1st) is past; 1-day-before (3rd 18:00) remains.
      expect(plan.single.daysLeft, 1);
      expect(plan.single.fireAt, DateTime(2026, 12, 3, 18));
    });

    test('nothing without an end date', () {
      expect(
        planner.plan(
          settings: const ReminderSettings(subscriptionEnabled: true),
          now: now,
        ),
        isEmpty,
      );
    });
  });

  group('inactivity nudge', () {
    test('3 days after the last workout at 18:00', () {
      expect(
        ReminderPlanner.inactivityFireAt(
          now: now,
          lastWorkoutAt: DateTime(2026, 12, 1, 7),
        ),
        DateTime(2026, 12, 4, 18),
      );
    });

    test('logging a workout pushes it forward', () {
      final before = ReminderPlanner.inactivityFireAt(
        now: now,
        lastWorkoutAt: DateTime(2026, 11, 30, 7),
      );
      final after = ReminderPlanner.inactivityFireAt(
        now: now,
        lastWorkoutAt: now,
      );
      expect(after.isAfter(before), isTrue);
      expect(after, DateTime(2026, 12, 5, 18));
    });

    test('long inactive: the next 18:00', () {
      expect(
        ReminderPlanner.inactivityFireAt(
          now: now,
          lastWorkoutAt: DateTime(2026, 11, 1),
        ),
        DateTime(2026, 12, 2, 18),
      );
      expect(
        ReminderPlanner.inactivityFireAt(
          now: DateTime(2026, 12, 2, 19),
          lastWorkoutAt: DateTime(2026, 11, 1),
        ),
        DateTime(2026, 12, 3, 18),
      );
    });
  });

  group('settings storage', () {
    test('encode/decode round trip', () {
      const settings = ReminderSettings(
        workoutEnabled: true,
        workoutDays: {2, 4},
        workoutTime: ReminderTime(7, 15),
        waterEnabled: true,
        waterEveryHours: 3,
        weighInEnabled: true,
        weighInDay: DateTime.sunday,
        inactivityEnabled: true,
      );
      final decoded = ReminderSettings.decode(settings.encode());
      expect(decoded.workoutEnabled, isTrue);
      expect(decoded.workoutDays, {2, 4});
      expect(decoded.workoutTime, const ReminderTime(7, 15));
      expect(decoded.waterEveryHours, 3);
      expect(decoded.weighInDay, DateTime.sunday);
      expect(decoded.inactivityEnabled, isTrue);
      expect(decoded.mealsEnabled, isFalse);
    });

    test('malformed input falls back to defaults (all off)', () {
      for (final raw in [
        null,
        '',
        'not json',
        '[]',
        '{"water":{"every":99}}',
      ]) {
        final d = ReminderSettings.decode(raw);
        expect(d.anyEnabled, isFalse);
        expect(d.waterEveryHours, 2);
      }
    });
  });
}
