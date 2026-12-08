import 'dart:async';
import 'dart:convert';

import '../uuid.dart';
import 'offline_store.dart';

/// Lifecycle of a queued write.
enum OutboxStatus {
  /// Waiting to be sent.
  pending,

  /// Rejected for a reason the user must resolve (subscription expired or
  /// feature missing); skipped until a manual retry or the next app start.
  blocked,

  /// Rejected for good (validation / conflict / too many attempts); kept for
  /// the user to retry or discard.
  failed,
}

/// What a queued write is, for display and de-duplication.
class OutboxKind {
  static const sessionCreate = 'session_create';
  static const sessionUpdate = 'session_update';
  static const mealStatus = 'meal_status';
  static const mealUndo = 'meal_undo';
  static const waterAdd = 'water_add';
  static const foodLogAdd = 'food_log_add';
}

/// One persisted write waiting for the network.
class OutboxItem {
  OutboxItem({
    required this.id,
    required this.userId,
    required this.method,
    required this.path,
    required this.body,
    required this.kind,
    required this.createdAt,
    this.attempts = 0,
    this.status = OutboxStatus.pending,
    this.lastError,
    this.lastCode,
    this.meta = const {},
  });

  final String id;
  final String userId;
  final String method;
  final String path;
  final Map<String, dynamic> body;
  final String kind;
  final DateTime createdAt;
  int attempts;
  OutboxStatus status;

  /// Server (or client) message of the last failure. Never a request body.
  String? lastError;

  /// Machine code of a blocked item (`subscription_expired`, ...).
  String? lastCode;

  /// Local display data (not sent): e.g. the pending session snapshot.
  final Map<String, dynamic> meta;

  /// Session create key, when [kind] is [OutboxKind.sessionCreate].
  String? get clientSessionId => kind == OutboxKind.sessionCreate
      ? body['client_session_id']?.toString()
      : null;

  /// Coalescing key (see [OutboxPolicy.coalesceKey]).
  String? get coalesceKey => OutboxPolicy.coalesceKey(method, path, body);

  bool get isProblem =>
      status == OutboxStatus.failed || status == OutboxStatus.blocked;

  Map<String, dynamic> toJson() => {
    'id': id,
    'user_id': userId,
    'method': method,
    'path': path,
    'body': body,
    'kind': kind,
    'created_at': createdAt.toUtc().toIso8601String(),
    'attempts': attempts,
    'status': status.name,
    'last_error': lastError,
    'last_code': lastCode,
    'meta': meta,
  };

  static OutboxItem? fromJson(dynamic raw) {
    try {
      if (raw is! Map) return null;
      final body = raw['body'];
      final created = DateTime.tryParse('${raw['created_at']}');
      if (body is! Map || created == null) return null;
      return OutboxItem(
        id: '${raw['id']}',
        userId: '${raw['user_id']}',
        method: '${raw['method']}',
        path: '${raw['path']}',
        body: Map<String, dynamic>.from(body),
        kind: '${raw['kind']}',
        createdAt: created,
        attempts: raw['attempts'] is int ? raw['attempts'] as int : 0,
        status: OutboxStatus.values.firstWhere(
          (s) => s.name == raw['status'],
          orElse: () => OutboxStatus.pending,
        ),
        lastError: raw['last_error']?.toString(),
        lastCode: raw['last_code']?.toString(),
        meta: raw['meta'] is Map
            ? Map<String, dynamic>.from(raw['meta'] as Map)
            : const {},
      );
    } catch (_) {
      return null;
    }
  }
}

/// Only these idempotent writes may ever be queued (phase 1a sessions, 1b
/// nutrition day tracker).
class OutboxPolicy {
  static final _sessionPatch = RegExp(r'^/trainee/sessions/[^/]+$');
  static final _mealStatus = RegExp(r'^/trainee/nutrition/meals/(\d+)/status$');

  static bool _hasText(Object? v) => v is String && v.trim().isNotEmpty;

  static bool isAllowed(String method, String path, Map<String, dynamic> body) {
    final verb = method.toUpperCase();
    if (verb == 'POST') {
      return switch (path) {
        '/trainee/sessions' => _hasText(body['client_session_id']),
        '/trainee/water' ||
        '/trainee/food-log' => _hasText(body['client_entry_id']),
        _ => false,
      };
    }
    if (verb == 'PATCH') return _sessionPatch.hasMatch(path);
    if (_mealStatus.hasMatch(path) && _hasText(body['date'])) {
      // PUT carries the status; DELETE (undo) carries only the date, sent as
      // a query parameter.
      return (verb == 'PUT' &&
              (body['status'] == 'eaten' || body['status'] == 'skipped')) ||
          verb == 'DELETE';
    }
    return false;
  }

  /// Items with the same key replace each other (the latest wins, keeping the
  /// queue position). Null = never coalesced.
  static String? coalesceKey(
    String method,
    String path,
    Map<String, dynamic> body,
  ) {
    final verb = method.toUpperCase();
    if (verb == 'PATCH') return 'patch:$path';
    if (_mealStatus.hasMatch(path)) return 'meal:$path:${body['date']}';
    if (verb == 'POST') {
      return switch (path) {
        '/trainee/sessions' => 'session:${body['client_session_id']}',
        '/trainee/water' => 'water:${body['client_entry_id']}',
        '/trainee/food-log' => 'food:${body['client_entry_id']}',
        _ => null,
      };
    }
    return null;
  }

