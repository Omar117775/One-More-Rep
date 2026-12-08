import 'reminder_settings.dart';

/// Kind of a planned reminder: picks the Android channel, the text and the
/// screen a tap opens.
enum ReminderKind {
  workout('workout'),
  meal('food_log'),
  water('food_log'),
  weighIn('measurements'),
  subscriptionEnding('plans'),
  inactivity('workout');

  const ReminderKind(this.route);

  /// Deep-link route key carried in the notification payload.
  final String route;

  /// One-off reminders are kept even when recurring ones fill the cap.
  bool get isOneOff =>
      this == ReminderKind.subscriptionEnding ||
      this == ReminderKind.inactivity;
}

/// One notification to schedule at a local wall-clock time.
class PlannedReminder {
  const PlannedReminder({
    required this.id,
    required this.kind,
    required this.fireAt,
    this.meal,
    this.daysLeft,
    this.mealName,
    this.waterRemainingMl,
  });

  /// Stable per (kind, slot, occurrence) within one plan.
  final int id;
  final ReminderKind kind;

  /// Local time (the device timezone at planning time).
  final DateTime fireAt;
  final MealSlot? meal;

  /// For [ReminderKind.subscriptionEnding]: 3 or 1.
  final int? daysLeft;

  /// Meal reminder from the active plan: the plan meal name.
  final String? mealName;

  /// Water reminder of today: millilitres left to the goal (server value).
  final int? waterRemainingMl;

  @override
  String toString() => 'PlannedReminder($kind, $fireAt)';
}

/// One meal of the active nutrition plan, as far as reminders care.
class PlanMealReminder {
  const PlanMealReminder({
    required this.id,
    required this.name,
    required this.time,
    this.done = false,
  });

  final int id;
  final String name;
  final ReminderTime time;

  /// Eaten or skipped: no reminder is needed.
  final bool done;
}

/// What the backend knows about one day, for reminders: the plan meals and the
/// water left. Only valid for [day]; the planner ignores it on any other day.
class NutritionDayReminders {
  const NutritionDayReminders({
    required this.day,
    this.meals = const [],
    this.waterRemainingMl,
    this.waterReached = false,
  });

  final DateTime day;
  final List<PlanMealReminder> meals;
  final int? waterRemainingMl;
  final bool waterReached;
}

/// Pure planning of local reminders: what fires when over the next
/// [horizonDays], newest settings and events in, sorted list out.
///
/// iOS keeps at most 64 pending notifications per app, so [plan] returns at
/// most [maxPending]: every one-off reminder (subscription ending, inactivity)
/// that is due, then the nearest recurring ones. The app re-plans on every
/// open, after a reminder setting changes and after the events in
/// [ReminderScheduler], which tops the queue back up.
class ReminderPlanner {
  const ReminderPlanner({this.horizonDays = 7, this.maxPending = 64});

  final int horizonDays;
  final int maxPending;

  /// Hour the subscription and inactivity reminders fire at.
  static const oneOffHour = 18;
  static const inactivityDays = 3;

