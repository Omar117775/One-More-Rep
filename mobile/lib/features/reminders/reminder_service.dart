import 'dart:async';

import 'package:flutter/foundation.dart';

import '../../core/device_timezone.dart';
import '../../localization/app_strings.dart';
import '../../localization/reminder_strings.dart';
import 'notification_gateway.dart';
import 'reminder_planner.dart';
import 'reminder_settings.dart';
import 'reminder_store.dart';

/// Result of changing a reminder setting.
enum ReminderUpdate { saved, permissionDenied }

/// Owns local reminders: settings, permission, and (re)scheduling.
///
/// Everything is re-planned from scratch on: app start and resume (tops the
/// iOS 64-slot queue back up, and picks up a timezone change or an app
/// update), a settings change, a language change (texts follow the app
/// locale), a new subscription end date, and a logged workout (inactivity
/// nudge). Sign-out and account deletion cancel everything and forget the
/// settings. After a reboot the plugin's Android boot receiver re-arms what
/// was scheduled.
class ReminderService extends ChangeNotifier {
  ReminderService({
    required this.gateway,
    required this.store,
    this.timezone = const PlatformDeviceTimezoneProvider(),
    this.planner = const ReminderPlanner(),
    DateTime Function()? clock,
  }) : _clock = clock ?? DateTime.now;

  final NotificationGateway gateway;
  final ReminderStore store;
  final DeviceTimezoneProvider timezone;
  final ReminderPlanner planner;
  final DateTime Function() _clock;

  ReminderSettings _settings = const ReminderSettings();
  ReminderSettings get settings => _settings;

  /// True once the OS reported notifications as blocked for this app while a
  /// reminder is on; the settings screen then offers "Open settings".
  bool permissionBlocked = false;

  /// Reads the current subscription end date (set by the app controller).
  /// Called only while the subscription reminder is on, once per app start
  /// and again after every resume (a purchase or renewal moves it).
  Future<DateTime?> Function()? loadSubscriptionEnd;
  bool _subscriptionLoaded = false;

  AppStrings _strings = AppStrings.fallback;
  DateTime? _subscriptionEndsAt;
  String? _timezoneId;
  bool _initialized = false;
  Future<void>? _initFuture;

  /// Route keys of tapped notifications, for the shell to navigate.
  final StreamController<String> _taps = StreamController.broadcast();
  Stream<String> get taps => _taps.stream;

  /// Last tapped route not yet handled (a tap can arrive before the shell).
  String? pendingRoute;

  Future<void> init(AppStrings strings) {
    _strings = strings;
    return _initFuture ??= _init();
  }

  Future<void> _init() async {
    try {
      _settings = await store.read();
      _timezoneId = await timezone.localTimezone();
      await gateway.init(timezoneId: _timezoneId, onTap: _onTap);
      _initialized = true;
    } catch (error) {
      // No plugin (tests, unsupported platform): reminders stay off.
      debugPrint('Reminders unavailable: ${error.runtimeType}');
    }
    notifyListeners();
    await reschedule();
  }

  void _onTap(String route) {
    pendingRoute = route;
    _taps.add(route);
  }

  /// Consumes [pendingRoute].
  String? takePendingRoute() {
    final route = pendingRoute;
    pendingRoute = null;
    return route;
  }

  /// Saves [next]; turning on the first reminder asks for permission.
  Future<ReminderUpdate> update(ReminderSettings next) async {
    final enabling = next.anyEnabled && !_settings.anyEnabled;
    if (enabling && _initialized) {
      final granted = await gateway.requestPermission();
      if (!granted) {
        permissionBlocked = true;
        notifyListeners();
        return ReminderUpdate.permissionDenied;
      }
    }
    _settings = next;
    await store.write(next);
    if (next.anyEnabled && _initialized) {
      permissionBlocked = !await gateway.enabled();
    }
    notifyListeners();
    await reschedule();
    return permissionBlocked
        ? ReminderUpdate.permissionDenied
        : ReminderUpdate.saved;
  }

  Future<void> openSystemSettings() => gateway.openSystemSettings();

