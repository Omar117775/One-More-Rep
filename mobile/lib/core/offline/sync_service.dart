import 'dart:async';

import 'package:flutter/widgets.dart';

import '../api_exception.dart';
import 'outbox.dart';

/// Sends one queued write; throws [ApiException] on any failure.
typedef OutboxSender = Future<void> Function(OutboxItem item);

/// Thrown by a sender that refuses an item (it does not belong to the live
/// session). The item is kept untouched and the flush stops.
class OutboxRefused implements Exception {
  const OutboxRefused();
}

/// Queued writes older than this are dropped at the next start.
const outboxMaxAge = Duration(days: 30);

/// Owns the outbox of the signed-in user and sends it when the network is
/// back. Single flight, FIFO, only the current user's items with the current
/// token (a 401 stops the flush and KEEPS the items; the normal unauthorized
/// flow signs the user out).
///
/// Outcomes per item: 2xx removes it; a network failure stops until the next
/// trigger; 403 subscription expired / feature required / activation required
/// marks it blocked and continues; any other 4xx (409/422/...) marks it failed
/// with the server message; 429/5xx keep it and back off (30 s doubling, cap
/// 10 min, failed after 10 attempts).
class SyncService extends ChangeNotifier with WidgetsBindingObserver {
  SyncService({
    required this.outbox,
    required this.send,
    required this.userId,
    required this.isOnline,
    this.canSend,
    this.connectivity,
    this.onSynced,
    this.baseBackoff = const Duration(seconds: 30),
    this.maxBackoff = const Duration(minutes: 10),
    this.maxAttempts = 10,
    DateTime Function()? clock,
  }) : _clock = clock ?? DateTime.now {
    _wasOnline = isOnline();
    connectivity?.addListener(_onConnectivity);
  }

  final Outbox outbox;
  final OutboxSender send;

  /// Current signed-in user id (null when signed out).
  final Object? Function() userId;
  final bool Function() isOnline;

  /// False while sending would be unsafe (e.g. the user is only known from
  /// the cache and no live answer confirmed the token's owner yet).
  final bool Function()? canSend;

  /// Called after at least one item was delivered, so screens can refresh.
  final VoidCallback? onSynced;
  final Duration baseBackoff;
  final Duration maxBackoff;
  final int maxAttempts;
  final DateTime Function() _clock;

  /// Connectivity changes: coming back online triggers a flush.
  final Listenable? connectivity;

  /// Bumped after every delivery; screens listen to re-fetch from the server.
  final ValueNotifier<int> syncRevision = ValueNotifier<int>(0);

  List<OutboxItem> _items = const [];
  bool _flushing = false;
  Future<void>? _running;
  bool _flushAgain = false;
  bool _halt = false;
  bool _wasOnline = true;
  bool _disposed = false;
  bool _started = false;
  Object? _loadedFor;
  Timer? _retryTimer;
  final Map<String, DateTime> _nextAttempt = {};
  DateTime? _cachedDataSavedAt;

  /// Items of the current user, FIFO.
  List<OutboxItem> get items => _items;

  /// Everything not yet delivered (pending, blocked and failed).
  int get unsyncedCount => _items.length;

  /// Waiting to be sent.
  int get pendingCount =>
      _items.where((i) => i.status == OutboxStatus.pending).length;

  /// Blocked or failed items the user has to look at.
  List<OutboxItem> get problems => [
    for (final item in _items)
      if (item.isProblem) item,
  ];

  bool get isSyncing => _flushing;

  /// Save time of the cached data the app currently shows because the network
  /// is unavailable; null while the data is live.
  DateTime? get cachedDataSavedAt => _cachedDataSavedAt;

  /// Registers app-resume handling (tests call [didChangeAppLifecycleState]).
  void start() {
    if (_started || _disposed) return;
    _started = true;
    WidgetsBinding.instance.addObserver(this);
  }

  /// A GET was answered from the cache.
  void noteServedFromCache(DateTime savedAt) {
    if (_disposed) return;
    final current = _cachedDataSavedAt;
    // Show the oldest data that is on screen.
    if (current != null && current.isBefore(savedAt)) return;
    _cachedDataSavedAt = savedAt;
    notifyListeners();
  }

