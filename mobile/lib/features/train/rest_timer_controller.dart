import 'dart:async';
import 'dart:convert';

import 'package:flutter/foundation.dart';
import 'package:flutter/services.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// Source of "now"; injectable so tests can drive time deterministically.
typedef RestClock = DateTime Function();

/// Monotonic elapsed time (unaffected by device clock changes); injectable.
typedef RestMonotonic = Duration Function();

/// Fallback rest when an exercise has no `rest_seconds` target.
const Duration kDefaultRestDuration = Duration(seconds: 90);

/// Step used by the +/- quick adjust buttons.
const Duration kRestAdjustStep = Duration(seconds: 15);

/// When wall-clock and monotonic elapsed time disagree by more than this, the
/// device clock was changed and the monotonic time wins (while the process
/// lives). After a process restart only wall-clock time exists.
const Duration kRestClockSkewTolerance = Duration(seconds: 5);

/// Ended intervals remembered (and saved) to keep restarts impossible.
const int _maxEnded = 200;

enum RestTimerStatus {
  /// No timer (panel hidden).
  idle,
  running,

  /// Frozen, including the "ready" state before the first start.
  paused,

  /// Reached zero (completion already fired once). Terminal: never restarts.
  done,
}

/// The rest interval a timer belongs to: workout session (draft key or session
/// id), exercise and zero-based set index.
@immutable
class RestBinding {
  const RestBinding({
    required this.sessionKey,
    required this.exerciseKey,
    required this.setIndex,
  });

  /// A timer opened by hand from the app bar (not tied to a completed set).
  const RestBinding.manual(this.sessionKey)
    : exerciseKey = manualExercise,
      setIndex = -1;

  static const manualExercise = '_manual';

  final String sessionKey;
  final String exerciseKey;
  final int setIndex;

  bool get isManual => exerciseKey == manualExercise;

  Map<String, dynamic> toJson() => {
    'session': sessionKey,
    'exercise': exerciseKey,
    'set': setIndex,
  };

  static RestBinding? fromJson(Object? raw) {
    if (raw is! Map) return null;
    final session = raw['session'];
    final exercise = raw['exercise'];
    final set = raw['set'];
    if (session is! String || exercise is! String || set is! int) return null;
    return RestBinding(
      sessionKey: session,
      exerciseKey: exercise,
      setIndex: set,
    );
  }

  @override
  bool operator ==(Object other) =>
      other is RestBinding &&
      other.sessionKey == sessionKey &&
      other.exerciseKey == exerciseKey &&
      other.setIndex == setIndex;

  @override
  int get hashCode => Object.hash(sessionKey, exerciseKey, setIndex);

  @override
  String toString() => 'RestBinding($sessionKey, $exerciseKey, $setIndex)';
}

@immutable
class RestTimerState {
  const RestTimerState({
    this.status = RestTimerStatus.idle,
    this.remaining = Duration.zero,
    this.total = Duration.zero,
    this.binding,
  });

  final RestTimerStatus status;
  final Duration remaining;

  /// Duration the ring is measured against (grows when time is added).
  final Duration total;

  /// Interval this state belongs to (null when idle).
  final RestBinding? binding;

  /// Whole seconds left, rounded up so 00:00 only shows once finished.
  int get remainingSeconds => (remaining.inMilliseconds / 1000).ceil();

  double get progress => total.inMilliseconds <= 0
      ? 0
      : (remaining.inMilliseconds / total.inMilliseconds).clamp(0.0, 1.0);

  /// Paused with nothing elapsed yet.
  bool get isReady =>
      status == RestTimerStatus.paused &&
      remaining == total &&
      total > Duration.zero;

  @override
  bool operator ==(Object other) =>
      other is RestTimerState &&
      other.status == status &&
      other.remaining == remaining &&
      other.total == total &&
      other.binding == binding;

  @override
  int get hashCode => Object.hash(status, remaining, total, binding);
}

/// Local persistence of the single rest timer.
abstract class RestTimerStore {
  Future<String?> read();
  Future<void> write(String json);
  Future<void> clear();
}

class PrefsRestTimerStore implements RestTimerStore {
  static const key = 'omr_rest_timer_state_v1';