  /// Key of the queued meal status of one meal and date.
  static String mealKey(int mealId, String date) =>
      'meal:/trainee/nutrition/meals/$mealId/status:$date';

  static String waterKey(String clientEntryId) => 'water:$clientEntryId';
}

/// Persisted FIFO of pending writes, one list per user. A user's items are
/// stored under that user's namespace only, so another account on the same
/// phone never sees or sends them.
class Outbox {
  Outbox(this.store, {DateTime Function()? clock})
    : _clock = clock ?? DateTime.now;

  final OfflineStore store;
  final DateTime Function() _clock;
  Future<void> _tail = Future.value();

  String _key(Object userId) => offlineKey(userId, 'outbox');

  Future<T> _locked<T>(Future<T> Function() action) {
    final result = _tail.then((_) => action());
    _tail = result.then<void>((_) {}, onError: (_) {});
    return result;
  }

  Future<List<OutboxItem>> _load(Object userId) async {
    try {
      final raw = await store.read(_key(userId));
      final json = raw == null ? null : jsonDecode(raw);
      if (json is! List) return [];
      return [
        for (final entry in json)
          if (OutboxItem.fromJson(entry) case final item?)
            if (item.userId == '$userId') item,
      ];
    } catch (_) {
      return [];
    }
  }

  Future<void> _save(Object userId, List<OutboxItem> items) async {
    if (items.isEmpty) {
      await store.remove(_key(userId));
      return;
    }
    await store.write(
      _key(userId),
      jsonEncode([for (final item in items) item.toJson()]),
    );
  }

  /// Items of [userId] in FIFO order.
  Future<List<OutboxItem>> items(Object userId) => _locked(() => _load(userId));

  /// Queues a write. Coalescing: one queued PATCH per path (the latest payload
  /// wins, keeping the original queue position) and one create per
  /// `client_session_id`. Throws [ArgumentError] for a write that is not
  /// whitelisted.
  Future<OutboxItem> enqueue({
    required Object userId,
    required String method,
    required String path,
    required Map<String, dynamic> body,
    required String kind,
    Map<String, dynamic> meta = const {},
  }) async {
    if (!OutboxPolicy.isAllowed(method, path, body)) {
      throw ArgumentError('Write is not allowed offline: $method $path');
    }
    return await _locked(() async {
      final items = await _load(userId);
      final verb = method.toUpperCase();
      final key = OutboxPolicy.coalesceKey(verb, path, body);
      final index = key == null
          ? -1
          : items.indexWhere((item) => item.coalesceKey == key);
      final OutboxItem result;
      if (index >= 0) {
        final old = items[index];
        result = OutboxItem(
          id: old.id,
          userId: old.userId,
          method: verb,
          path: path,
          body: body,
          kind: kind,
          createdAt: old.createdAt,
          meta: meta,
        );
        items[index] = result;
      } else {
        result = OutboxItem(
          id: generateUuidV4(),
          userId: '$userId',
          method: verb,
          path: path,
          body: body,
          kind: kind,
          createdAt: _clock(),
          meta: meta,
        );
        items.add(result);
      }
      await _save(userId, items);
      return result;
    });
  }

  /// Applies [change] (status, attempts, error) to the STORED item, so a
  /// payload coalesced while the item was being sent is never overwritten.
  Future<void> mutate(
    Object userId,
    String id,
    void Function(OutboxItem item) change,
  ) => _locked(() async {
    final items = await _load(userId);
    final index = items.indexWhere((item) => item.id == id);
    if (index < 0) return;
    change(items[index]);
    await _save(userId, items);
  });

  /// Removes [id]. With [sentBody] the item is only removed while it still
  /// carries exactly that payload; a newer coalesced payload stays queued
  /// (reset to pending) so the latest values are still sent. Returns true when
  /// removed.
  Future<bool> remove(
    Object userId,
    String id, {
    Map<String, dynamic>? sentBody,
  }) => _locked(() async {
    final items = await _load(userId);
    final index = items.indexWhere((item) => item.id == id);
    if (index < 0) return false;
    if (sentBody != null &&
        jsonEncode(items[index].body) != jsonEncode(sentBody)) {
      items[index]
        ..status = OutboxStatus.pending
        ..attempts = 0
        ..lastError = null
        ..lastCode = null;
      await _save(userId, items);
      return false;
    }
    items.removeAt(index);
    await _save(userId, items);
    return true;
  });

  /// Drops items of [userId] queued longer ago than [maxAge].
  Future<void> purgeOlderThan(Object userId, Duration maxAge) =>
      _locked(() async {
        final items = await _load(userId);
        final cutoff = _clock().subtract(maxAge);
        final before = items.length;
        items.removeWhere((item) => item.createdAt.isBefore(cutoff));
        if (items.length != before) await _save(userId, items);
      });

  /// Removes the queued item with [coalesceKey]; true when there was one.
  Future<bool> removeKey(Object userId, String coalesceKey) =>
      _locked(() async {
        final items = await _load(userId);
        final before = items.length;
        items.removeWhere((item) => item.coalesceKey == coalesceKey);
        if (items.length == before) return false;
        await _save(userId, items);
        return true;
      });

  /// Deletes every queued write of [userId] (account deletion).
  Future<void> clearUser(Object userId) =>
      _locked(() => store.remove(_key(userId)));
}