  List<PlannedReminder> plan({
    required ReminderSettings settings,
    required DateTime now,
    DateTime? subscriptionEndsAt,
    DateTime? lastWorkoutAt,
    NutritionDayReminders? nutritionDay,
  }) {
    final recurring = <PlannedReminder>[];
    final oneOff = <PlannedReminder>[];
    final today = DateTime(now.year, now.month, now.day);
    final dayInfo =
        nutritionDay != null &&
            DateTime(
                  nutritionDay.day.year,
                  nutritionDay.day.month,
                  nutritionDay.day.day,
                ) ==
                today
        ? nutritionDay
        : null;

    for (var offset = 0; offset < horizonDays; offset++) {
      final day = DateTime(today.year, today.month, today.day + offset);

      if (settings.workoutEnabled &&
          settings.workoutDays.contains(day.weekday)) {
        _add(
          recurring,
          now,
          ReminderKind.workout,
          _at(day, settings.workoutTime),
          offset,
        );
      }
      if (settings.mealsOn &&
          offset == 0 &&
          dayInfo != null &&
          dayInfo.meals.isNotEmpty) {
        // Today follows the active plan; a meal already eaten or skipped has
        // no reminder. Later days use the settings slots below.
        for (final meal in dayInfo.meals) {
          if (meal.done) continue;
          _add(
            recurring,
            now,
            ReminderKind.meal,
            _at(day, meal.time),
            5000 + meal.id % 4000,
            mealName: meal.name,
          );
        }
      } else if (settings.mealsOn) {
        for (final slot in MealSlot.values) {
          final time = settings.mealTimes[slot];
          if (time == null) continue;
          _add(
            recurring,
            now,
            ReminderKind.meal,
            _at(day, time),
            offset * 3 + slot.index,
            meal: slot,
          );
        }
      }
      if (settings.waterEnabled) {
        final times = waterTimes(settings);
        final todayInfo = offset == 0 ? dayInfo : null;
        for (var i = 0; i < times.length; i++) {
          // Today's goal is reached: nothing left to remind about.
          if (todayInfo != null && todayInfo.waterReached) continue;
          _add(
            recurring,
            now,
            ReminderKind.water,
            _at(day, times[i]),
            offset * 24 + i,
            waterRemainingMl: todayInfo?.waterRemainingMl,
          );
        }
      }
      if (settings.weighInEnabled && day.weekday == settings.weighInDay) {
        _add(
          recurring,
          now,
          ReminderKind.weighIn,
          _at(day, settings.weighInTime),
          offset,
        );
      }
    }

    if (settings.subscriptionEnabled && subscriptionEndsAt != null) {
      final endsLocal = subscriptionEndsAt.toLocal();
      final endDay = DateTime(endsLocal.year, endsLocal.month, endsLocal.day);
      for (final daysLeft in const [3, 1]) {
        final fireAt = DateTime(
          endDay.year,
          endDay.month,
          endDay.day - daysLeft,
          oneOffHour,
        );
        if (fireAt.isAfter(now) && fireAt.isBefore(endsLocal)) {
          oneOff.add(
            PlannedReminder(
              id: _id(ReminderKind.subscriptionEnding, daysLeft),
              kind: ReminderKind.subscriptionEnding,
              fireAt: fireAt,
              daysLeft: daysLeft,
            ),
          );
        }
      }
    }

    if (settings.inactivityEnabled) {
      final fireAt = inactivityFireAt(now: now, lastWorkoutAt: lastWorkoutAt);
      oneOff.add(
        PlannedReminder(
          id: _id(ReminderKind.inactivity, 0),
          kind: ReminderKind.inactivity,
          fireAt: fireAt,
        ),
      );
    }

    oneOff.sort((a, b) => a.fireAt.compareTo(b.fireAt));
    recurring.sort((a, b) => a.fireAt.compareTo(b.fireAt));
    final kept = [
      ...oneOff.take(maxPending),
      ...recurring.take(maxPending - oneOff.length.clamp(0, maxPending)),
    ]..sort((a, b) => a.fireAt.compareTo(b.fireAt));
    return kept;
  }

  /// Times of day for water reminders: every N hours from the window start,
  /// up to and including the window end. An end before the start (or equal)
  /// yields only the start time.
  static List<ReminderTime> waterTimes(ReminderSettings settings) {
    final start = settings.waterStart.minutesOfDay;
    final end = settings.waterEnd.minutesOfDay;
    final step = settings.waterEveryHours.clamp(1, 6) * 60;
    final times = <ReminderTime>[];
    for (var m = start; m <= end || times.isEmpty; m += step) {
      if (m >= 24 * 60) break;
      times.add(ReminderTime(m ~/ 60, m % 60));
      if (end <= start) break;
    }
    return times;
  }

  /// [inactivityDays] after the last workout at [oneOffHour]; if that moment is
  /// already past (no workout for longer), the next [oneOffHour] after [now].
  static DateTime inactivityFireAt({
    required DateTime now,
    DateTime? lastWorkoutAt,
  }) {
    final base = (lastWorkoutAt ?? now).toLocal();
    final candidate = DateTime(
      base.year,
      base.month,
      base.day + inactivityDays,
      oneOffHour,
    );
    if (candidate.isAfter(now)) return candidate;
    final todayAt = DateTime(now.year, now.month, now.day, oneOffHour);
    return todayAt.isAfter(now)
        ? todayAt
        : DateTime(now.year, now.month, now.day + 1, oneOffHour);
  }

  static DateTime _at(DateTime day, ReminderTime time) =>
      DateTime(day.year, day.month, day.day, time.hour, time.minute);

  static int _id(ReminderKind kind, int occurrence) =>
      (kind.index + 1) * 10000 + occurrence;

  static void _add(
    List<PlannedReminder> out,
    DateTime now,
    ReminderKind kind,
    DateTime fireAt,
    int occurrence, {
    MealSlot? meal,
    String? mealName,
    int? waterRemainingMl,
  }) {
    if (!fireAt.isAfter(now)) return;
    out.add(
      PlannedReminder(
        id: _id(kind, occurrence),
        kind: kind,
        fireAt: fireAt,
        meal: meal,
        mealName: mealName,
        waterRemainingMl: waterRemainingMl,
      ),
    );
  }
}