  @override
  Future<String?> read() async {
    try {
      return (await SharedPreferences.getInstance()).getString(key);
    } catch (_) {
      return null;
    }
  }

  @override
  Future<void> write(String json) async {
    try {
      await (await SharedPreferences.getInstance()).setString(key, json);
    } catch (_) {}
  }

  @override
  Future<void> clear() async {
    try {
      await (await SharedPreferences.getInstance()).remove(key);
    } catch (_) {}
  }
}

class MemoryRestTimerStore implements RestTimerStore {
  String? value;

  @override
  Future<String?> read() async => value;

  @override
  Future<void> write(String json) async => value = json;

  @override
  Future<void> clear() async => value = null;
}

/// THE rest timer: exactly one exists app-wide (held by `AppController`).
///
/// Rules:
/// - [start]/[prepare] are rejected (return false, no state change) while a
///   timer is running or paused, whatever set/exercise/screen asks. A repeated
///   request for the same [RestBinding] is therefore an idempotent no-op.
/// - An interval that ended (reached zero or was skipped) never restarts: the
///   same binding is rejected afterwards. The next rest begins only when the
///   NEXT set is completed (a new binding). Reaching zero never starts
///   anything by itself.
/// - Countdown is based on an END instant, persisted with the binding and the
///   status. [restore] rebuilds the timer after an app restart from the saved
///   end timestamp; a timer whose end passed is shown as done exactly once.
/// - Device clock changes: a monotonic baseline is kept beside the wall clock;
///   when their elapsed times differ by more than
///   [kRestClockSkewTolerance], the monotonic elapsed time is used (and the
///   end instant is re-anchored). Limitation: after a process restart no
///   monotonic baseline exists, so wall-clock time is used. Also, a platform
///   monotonic clock may pause while the device is suspended, in which case
///   the countdown can lag until the app has run again.
class RestTimerService extends ValueNotifier<RestTimerState> {
  RestTimerService({
    RestClock? clock,
    RestMonotonic? monotonic,
    RestTimerStore? store,
    this.tickInterval = const Duration(milliseconds: 250),
    this.onCompleted,
  }) : _clock = clock ?? DateTime.now,
       _mono = monotonic ?? _stopwatchMonotonic(),
       _store = store ?? PrefsRestTimerStore(),
       super(const RestTimerState());

  static RestMonotonic _stopwatchMonotonic() {
    final watch = Stopwatch()..start();
    return () => watch.elapsed;
  }

  final RestClock _clock;
  final RestMonotonic _mono;
  final RestTimerStore _store;
  final Duration tickInterval;

  /// Called exactly once per countdown, when it reaches zero (or [complete]).
  VoidCallback? onCompleted;

  Timer? _ticker;
  Future<void>? _restoreFuture;
  Future<void> _writes = Future<void>.value();

  // Running segment baseline: remaining time at the segment start plus both
  // clocks at that moment.
  DateTime _segWall = DateTime.fromMillisecondsSinceEpoch(0);
  Duration _segMono = Duration.zero;
  Duration _segRemaining = Duration.zero;

  /// Intervals that ended (zero or skipped); none of them can ever restart.
  final Set<RestBinding> _ended = <RestBinding>{};
  bool _fired = false;

  RestTimerStatus get status => value.status;

  /// A timer exists (running, paused or done and not yet dismissed).
  bool get isActive => value.status != RestTimerStatus.idle;

  /// Running or paused: new timers are rejected.
  bool get isBusy =>
      value.status == RestTimerStatus.running ||
      value.status == RestTimerStatus.paused;

  RestBinding? get binding => value.binding;

  bool isBoundToSession(String sessionKey) =>
      value.binding?.sessionKey == sessionKey;

  // ---------------------------------------------------------------------------
  // Starting
  // ---------------------------------------------------------------------------

  /// Starts the countdown of [duration] for [binding]. Returns false (nothing
  /// changes) when another timer is running/paused, when this interval already
  /// ended, or when [duration] is not positive.
  bool start(RestBinding binding, Duration duration) =>
      _begin(binding, duration, run: true);

  /// Shows the timer ready (paused, full duration) without starting it.
  bool prepare(RestBinding binding, Duration duration) =>
      _begin(binding, duration, run: false);