  void _onConnectivity() {
    final online = isOnline();
    final becameOnline = online && !_wasOnline;
    _wasOnline = online;
    if (becameOnline) {
      if (_cachedDataSavedAt != null) {
        // Screens showed cached data while connecting: re-read from the server.
        syncRevision.value++;
        onSynced?.call();
      }
      _cachedDataSavedAt = null;
      notifyListeners();
      unawaited(flush());
    }
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) unawaited(flush());
  }

  /// Sign-in, session restore, sign-out or app start: reloads the current
  /// user's items. Blocked items get a fresh chance (a new start), then the
  /// queue is flushed when online.
  Future<void> userChanged() async {
    final uid = userId();
    if (uid == null) {
      _loadedFor = null;
      _items = const [];
      _nextAttempt.clear();
      _retryTimer?.cancel();
      _notify();
      return;
    }
    if ('$_loadedFor' != '$uid') {
      _nextAttempt.clear();
      _loadedFor = uid;
    }
    await outbox.purgeOlderThan(uid, outboxMaxAge);
    for (final item in await outbox.items(uid)) {
      if (item.status == OutboxStatus.blocked) {
        await outbox.mutate(uid, item.id, (i) {
          i.status = OutboxStatus.pending;
          i.lastError = null;
          i.lastCode = null;
        });
      }
    }
    await _reload();
    if (isOnline()) unawaited(flush());
  }

  Future<void> _reload() async {
    final uid = userId();
    _items = uid == null ? const [] : await outbox.items(uid);
    _notify();
  }

  void _notify() {
    if (!_disposed) notifyListeners();
  }

  /// Queues a whitelisted write for the current user and, when online, sends
  /// it right away. Throws [StateError] when nobody is signed in.
  Future<OutboxItem> enqueue({
    required String method,
    required String path,
    required Map<String, dynamic> body,
    required String kind,
    Map<String, dynamic> meta = const {},
  }) async {
    final uid = userId();
    if (uid == null) throw StateError('No signed-in user');
    final item = await outbox.enqueue(
      userId: uid,
      method: method,
      path: path,
      body: body,
      kind: kind,
      meta: meta,
    );
    _nextAttempt.remove(item.id);
    _loadedFor = uid;
    await _reload();
    if (isOnline()) unawaited(flush());
    return item;
  }

  /// Sends everything that is due. Safe to call from any trigger: concurrent
  /// calls collapse into one run plus one follow-up pass.
  Future<void> flush() {
    if (_disposed) return Future.value();
    final running = _running;
    if (running != null) {
      _flushAgain = true;
      return running;
    }
    return _running = _runFlush().whenComplete(() => _running = null);
  }

  Future<void> _runFlush() async {
    _flushing = true;
    _halt = false;
    _notify();
    var delivered = 0;
    try {
      do {
        _flushAgain = false;
        delivered += await _flushOnce();
      } while (_flushAgain && !_halt && !_disposed);
    } finally {
      _flushing = false;
      if (!_disposed) {
        await _reload();
        _scheduleRetry();
        if (delivered > 0) {
          syncRevision.value++;
          onSynced?.call();
        }
      }
    }
  }

  Future<int> _flushOnce() async {
    final uid = userId();
    if (uid == null || !isOnline() || canSend?.call() == false) return 0;
    var delivered = 0;
    for (final item in await outbox.items(uid)) {
      if ('${userId()}' != '$uid' || !isOnline()) break;
      if (item.status != OutboxStatus.pending) continue;
      final due = _nextAttempt[item.id];
      if (due != null && _clock().isBefore(due)) break; // FIFO: wait.
      try {
        await send(item);
      } on OutboxRefused {
        _halt = true;
        break;
      } on ApiException catch (error) {
        if (error.isNetwork || error.isUnauthorized) {
          // Network: wait for the next trigger. 401: items stay; the normal
          // sign-out flow runs.
          _halt = true;
          break;
        }
        final proceed = await _recordRejection(uid, item, error);
        if (!proceed) break;
        continue;
      } catch (_) {
        await outbox.mutate(uid, item.id, (i) {
          i.status = OutboxStatus.failed;
          i.lastError = 'Unexpected error';
        });
        continue;
      }
      _nextAttempt.remove(item.id);
      await outbox.remove(uid, item.id, sentBody: item.body);
      delivered++;
      await _reload();
    }
    return delivered;
  }

  /// Records a server rejection; returns false when the flush must stop.
  Future<bool> _recordRejection(
    Object uid,
    OutboxItem item,
    ApiException error,
  ) async {
    final status = error.statusCode ?? 0;
    final message = error.fieldErrors.isEmpty
        ? error.message
        : error.firstFieldError;
    if (status == 403) {
      final blocked =
          error.isSubscriptionExpired ||
          error.isSubscriptionFeatureRequired ||
          error.isActivationRequired;
      await outbox.mutate(uid, item.id, (i) {
        i.status = blocked ? OutboxStatus.blocked : OutboxStatus.failed;
        i.lastCode = error.code;
        i.lastError = message;
      });
      return true;
    }
    if (status == 429 || status >= 500) {
      final attempts = item.attempts + 1;
      final exhausted = attempts >= maxAttempts;
      var delay = baseBackoff * (1 << (attempts - 1).clamp(0, 12));
      final retryAfter = error.retryAfterSeconds;
      if (retryAfter != null && Duration(seconds: retryAfter) > delay) {
        delay = Duration(seconds: retryAfter);
      }
      if (delay > maxBackoff) delay = maxBackoff;
      await outbox.mutate(uid, item.id, (i) {
        i.attempts = attempts;
        i.lastError = message;
        if (exhausted) i.status = OutboxStatus.failed;
      });
      if (exhausted) {
        _nextAttempt.remove(item.id);
        return true;
      }
      _nextAttempt[item.id] = _clock().add(delay);
      return false;
    }
    await outbox.mutate(uid, item.id, (i) {
      i.status = OutboxStatus.failed;
      i.lastError = message;
    });
    return true;
  }

  void _scheduleRetry() {
    _retryTimer?.cancel();
    if (_nextAttempt.isEmpty || _disposed) return;
    final earliest = _nextAttempt.values.reduce(
      (a, b) => a.isBefore(b) ? a : b,
    );
    var wait = earliest.difference(_clock());
    if (wait < const Duration(seconds: 1)) wait = const Duration(seconds: 1);
    _retryTimer = Timer(wait, () => unawaited(flush()));
  }

  /// Manual retry of one blocked/failed item (or the whole list when [id] is
  /// null): back to pending with fresh attempts, then sent at once.
  Future<void> retry([String? id]) async {
    final uid = userId();
    if (uid == null) return;
    for (final item in await outbox.items(uid)) {
      if (!item.isProblem || (id != null && item.id != id)) continue;
      _nextAttempt.remove(item.id);
      await outbox.mutate(uid, item.id, (i) {
        i.status = OutboxStatus.pending;
        i.attempts = 0;
        i.lastError = null;
        i.lastCode = null;
      });
    }
    await _reload();
    if (isOnline()) await flush();
  }

  /// "Sync now": sends everything that is due, regardless of backoff.
  Future<void> syncNow() async {
    _nextAttempt.clear();
    await flush();
  }

  /// The queued item with [coalesceKey] for the current user, if any.
  OutboxItem? queued(String coalesceKey) {
    for (final item in _items) {
      if (item.coalesceKey == coalesceKey) return item;
    }
    return null;
  }

  /// Removes the queued item with [coalesceKey] (e.g. an undo of something
  /// that never synced). True when one was removed.
  Future<bool> removeQueued(String coalesceKey) async {
    final uid = userId();
    if (uid == null) return false;
    final removed = await outbox.removeKey(uid, coalesceKey);
    if (removed) await _reload();
    return removed;
  }

  /// Deletes one queued write (the caller confirmed with the user).
  Future<void> discard(String id) async {
    final uid = userId();
    if (uid == null) return;
    _nextAttempt.remove(id);
    await outbox.remove(uid, id);
    await _reload();
  }

  @override
  void dispose() {
    _disposed = true;
    _retryTimer?.cancel();
    connectivity?.removeListener(_onConnectivity);
    if (_started) WidgetsBinding.instance.removeObserver(this);
    syncRevision.dispose();
    super.dispose();
  }
}
