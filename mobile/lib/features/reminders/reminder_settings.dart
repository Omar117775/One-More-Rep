import 'dart:convert';

/// Wall-clock time of day (no date, no timezone).
class ReminderTime {
  const ReminderTime(this.hour, this.minute)
    : assert(hour >= 0 && hour < 24),
      assert(minute >= 0 && minute < 60);

  final int hour;
  final int minute;

  int get minutesOfDay => hour * 60 + minute;

  Map<String, dynamic> toJson() => {'h': hour, 'm': minute};

  static ReminderTime fromJson(Object? json, ReminderTime fallback) {
    if (json is! Map) return fallback;
    final h = json['h'];
    final m = json['m'];
    if (h is! int || m is! int || h < 0 || h > 23 || m < 0 || m > 59) {
      return fallback;
    }
    return ReminderTime(h, m);
  }

  @override
  bool operator ==(Object other) =>
      other is ReminderTime && other.hour == hour && other.minute == minute;

  @override
  int get hashCode => Object.hash(hour, minute);
}

/// One meal slot of the meal-logging reminder.
enum MealSlot { breakfast, lunch, dinner }

/// All local reminder preferences. Stored on the device only (no backend).
/// Every reminder is off by default; turning the first one on is when the app
/// asks for notification permission.
class ReminderSettings {
  const ReminderSettings({
    this.workoutEnabled = false,
    this.workoutDays = const {1, 3, 5},
    this.workoutTime = const ReminderTime(18, 0),
    this.mealsEnabled = false,
    this.mealsExplicit = false,
    this.mealsPlan = false,
    this.mealTimes = const {
      MealSlot.breakfast: ReminderTime(9, 0),
      MealSlot.lunch: ReminderTime(14, 0),
      MealSlot.dinner: ReminderTime(20, 0),
    },
    this.waterEnabled = false,
    this.waterEveryHours = 2,
    this.waterStart = const ReminderTime(9, 0),
    this.waterEnd = const ReminderTime(22, 0),
    this.weighInEnabled = false,
    this.weighInDay = DateTime.friday,
    this.weighInTime = const ReminderTime(8, 0),
    this.subscriptionEnabled = false,
    this.inactivityEnabled = false,
  });

  final bool workoutEnabled;

  /// ISO weekdays, [DateTime.monday] (1) … [DateTime.sunday] (7).
  final Set<int> workoutDays;
  final ReminderTime workoutTime;

  /// The stored toggle; only meaningful once [mealsExplicit]. Read
  /// [mealsOn] for what is actually active.
  final bool mealsEnabled;

  /// The trainee has set the meal toggle themselves; their choice wins forever.
  final bool mealsExplicit;

  /// Last known: the trainee has an active nutrition plan with meals.
  final bool mealsPlan;

  /// Meal reminders are on by default while there is an active plan, until the
  /// trainee sets the toggle explicitly.
  bool get mealsOn => mealsExplicit ? mealsEnabled : mealsPlan;

  final Map<MealSlot, ReminderTime> mealTimes;

  final bool waterEnabled;

  /// Hours between water reminders, 1–6.
  final int waterEveryHours;
  final ReminderTime waterStart;
  final ReminderTime waterEnd;

  final bool weighInEnabled;
  final int weighInDay;
  final ReminderTime weighInTime;

  /// 3 days and 1 day before the subscription end date.
  final bool subscriptionEnabled;

  /// "No workout in 3 days", moved forward every time a workout is logged.
  final bool inactivityEnabled;

  bool get anyEnabled =>
      workoutEnabled ||
      mealsOn ||
      waterEnabled ||
      weighInEnabled ||
      subscriptionEnabled ||
      inactivityEnabled;