  bool _begin(RestBinding binding, Duration duration, {required bool run}) {
    if (duration <= Duration.zero) return false;
    if (isBusy) return false;
    if (!binding.isManual) {
      if (_ended.contains(binding)) return false;
      if (value.status == RestTimerStatus.done && value.binding == binding) {
        return false;
      }
    }
    _fired = false;
    if (run) {
      _anchor(duration);
      value = RestTimerState(
        status: RestTimerStatus.running,
        remaining: duration,
        total: duration,
        binding: binding,
      );
      _startTicker();
    } else {
      _stopTicker();
      value = RestTimerState(
        status: RestTimerStatus.paused,
        remaining: duration,
        total: duration,
        binding: binding,
      );
    }
    _persist();
    return true;
  }

  // ---------------------------------------------------------------------------
  // Controls
  // ---------------------------------------------------------------------------

  void pause() {
    if (value.status != RestTimerStatus.running) return;
    final left = _remainingNow();
    if (left <= Duration.zero) {
      _finish();
      return;
    }
    _stopTicker();
    value = RestTimerState(
      status: RestTimerStatus.paused,
      remaining: left,
      total: value.total,
      binding: value.binding,
    );
    _persist();
  }

  /// Continues a paused timer; the end instant is recomputed from now.
  void resume() {
    if (value.status != RestTimerStatus.paused ||
        value.remaining <= Duration.zero) {
      return;
    }
    _anchor(value.remaining);
    value = RestTimerState(
      status: RestTimerStatus.running,
      remaining: value.remaining,
      total: value.total,
      binding: value.binding,
    );
    _startTicker();
    _persist();
  }

  void toggle() {
    if (value.status == RestTimerStatus.running) {
      pause();
    } else if (value.status == RestTimerStatus.paused) {
      resume();
    }
  }

  /// Restarts the SAME interval at its full duration (keeps running/paused).
  /// A done interval never restarts.
  void reset() {
    final s = value;
    if (s.status == RestTimerStatus.running) {
      _anchor(s.total);
      value = RestTimerState(
        status: RestTimerStatus.running,
        remaining: s.total,
        total: s.total,
        binding: s.binding,
      );
      _persist();
    } else if (s.status == RestTimerStatus.paused) {
      value = RestTimerState(
        status: RestTimerStatus.paused,
        remaining: s.total,
        total: s.total,
        binding: s.binding,
      );
      _persist();
    }
  }

  /// Adds (or with a negative [delta] removes) time. Subtracting down to zero
  /// completes the rest. Ignored when idle or done.
  void adjust(Duration delta) {
    final s = value;
    switch (s.status) {
      case RestTimerStatus.idle:
      case RestTimerStatus.done:
        return;
      case RestTimerStatus.running:
        final left = _remainingNow() + delta;
        if (left <= Duration.zero) {
          _finish();
          return;
        }
        _anchor(left);
        value = RestTimerState(
          status: RestTimerStatus.running,
          remaining: left,
          total: left > s.total ? left : s.total,
          binding: s.binding,
        );
      case RestTimerStatus.paused:
        final left = s.remaining + delta;
        if (left <= Duration.zero) {
          _finish();
          return;
        }
        value = RestTimerState(
          status: RestTimerStatus.paused,
          remaining: left,
          total: left > s.total ? left : s.total,
          binding: s.binding,
        );
    }
    _persist();
  }

  /// Applies a user-picked duration to the current interval (full duration,
  /// still running or paused). Ignored when idle or done.
  void setDuration(Duration duration) {
    if (duration <= Duration.zero) return;
    final s = value;
    if (s.status == RestTimerStatus.running) {
      _anchor(duration);
    } else if (s.status != RestTimerStatus.paused) {
      return;
    }
    value = RestTimerState(
      status: s.status,
      remaining: duration,
      total: duration,
      binding: s.binding,
    );
    _persist();
  }

  /// Ends the current interval without a completion event. The interval's
  /// binding can not start again.
  void skip() {
    if (value.status == RestTimerStatus.idle) return;
    _stopTicker();
    final ended = value.binding;
    if (ended != null && !ended.isManual) _markEnded(ended);
    value = const RestTimerState();
    _persist();
  }

  /// Finishes the rest now (fires the completion event once).
  void complete() {
    if (isBusy) _finish();
  }

