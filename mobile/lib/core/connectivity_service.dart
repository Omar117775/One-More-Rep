import 'dart:async';
import 'dart:convert';

import 'package:connectivity_plus/connectivity_plus.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/widgets.dart';
import 'package:http/http.dart' as http;

import 'api_exception.dart';
import 'transport_stub.dart' if (dart.library.io) 'transport_io.dart';

enum ConnectivityState {
  checking,
  online,
  noNetwork,
  backendUnreachable,
  recovering,
}

/// Source of the network-interface state (Wi-Fi / mobile data up or down).
/// An interface being up never proves the internet or the backend work.
abstract class NetworkInterfaceMonitor {
  Future<bool> isUp();
  Stream<bool> get changes;
}

/// [NetworkInterfaceMonitor] backed by `connectivity_plus`.
class PlatformInterfaceMonitor implements NetworkInterfaceMonitor {
  PlatformInterfaceMonitor([Connectivity? connectivity])
    : _connectivity = connectivity ?? Connectivity();

  final Connectivity _connectivity;

  static bool _up(List<ConnectivityResult> r) =>
      r.isNotEmpty && !r.every((e) => e == ConnectivityResult.none);

  @override
  Future<bool> isUp() async => _up(await _connectivity.checkConnectivity());

  @override
  Stream<bool> get changes =>
      _connectivity.onConnectivityChanged.map(_up).distinct();
}

/// Single source of truth for "can this app talk to the backend".
///
/// Unmonitored until [start] (tests and tools get no network traffic). Health
/// probes (`GET {baseUrl}/health`, expects `service == "one-more-rep"`) never
/// overlap: concurrent callers share one in-flight future. While offline the
/// probe repeats with exponential backoff (5s, 10s, 20s ... capped at 60s) and
/// stops once online. There is no polling while online.
class ConnectivityService extends ChangeNotifier with WidgetsBindingObserver {
  ConnectivityService({
    required this.client,
    required this.baseUrl,
    this.monitor,
    this.healthTimeout = const Duration(seconds: 5),
    this.initialBackoff = const Duration(seconds: 5),
    this.maxBackoff = const Duration(seconds: 60),
    this.reportDebounce = const Duration(seconds: 1),
    this.wakeProbeTimeout = Duration.zero,
    this.wakeWindow = Duration.zero,
  });

  final http.Client client;
  final String Function() baseUrl;
  final NetworkInterfaceMonitor? monitor;
  final Duration healthTimeout;
  final Duration initialBackoff;
  final Duration maxBackoff;
  final Duration reportDebounce;

  /// Cold start (sleeping free-tier host): while the wake window is open and
  /// the backend never answered, health probes wait this long instead of
  /// [healthTimeout]. Zero disables the wake behaviour (tests, tools).
  final Duration wakeProbeTimeout;

  /// How long failures are treated as "server waking up": retries run
  /// silently and the UI offers no manual Retry until it ends.
  final Duration wakeWindow;

  ConnectivityState _state = ConnectivityState.online;
  NetworkFailureKind? _lastFailure;
  bool? _interfaceUp;
  bool _started = false;
  bool _disposed = false;
  int _attempt = 0;
  Timer? _backoffTimer;
  Timer? _reportTimer;
  StreamSubscription<bool>? _interfaceSub;
  Future<void>? _inFlight;
  Timer? _wakeTimer;
  bool _everOnline = false;
  bool _wakeWindowOver = false;

  ConnectivityState get state => _state;

  /// Why the last health check failed (null while online).
  NetworkFailureKind? get lastFailure => _lastFailure;

  /// Last known interface state; null when unknown.
  bool? get interfaceUp => _interfaceUp;

  bool get isOnline => _state == ConnectivityState.online;

  bool get _wakeOpen =>
      wakeWindow > Duration.zero && !_everOnline && !_wakeWindowOver;

  /// True during the cold-start window while the backend has not answered
  /// yet: the app shows the friendly "getting ready" state with automatic
  /// retries and no manual Retry button. Never for a down network interface
  /// or a host that cannot exist (DNS / TLS failures).
  bool get isWaking {
    if (!_started || !_wakeOpen || _state == ConnectivityState.online) {
      return false;
    }
    if (_state == ConnectivityState.noNetwork) return false;
    return switch (_lastFailure) {
      NetworkFailureKind.noNetwork ||
      NetworkFailureKind.dnsFailure ||
      NetworkFailureKind.tls => false,
      _ => true,
    };
  }

  /// True once [start] ran (before that the service reports online).
  bool get isMonitoring => _started;

  /// Number of health requests sent (diagnostics and tests).
  int healthRequests = 0;