  ReminderSettings copyWith({
    bool? workoutEnabled,
    Set<int>? workoutDays,
    ReminderTime? workoutTime,
    bool? mealsEnabled,
    bool? mealsPlan,
    Map<MealSlot, ReminderTime>? mealTimes,
    bool? waterEnabled,
    int? waterEveryHours,
    ReminderTime? waterStart,
    ReminderTime? waterEnd,
    bool? weighInEnabled,
    int? weighInDay,
    ReminderTime? weighInTime,
    bool? subscriptionEnabled,
    bool? inactivityEnabled,
  }) => ReminderSettings(
    workoutEnabled: workoutEnabled ?? this.workoutEnabled,
    workoutDays: workoutDays ?? this.workoutDays,
    workoutTime: workoutTime ?? this.workoutTime,
    // Setting the toggle is an explicit choice.
    mealsEnabled: mealsEnabled ?? this.mealsEnabled,
    mealsExplicit: mealsEnabled != null || mealsExplicit,
    mealsPlan: mealsPlan ?? this.mealsPlan,
    mealTimes: mealTimes ?? this.mealTimes,
    waterEnabled: waterEnabled ?? this.waterEnabled,
    waterEveryHours: waterEveryHours ?? this.waterEveryHours,
    waterStart: waterStart ?? this.waterStart,
    waterEnd: waterEnd ?? this.waterEnd,
    weighInEnabled: weighInEnabled ?? this.weighInEnabled,
    weighInDay: weighInDay ?? this.weighInDay,
    weighInTime: weighInTime ?? this.weighInTime,
    subscriptionEnabled: subscriptionEnabled ?? this.subscriptionEnabled,
    inactivityEnabled: inactivityEnabled ?? this.inactivityEnabled,
  );

  String encode() => jsonEncode({
    'v': 1,
    'workout': {
      'on': workoutEnabled,
      'days': (workoutDays.toList()..sort()),
      'time': workoutTime.toJson(),
    },
    'meals': {
      'on': mealsEnabled,
      'explicit': mealsExplicit,
      'plan': mealsPlan,
      for (final slot in MealSlot.values) slot.name: mealTimes[slot]?.toJson(),
    },
    'water': {
      'on': waterEnabled,
      'every': waterEveryHours,
      'start': waterStart.toJson(),
      'end': waterEnd.toJson(),
    },
    'weighIn': {
      'on': weighInEnabled,
      'day': weighInDay,
      'time': weighInTime.toJson(),
    },
    'subscription': {'on': subscriptionEnabled},
    'inactivity': {'on': inactivityEnabled},
  });

  /// Tolerant decode: unknown or malformed values fall back to the defaults.
  static ReminderSettings decode(String? raw) {
    const d = ReminderSettings();
    if (raw == null || raw.isEmpty) return d;
    Object? json;
    try {
      json = jsonDecode(raw);
    } on FormatException {
      return d;
    }
    if (json is! Map) return d;
    Map<dynamic, dynamic> section(String key) =>
        json is Map && json[key] is Map ? json[key] as Map : const {};
    bool on(Map<dynamic, dynamic> s) => s['on'] == true;

    final workout = section('workout');
    final days = (workout['days'] is List ? workout['days'] as List : const [])
        .whereType<int>()
        .where((day) => day >= 1 && day <= 7)
        .toSet();
    final meals = section('meals');
    final water = section('water');
    final every = water['every'];
    final weighIn = section('weighIn');
    final weighDay = weighIn['day'];

    return ReminderSettings(
      workoutEnabled: on(workout),
      workoutDays: days.isEmpty ? d.workoutDays : days,
      workoutTime: ReminderTime.fromJson(workout['time'], d.workoutTime),
      mealsEnabled: on(meals),
      // Settings saved before the default existed with the toggle on were an
      // explicit choice; an old "off" was only the default, so it is unset.
      mealsExplicit: meals['explicit'] == true || on(meals),
      mealsPlan: meals['plan'] == true,
      mealTimes: {
        for (final slot in MealSlot.values)
          slot: ReminderTime.fromJson(meals[slot.name], d.mealTimes[slot]!),
      },
      waterEnabled: on(water),
      waterEveryHours: every is int && every >= 1 && every <= 6
          ? every
          : d.waterEveryHours,
      waterStart: ReminderTime.fromJson(water['start'], d.waterStart),
      waterEnd: ReminderTime.fromJson(water['end'], d.waterEnd),
      weighInEnabled: on(weighIn),
      weighInDay: weighDay is int && weighDay >= 1 && weighDay <= 7
          ? weighDay
          : d.weighInDay,
      weighInTime: ReminderTime.fromJson(weighIn['time'], d.weighInTime),
      subscriptionEnabled: on(section('subscription')),
      inactivityEnabled: on(section('inactivity')),
    );
  }
}