  /// Recomputes from the clocks; the periodic timer and lifecycle resume call
  /// this. Safe to call at any time.
  void tick() {
    if (value.status != RestTimerStatus.running) return;
    final left = _remainingNow();
    if (left <= Duration.zero) {
      _finish();
    } else {
      value = RestTimerState(
        status: RestTimerStatus.running,
        remaining: left,
        total: value.total,
        binding: value.binding,
      );
    }
  }

  /// The app returned to the foreground: a countdown that expired meanwhile
  /// shows "done" immediately (and fires once, never twice).
  void onAppResumed() => tick();

  /// Drops the timer when it belongs to [sessionKey] (workout saved/finished).
  void endSession(String sessionKey) {
    _ended.removeWhere((b) => b.sessionKey == sessionKey);
    if (value.binding?.sessionKey != sessionKey) {
      _persist();
      return;
    }
    _hardClear();
  }

  /// Drops everything (sign-out).
  void clear() {
    _ended.clear();
    _hardClear();
  }

  void _markEnded(RestBinding binding) {
    _ended.add(binding);
    while (_ended.length > _maxEnded) {
      _ended.remove(_ended.first);
    }
  }

  void _hardClear() {
    _stopTicker();
    value = const RestTimerState();
    _fired = false;
    _persist();
  }

  // ---------------------------------------------------------------------------
  // Time
  // ---------------------------------------------------------------------------

  void _anchor(Duration remaining) {
    _segWall = _clock();
    _segMono = _mono();
    _segRemaining = remaining;
  }

  Duration _remainingNow() {
    if (value.status != RestTimerStatus.running) return value.remaining;
    final wall = _clock().difference(_segWall);
    final mono = _mono() - _segMono;
    final skewed = (wall - mono).abs() > kRestClockSkewTolerance;
    final elapsed = skewed ? mono : wall;
    var left = _segRemaining - elapsed;
    if (left.isNegative) left = Duration.zero;
    if (skewed && left > Duration.zero) {
      // Device clock changed: re-anchor so the saved end instant is right.
      _anchor(left);
      _persist();
    }
    return left;
  }

  void _startTicker() {
    _ticker?.cancel();
    _ticker = Timer.periodic(tickInterval, (_) => tick());
  }

  void _stopTicker() {
    _ticker?.cancel();
    _ticker = null;
  }

  void _finish() {
    _stopTicker();
    final ended = value.binding;
    if (ended != null && !ended.isManual) _markEnded(ended);
    value = RestTimerState(
      status: RestTimerStatus.done,
      remaining: Duration.zero,
      total: value.total,
      binding: ended,
    );
    final fire = !_fired;
    _fired = true;
    _persist();
    if (fire) onCompleted?.call();
  }

  // ---------------------------------------------------------------------------
  // Persistence
  // ---------------------------------------------------------------------------

  /// Resolves when every queued write reached the store (tests).
  Future<void> flush() => _writes;

  void _persist() {
    final s = value;
    final String? payload;
    if (s.status == RestTimerStatus.idle && _ended.isEmpty) {
      payload = null;
    } else {
      payload = jsonEncode({
        'v': 1,
        'state': s.status.name,
        if (s.binding != null) ...s.binding!.toJson(),
        'total_ms': s.total.inMilliseconds,
        'remaining_ms': s.remaining.inMilliseconds,
        if (s.status == RestTimerStatus.running)
          'end_ms': _segWall.add(_segRemaining).millisecondsSinceEpoch,
        'fired': _fired,
        if (_ended.isNotEmpty) 'ended': [for (final b in _ended) b.toJson()],
      });
    }
    _writes = _writes.then((_) async {
      try {
        if (payload == null) {
          await _store.clear();
        } else {
          await _store.write(payload);
        }
      } catch (_) {}
    });
  }

  /// Rebuilds the timer from storage (app restart, first screen open). Safe to
  /// call repeatedly: only the first call reads, and it never overrides a
  /// timer that was started in the meantime, so nothing is duplicated.
  Future<void> restore() => _restoreFuture ??= _restore();