  /// Begins monitoring: first check, interface changes, app resume.
  Future<void> start() async {
    if (_started || _disposed) return;
    _started = true;
    WidgetsBinding.instance.addObserver(this);
    if (_wakeOpen) {
      _wakeTimer = Timer(wakeWindow, () {
        if (_disposed) return;
        _wakeWindowOver = true;
        notifyListeners();
      });
    }
    _setState(ConnectivityState.checking);
    final monitor = this.monitor;
    if (monitor != null) {
      try {
        _interfaceUp = await monitor.isUp();
        _interfaceSub = monitor.changes.listen(_onInterfaceChanged);
      } catch (_) {
        _interfaceUp = null;
      }
    }
    await _check();
  }

  void _onInterfaceChanged(bool up) {
    if (_disposed) return;
    _interfaceUp = up;
    if (!up) {
      _lastFailure = NetworkFailureKind.noNetwork;
      _backoffTimer?.cancel();
      _setState(ConnectivityState.noNetwork);
      _scheduleBackoff();
    } else {
      _attempt = 0;
      unawaited(_check());
    }
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed && _started) {
      _attempt = 0;
      unawaited(_check());
    }
  }

  /// User-triggered retry (Retry Connection button). Shares an in-flight probe.
  Future<void> retry() {
    _attempt = 0;
    return _check();
  }

  /// An HTTP response (any status) proves the backend is reachable.
  void reportReachable() {
    if (!_started || _disposed || _state == ConnectivityState.online) return;
    _markOnline();
  }

  /// A transport failure seen by the API client. Debounced: the health check
  /// confirms before the state changes, so one flaky request is harmless.
  void reportFailure(NetworkFailureKind kind) {
    if (!_started || _disposed || !kind.feedsConnectivity) return;
    if (_state != ConnectivityState.online) return;
    _reportTimer?.cancel();
    _reportTimer = Timer(reportDebounce, () => unawaited(_check()));
  }

  Future<void> _check() {
    if (_disposed) return Future.value();
    final running = _inFlight;
    if (running != null) return running;
    _backoffTimer?.cancel();
    if (_state != ConnectivityState.online &&
        _state != ConnectivityState.checking) {
      _setState(ConnectivityState.recovering);
    }
    final future = _probe().whenComplete(() => _inFlight = null);
    _inFlight = future;
    return future;
  }

  Future<void> _probe() async {
    healthRequests++;
    final failure = await _healthFailure();
    if (_disposed) return;
    if (failure == null) {
      _markOnline();
      return;
    }
    _lastFailure = failure;
    // A host-lookup failure while Wi-Fi/mobile data is up is NOT "no
    // internet": the backend host itself may not exist (an expired staging
    // tunnel URL, a mistyped base URL). Telling the user to turn on Wi-Fi
    // there hid the real failure (device QA 2026-11-23), so it is reported as
    // "backend unreachable". With the interface down the classifier already
    // returns noNetwork.
    final down =
        _interfaceUp == false || failure == NetworkFailureKind.noNetwork;
    _setState(
      down ? ConnectivityState.noNetwork : ConnectivityState.backendUnreachable,
    );
    _scheduleBackoff();
  }

  /// Null when the backend answered as One More Rep; otherwise the failure.
  Future<NetworkFailureKind?> _healthFailure() async {
    try {
      final response = await client
          .get(
            Uri.parse('${baseUrl()}/health'),
            headers: const {'Accept': 'application/json'},
          )
          .timeout(_wakeOpen ? wakeProbeTimeout : healthTimeout);
      if (response.statusCode == 200) {
        try {
          final body = jsonDecode(response.body);
          if (body is Map && body['service'] == 'one-more-rep') return null;
        } catch (_) {
          // Not JSON: not our backend.
        }
      }
      // Something answered, but not One More Rep / not healthy.
      return NetworkFailureKind.connectionRefused;
    } on TimeoutException {
      return NetworkFailureKind.connectTimeout;
    } catch (e) {
      final kind = classifyTransportError(e, interfaceUp: _interfaceUp);
      if (kDebugMode) debugPrint('[connectivity] health failed: ${kind.name}');
      return kind;
    }
  }

  void _markOnline() {
    _backoffTimer?.cancel();
    _wakeTimer?.cancel();
    _everOnline = true;
    _attempt = 0;
    _lastFailure = null;
    _setState(ConnectivityState.online);
  }

  void _scheduleBackoff() {
    _backoffTimer?.cancel();
    final factor = 1 << _attempt.clamp(0, 10);
    var delay = initialBackoff * factor;
    if (delay > maxBackoff) delay = maxBackoff;
    _attempt++;
    _backoffTimer = Timer(delay, () => unawaited(_check()));
  }

  void _setState(ConnectivityState next) {
    if (_state == next) return;
    _state = next;
    notifyListeners();
  }

  @override
  void dispose() {
    _disposed = true;
    _backoffTimer?.cancel();
    _wakeTimer?.cancel();
    _reportTimer?.cancel();
    _interfaceSub?.cancel();
    if (_started) WidgetsBinding.instance.removeObserver(this);
    super.dispose();
  }
}