  /// The app came back to the foreground: re-check permission and timezone,
  /// and top the queue up.
  Future<void> onResumed() async {
    if (!_initialized) return;
    _subscriptionLoaded = false;
    final tzNow = await timezone.localTimezone();
    if (tzNow != _timezoneId) {
      _timezoneId = tzNow;
      await gateway.init(timezoneId: tzNow, onTap: _onTap);
    }
    if (_settings.anyEnabled) {
      final blocked = !await gateway.enabled();
      if (blocked != permissionBlocked) {
        permissionBlocked = blocked;
        notifyListeners();
      }
    }
    await reschedule();
  }

  Future<void> onLocaleChanged(AppStrings strings) async {
    if (strings.localeName == _strings.localeName) return;
    _strings = strings;
    await reschedule();
  }

  Future<void> onSubscriptionEndsAt(DateTime? endsAt) async {
    if (endsAt == _subscriptionEndsAt) return;
    _subscriptionEndsAt = endsAt;
    await reschedule();
  }

  Future<void> onWorkoutLogged([DateTime? at]) async {
    await store.setLastWorkoutAt(at ?? _clock());
    if (_settings.inactivityEnabled) await reschedule();
  }

  /// Sign-out / account deletion: nothing keeps firing for this account.
  Future<void> onSignedOut() async {
    _settings = const ReminderSettings();
    _subscriptionEndsAt = null;
    _subscriptionLoaded = false;
    permissionBlocked = false;
    // Never let reminders block a sign-out.
    try {
      await store.clear();
      if (_initialized) await gateway.cancelAll();
    } catch (error) {
      debugPrint('Reminder cleanup failed: ${error.runtimeType}');
    }
    notifyListeners();
  }

  /// Re-plans and replaces every pending reminder.
  Future<void> reschedule() async {
    if (!_initialized) return;
    if (!_settings.anyEnabled) {
      await gateway.cancelAll();
      return;
    }
    if (_settings.subscriptionEnabled && !_subscriptionLoaded) {
      _subscriptionLoaded = true;
      try {
        _subscriptionEndsAt = await loadSubscriptionEnd?.call();
      } catch (_) {
        // Offline or no access: keep the last known end date.
      }
    }
    final planned = planner.plan(
      settings: _settings,
      now: _clock(),
      subscriptionEndsAt: _subscriptionEndsAt,
      lastWorkoutAt: await store.lastWorkoutAt(),
    );
    try {
      await gateway.replaceAll([for (final p in planned) _render(p)]);
    } catch (error) {
      debugPrint('Reminder scheduling failed: ${error.runtimeType}');
    }
  }

  ScheduledNotification _render(PlannedReminder p) {
    final s = _strings;
    final (title, body, channel) = switch (p.kind) {
      ReminderKind.workout => (
        s.remWorkoutTitle,
        s.remWorkoutBody,
        s.remChannelWorkout,
      ),
      ReminderKind.meal => (
        s.remMealTitle,
        s.remMealBody(switch (p.meal) {
          MealSlot.breakfast => s.remMealBreakfast,
          MealSlot.lunch => s.remMealLunch,
          _ => s.remMealDinner,
        }),
        s.remChannelMeals,
      ),
      ReminderKind.water => (
        s.remWaterTitle,
        s.remWaterBody,
        s.remChannelWater,
      ),
      ReminderKind.weighIn => (
        s.remWeighInTitle,
        s.remWeighInBody,
        s.remChannelWeighIn,
      ),
      ReminderKind.subscriptionEnding => (
        s.remSubscriptionTitle,
        s.remSubscriptionBody(p.daysLeft ?? 1),
        s.remChannelSubscription,
      ),
      ReminderKind.inactivity => (
        s.remInactivityTitle,
        s.remInactivityBody,
        s.remChannelInactivity,
      ),
    };
    return ScheduledNotification(
      id: p.id,
      kind: p.kind,
      fireAt: p.fireAt,
      title: title,
      body: body,
      channelName: channel,
    );
  }

  @override
  void dispose() {
    _taps.close();
    super.dispose();
  }
}