  Future<void> _restore() async {
    final String? raw;
    try {
      raw = await _store.read();
    } catch (_) {
      return;
    }
    if (raw == null || value.status != RestTimerStatus.idle) return;
    final Map<dynamic, dynamic> doc;
    try {
      final decoded = jsonDecode(raw);
      if (decoded is! Map || decoded['v'] != 1) return;
      doc = decoded;
    } catch (_) {
      return;
    }
    final endedRaw = doc['ended'];
    if (endedRaw is List) {
      for (final item in endedRaw) {
        final b = RestBinding.fromJson(item);
        if (b != null) _ended.add(b);
      }
    }
    final binding = RestBinding.fromJson(doc);
    final total = Duration(milliseconds: _int(doc['total_ms']) ?? 0);
    if (binding == null || total <= Duration.zero) return;
    _fired = doc['fired'] == true;

    switch (doc['state']) {
      case 'running':
        final endMs = _int(doc['end_ms']);
        if (endMs == null) return;
        var left = DateTime.fromMillisecondsSinceEpoch(endMs)
            .difference(_clock());
        if (left > total) left = total;
        if (left <= Duration.zero) {
          value = RestTimerState(
            status: RestTimerStatus.running,
            remaining: Duration.zero,
            total: total,
            binding: binding,
          );
          _finish();
        } else {
          _anchor(left);
          value = RestTimerState(
            status: RestTimerStatus.running,
            remaining: left,
            total: total,
            binding: binding,
          );
          _startTicker();
        }
      case 'paused':
        var left = Duration(milliseconds: _int(doc['remaining_ms']) ?? 0);
        if (left <= Duration.zero || left > total) left = total;
        value = RestTimerState(
          status: RestTimerStatus.paused,
          remaining: left,
          total: total,
          binding: binding,
        );
      case 'done':
        value = RestTimerState(
          status: RestTimerStatus.done,
          remaining: Duration.zero,
          total: total,
          binding: binding,
        );
        _fired = true;
    }
  }

  static int? _int(Object? v) => v is int ? v : (v is num ? v.toInt() : null);

  @override
  void dispose() {
    _stopTicker();
    super.dispose();
  }
}

/// Compatibility name for code written against the earlier controller.
typedef RestTimerController = RestTimerService;

/// User preferences for the rest timer, persisted in SharedPreferences.
class RestTimerSettings extends ChangeNotifier {
  RestTimerSettings({
    this.autoStart = true,
    this.sound = true,
    this.vibration = true,
    this.persist = true,
  });

  static const autoStartKey = 'omr_rest_timer_auto_start';
  static const soundKey = 'omr_rest_timer_sound';
  static const vibrationKey = 'omr_rest_timer_vibration';

  bool autoStart;
  bool sound;
  bool vibration;
  final bool persist;

  Future<void> load() async {
    if (!persist) return;
    try {
      final prefs = await SharedPreferences.getInstance();
      autoStart = prefs.getBool(autoStartKey) ?? autoStart;
      sound = prefs.getBool(soundKey) ?? sound;
      vibration = prefs.getBool(vibrationKey) ?? vibration;
      notifyListeners();
    } catch (_) {}
  }

  Future<void> _save(String key, bool value) async {
    notifyListeners();
    if (!persist) return;
    try {
      final prefs = await SharedPreferences.getInstance();
      await prefs.setBool(key, value);
    } catch (_) {}
  }

  Future<void> setAutoStart(bool value) {
    autoStart = value;
    return _save(autoStartKey, value);
  }

  Future<void> setSound(bool value) {
    sound = value;
    return _save(soundKey, value);
  }

  Future<void> setVibration(bool value) {
    vibration = value;
    return _save(vibrationKey, value);
  }
}

/// Completion alert: heavy then medium haptic and the system alert sound,
/// each only when enabled in [settings]. Failures never propagate.
class RestTimerFeedback {
  RestTimerFeedback(
    this.settings, {
    this.hapticGap = const Duration(milliseconds: 150),
  });

  final RestTimerSettings settings;
  final Duration hapticGap;

  Future<void> completed() async {
    if (settings.sound) {
      try {
        await SystemSound.play(SystemSoundType.alert);
      } catch (_) {}
    }
    if (settings.vibration) {
      try {
        await HapticFeedback.heavyImpact();
        if (hapticGap > Duration.zero) await Future<void>.delayed(hapticGap);
        await HapticFeedback.mediumImpact();
      } catch (_) {}
    }
  }
}
