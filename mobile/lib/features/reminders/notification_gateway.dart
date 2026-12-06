import 'dart:io' show Platform;

import 'package:flutter/foundation.dart';
import 'package:flutter/services.dart';
import 'package:flutter_local_notifications/flutter_local_notifications.dart';
import 'package:timezone/data/latest_all.dart' as tzdata;
import 'package:timezone/timezone.dart' as tz;
import 'package:url_launcher/url_launcher.dart';

import 'reminder_planner.dart';

/// A notification ready to schedule: when, what it says, where a tap goes.
class ScheduledNotification {
  const ScheduledNotification({
    required this.id,
    required this.kind,
    required this.fireAt,
    required this.title,
    required this.body,
    required this.channelName,
  });

  final int id;
  final ReminderKind kind;
  final DateTime fireAt;
  final String title;
  final String body;
  final String channelName;
}

/// Platform boundary for local notifications, so the reminder logic is
/// testable without the plugin.
abstract class NotificationGateway {
  /// Sets up the plugin and the local timezone. [onTap] gets the route key of
  /// a tapped notification (also for the tap that launched the app).
  Future<void> init({
    required String? timezoneId,
    required void Function(String route) onTap,
  });

  /// Asks for permission (Android 13+ / iOS). True when granted.
  Future<bool> requestPermission();

  /// Whether notifications are currently allowed for the app.
  Future<bool> enabled();

  /// Replaces every pending reminder with [notifications].
  Future<void> replaceAll(List<ScheduledNotification> notifications);

  Future<void> cancelAll();

  /// Opens the system notification settings for this app.
  Future<void> openSystemSettings();
}

/// [NotificationGateway] backed by `flutter_local_notifications`.
///
/// Android: one channel per [ReminderKind], inexact scheduling
/// (`inexactAllowWhileIdle`, no exact-alarm permission); the plugin's boot
/// receiver re-arms reminders after a reboot or an app update. iOS: alert,
/// badge and sound are requested when the user turns on the first reminder.
class LocalNotificationGateway implements NotificationGateway {
  LocalNotificationGateway([FlutterLocalNotificationsPlugin? plugin])
    : _plugin = plugin ?? FlutterLocalNotificationsPlugin();

  final FlutterLocalNotificationsPlugin _plugin;
  static const _settingsChannel = MethodChannel('omr/system_settings');
  bool _ready = false;

  static const _icon = 'ic_stat_omr';

  @override
  Future<void> init({
    required String? timezoneId,
    required void Function(String route) onTap,
  }) async {
    tzdata.initializeTimeZones();
    try {
      tz.setLocalLocation(tz.getLocation(timezoneId ?? 'UTC'));
    } catch (_) {
      tz.setLocalLocation(tz.UTC);
    }
    if (_ready) return;
    await _plugin.initialize(
      settings: const InitializationSettings(
        android: AndroidInitializationSettings(_icon),
        // Permissions are requested later, when the first reminder is enabled.
        iOS: DarwinInitializationSettings(
          requestAlertPermission: false,
          requestBadgePermission: false,
          requestSoundPermission: false,
        ),
      ),
      onDidReceiveNotificationResponse: (response) {
        final route = response.payload;
        if (route != null && route.isNotEmpty) onTap(route);
      },
    );
    _ready = true;
    final launch = await _plugin.getNotificationAppLaunchDetails();
    final route = launch?.notificationResponse?.payload;
    if ((launch?.didNotificationLaunchApp ?? false) &&
        route != null &&
        route.isNotEmpty) {
      onTap(route);
    }
  }

  AndroidFlutterLocalNotificationsPlugin? get _android => _plugin
      .resolvePlatformSpecificImplementation<
        AndroidFlutterLocalNotificationsPlugin
      >();

  IOSFlutterLocalNotificationsPlugin? get _ios => _plugin
      .resolvePlatformSpecificImplementation<
        IOSFlutterLocalNotificationsPlugin
      >();

  @override
  Future<bool> requestPermission() async {
    if (kIsWeb) return false;
    if (Platform.isAndroid) {
      return await _android?.requestNotificationsPermission() ?? false;
    }
    if (Platform.isIOS) {
      return await _ios?.requestPermissions(
            alert: true,
            badge: true,
            sound: true,
          ) ??
          false;
    }
    return false;
  }

  @override
  Future<bool> enabled() async {
    if (kIsWeb) return false;
    if (Platform.isAndroid) {
      return await _android?.areNotificationsEnabled() ?? false;
    }
    if (Platform.isIOS) {
      final options = await _ios?.checkPermissions();
      return options?.isEnabled ?? false;
    }
    return false;
  }

  @override
  Future<void> replaceAll(List<ScheduledNotification> notifications) async {
    await _plugin.cancelAll();
    for (final n in notifications) {
      final channelId = 'omr_${n.kind.name}';
      await _plugin.zonedSchedule(
        id: n.id,
        scheduledDate: tz.TZDateTime.from(n.fireAt, tz.local),
        title: n.title,
        body: n.body,
        payload: n.kind.route,
        androidScheduleMode: AndroidScheduleMode.inexactAllowWhileIdle,
        notificationDetails: NotificationDetails(
          android: AndroidNotificationDetails(
            channelId,
            n.channelName,
            icon: _icon,
            importance: Importance.defaultImportance,
            priority: Priority.defaultPriority,
            // Generic text only, but still hidden on a locked screen.
            visibility: NotificationVisibility.private,
            category: AndroidNotificationCategory.reminder,
          ),
          iOS: const DarwinNotificationDetails(),
        ),
      );
    }
  }

  @override
  Future<void> cancelAll() => _plugin.cancelAll();

  @override
  Future<void> openSystemSettings() async {
    if (kIsWeb) return;
    if (Platform.isAndroid) {
      try {
        await _settingsChannel.invokeMethod<bool>('openNotificationSettings');
      } on PlatformException {
        // Nothing else to try on Android.
      }
      return;
    }
    if (Platform.isIOS) {
      await launchUrl(Uri.parse('app-settings:'));
    }
  }
}
