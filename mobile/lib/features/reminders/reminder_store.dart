import 'package:shared_preferences/shared_preferences.dart';

import 'reminder_settings.dart';

/// Device-local persistence for reminders: the settings and the last workout
/// time the inactivity nudge counts from.
abstract class ReminderStore {
  Future<ReminderSettings> read();
  Future<void> write(ReminderSettings settings);
  Future<DateTime?> lastWorkoutAt();
  Future<void> setLastWorkoutAt(DateTime at);

  /// Forgets everything (sign-out, account deletion).
  Future<void> clear();
}

class PrefsReminderStore implements ReminderStore {
  const PrefsReminderStore();

  static const _settingsKey = 'omr.reminders.settings.v1';
  static const _lastWorkoutKey = 'omr.reminders.lastWorkoutAt';

  @override
  Future<ReminderSettings> read() async {
    final prefs = await SharedPreferences.getInstance();
    return ReminderSettings.decode(prefs.getString(_settingsKey));
  }

  @override
  Future<void> write(ReminderSettings settings) async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(_settingsKey, settings.encode());
  }

  @override
  Future<DateTime?> lastWorkoutAt() async {
    final prefs = await SharedPreferences.getInstance();
    final raw = prefs.getString(_lastWorkoutKey);
    return raw == null ? null : DateTime.tryParse(raw);
  }

  @override
  Future<void> setLastWorkoutAt(DateTime at) async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(_lastWorkoutKey, at.toUtc().toIso8601String());
  }

  @override
  Future<void> clear() async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.remove(_settingsKey);
    await prefs.remove(_lastWorkoutKey);
  }
}

/// In-memory store for tests.
class MemoryReminderStore implements ReminderStore {
  ReminderSettings settings = const ReminderSettings();
  DateTime? lastWorkout;

  @override
  Future<ReminderSettings> read() async => settings;

  @override
  Future<void> write(ReminderSettings value) async => settings = value;

  @override
  Future<DateTime?> lastWorkoutAt() async => lastWorkout;

  @override
  Future<void> setLastWorkoutAt(DateTime at) async => lastWorkout = at;

  @override
  Future<void> clear() async {
    settings = const ReminderSettings();
    lastWorkout = null;
  }
}
