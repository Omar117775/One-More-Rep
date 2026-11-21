import 'dart:convert';

import 'package:shared_preferences/shared_preferences.dart';

/// One unsent set row, kept as the raw field text the user typed.
class DraftRow {
  const DraftRow({
    required this.reps,
    required this.weight,
    required this.duration,
    required this.distance,
    required this.completed,
  });

  final String reps;
  final String weight;
  final String duration;
  final String distance;
  final bool completed;

  Map<String, dynamic> toJson() => {
    'reps': reps,
    'weight': weight,
    'duration': duration,
    'distance': distance,
    'done': completed,
  };

  factory DraftRow.fromJson(Map<dynamic, dynamic> json) => DraftRow(
    reps: json['reps']?.toString() ?? '',
    weight: json['weight']?.toString() ?? '',
    duration: json['duration']?.toString() ?? '',
    distance: json['distance']?.toString() ?? '',
    completed: json['done'] != false,
  );
}

/// Unsent workout: notes plus rows per exercise (keyed by exercise id text).
class SessionDraft {
  const SessionDraft({
    required this.notes,
    required this.exercises,
    this.clientSessionId,
    this.startedAt,
  });

  final String notes;
  final Map<String, List<DraftRow>> exercises;

  /// Idempotency key of a new session; stays the same across retries and
  /// draft restores. Null when editing an existing session.
  final String? clientSessionId;

  /// When the workout was started (screen opened), so a restored draft keeps
  /// its real start time. Optional: older v1 drafts have none.
  final DateTime? startedAt;

  String encode() => jsonEncode({
    'v': 1,
    'client_session_id': ?clientSessionId,
    'started_at': ?startedAt?.toUtc().toIso8601String(),
    'notes': notes,
    'exercises': {
      for (final e in exercises.entries)
        e.key: [for (final r in e.value) r.toJson()],
    },
  });

  static SessionDraft? decode(String? raw) {
    if (raw == null) return null;
    try {
      final json = jsonDecode(raw);
      if (json is! Map || json['v'] != 1 || json['exercises'] is! Map) {
        return null;
      }
      return SessionDraft(
        notes: json['notes']?.toString() ?? '',
        clientSessionId: json['client_session_id']?.toString(),
        startedAt: DateTime.tryParse(json['started_at']?.toString() ?? ''),
        exercises: {
          for (final e in (json['exercises'] as Map).entries)
            e.key.toString(): [
              for (final r in (e.value as List))
                if (r is Map) DraftRow.fromJson(r),
            ],
        },
      );
    } catch (_) {
      return null;
    }
  }
}

/// Persists the unsent workout draft locally (SharedPreferences) so entered
/// sets survive a failed save, an app kill or an expired sign-in. Keyed per
/// user and assignment/day (or session when editing); cleared on successful
/// submit. Storage failures never break the caller.
abstract class SessionDraftStore {
  Future<SessionDraft?> read(String key);
  Future<void> write(String key, SessionDraft draft);
  Future<void> clear(String key);

  /// Removes every draft of [userId] (explicit sign-out only; a 401 or an
  /// expired session keeps drafts so the work survives re-sign-in).
  Future<void> clearForUser(Object? userId);
}

const _prefix = 'omr_session_draft_';

String _userPrefix(Object? userId) => '$_prefix${userId}_';

/// Draft key for a new session of [dayKey] in [assignmentId] or an edit of an
/// existing session. [userId] keeps accounts on one device apart.
String sessionDraftKey({
  required Object? userId,
  Object? assignmentId,
  Object? dayKey,
  Object? sessionId,
}) => sessionId != null
    ? '$_prefix${userId}_edit_$sessionId'
    : '$_prefix${userId}_${assignmentId}_$dayKey';

class PrefsSessionDraftStore implements SessionDraftStore {
  @override
  Future<SessionDraft?> read(String key) async {
    try {
      final prefs = await SharedPreferences.getInstance();
      return SessionDraft.decode(prefs.getString(key));
    } catch (_) {
      return null;
    }
  }

  @override
  Future<void> write(String key, SessionDraft draft) async {
    try {
      final prefs = await SharedPreferences.getInstance();
      await prefs.setString(key, draft.encode());
    } catch (_) {}
  }

  @override
  Future<void> clear(String key) async {
    try {
      final prefs = await SharedPreferences.getInstance();
      await prefs.remove(key);
    } catch (_) {}
  }

  @override
  Future<void> clearForUser(Object? userId) async {
    try {
      final prefs = await SharedPreferences.getInstance();
      final prefix = _userPrefix(userId);
      for (final key in prefs.getKeys().toList()) {
        if (key.startsWith(prefix)) await prefs.remove(key);
      }
    } catch (_) {}
  }
}

/// In-memory store for tests and previews.
class MemorySessionDraftStore implements SessionDraftStore {
  final Map<String, SessionDraft> drafts = {};

  @override
  Future<SessionDraft?> read(String key) async => drafts[key];

  @override
  Future<void> write(String key, SessionDraft draft) async =>
      drafts[key] = draft;

  @override
  Future<void> clear(String key) async => drafts.remove(key);

  @override
  Future<void> clearForUser(Object? userId) async =>
      drafts.removeWhere((key, _) => key.startsWith(_userPrefix(userId)));
}
