import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:mobile/core/api_exception.dart';
import 'package:mobile/core/connectivity_service.dart';

class _FakeMonitor implements NetworkInterfaceMonitor {
  _FakeMonitor({this.up = true});

  bool up;
  final controller = StreamController<bool>.broadcast();

  @override
  Future<bool> isUp() async => up;

  @override
  Stream<bool> get changes => controller.stream;

  void set(bool value) {
    up = value;
    controller.add(value);
  }
}

http.Response _ok({String service = 'one-more-rep'}) => http.Response(
  jsonEncode({'status': 'ok', 'service': service, 'api': 'v1'}),
  200,
  headers: {'content-type': 'application/json'},
);

SocketException _dns() => const SocketException(
  'Failed host lookup',
  osError: OSError('No address associated with hostname', 7),
);

SocketException _refused() => const SocketException(
  'Connection refused',
  osError: OSError('Connection refused', 111),
);

SocketException _unreachable() => const SocketException(
  'Network is unreachable',
  osError: OSError('Network is unreachable', 101),
);

final _live = <_Harness>[];

/// Runs a widget test and disposes every service created (pending timers).
void _t(String name, Future<void> Function(WidgetTester tester) body) {
  testWidgets(name, (tester) async {
    await body(tester);
    for (final h in _live) {
      h.service.dispose();
    }
    _live.clear();
  });
}

/// Service with a scripted health endpoint; [script] decides every answer.
class _Harness {
  _Harness(this.script, {bool up = true, Duration? healthTimeout}) {
    _live.add(this);
    monitor = _FakeMonitor(up: up);
    service = ConnectivityService(
      client: MockClient((request) async {
        requests.add(request.url.toString());
        return script();
      }),
      baseUrl: () => 'http://pc.test:8000/api/v1',
      monitor: monitor,
      healthTimeout: healthTimeout ?? const Duration(seconds: 5),
    );
  }

  final Future<http.Response> Function() script;
  final requests = <String>[];
  late final _FakeMonitor monitor;
  late final ConnectivityService service;
}

Future<void> _settle(WidgetTester tester, [Duration? by]) async {
  await tester.pump(by ?? Duration.zero);
  await tester.pump();
}

void main() {
  _t('unmonitored service reports online and sends nothing', (tester) async {
    final h = _Harness(() async => _ok());
    h.service.reportFailure(NetworkFailureKind.noNetwork);
    await tester.pump(const Duration(seconds: 10));
    expect(h.service.state, ConnectivityState.online);
    expect(h.requests, isEmpty);
  });

  _t('reachable: checking then online, health URL and no polling', (
    tester,
  ) async {
    final h = _Harness(() async => _ok());
    final states = <ConnectivityState>[];
    h.service.addListener(() => states.add(h.service.state));
    await h.service.start();
    await _settle(tester);
    expect(states, [ConnectivityState.checking, ConnectivityState.online]);
    expect(h.requests, ['http://pc.test:8000/api/v1/health']);
    await tester.pump(const Duration(minutes: 10));
    expect(h.requests, hasLength(1), reason: 'no polling while online');
  });

  _t('no network: interface down is noNetwork', (tester) async {
    final h = _Harness(() async => throw _unreachable(), up: false);
    await h.service.start();
    await _settle(tester);
    expect(h.service.state, ConnectivityState.noNetwork);
    expect(h.service.lastFailure, NetworkFailureKind.noNetwork);
  });

  // Regression (device QA 2026-11-23): the staging tunnel host had expired
  // (NXDOMAIN) while Wi-Fi worked; the gate said "No internet connection.
  // Turn on Wi-Fi", hiding the real failure. Interface up + host lookup
  // failure = the backend is unreachable, not the internet.
  _t('interface up but backend host not found is backendUnreachable', (
    tester,
  ) async {
    final h = _Harness(() async => throw _dns());
    await h.service.start();
    await _settle(tester);
    expect(h.service.state, ConnectivityState.backendUnreachable);
    expect(h.service.lastFailure, NetworkFailureKind.dnsFailure);
  });

  _t('host lookup failure recovers once the backend host resolves again', (
    tester,
  ) async {
    var resolvable = false;
    final h = _Harness(() async {
      if (!resolvable) throw _dns();
      return _ok();
    });
    await h.service.start();
    await _settle(tester);
    expect(h.service.state, ConnectivityState.backendUnreachable);
    resolvable = true;
    await h.service.retry();
    await _settle(tester);
    expect(h.service.state, ConnectivityState.online);
    expect(h.service.lastFailure, isNull);
  });

  _t('host lookup with the interface down is noNetwork, not dns', (
    tester,
  ) async {
    final h = _Harness(() async => throw _dns(), up: false);
    await h.service.start();
    await _settle(tester);
    expect(h.service.lastFailure, NetworkFailureKind.noNetwork);
  });

  _t('backend unavailable (connection refused)', (tester) async {
    final h = _Harness(() async => throw _refused());
    await h.service.start();
    await _settle(tester);
    expect(h.service.state, ConnectivityState.backendUnreachable);
    expect(h.service.lastFailure, NetworkFailureKind.connectionRefused);
  });

  _t('health timeout is backendUnreachable with a timeout kind', (
    tester,
  ) async {
    final never = Completer<http.Response>();
    final h = _Harness(() => never.future);
    unawaited(h.service.start());
    await tester.pump(const Duration(seconds: 6));
    expect(h.service.state, ConnectivityState.backendUnreachable);
    expect(h.service.lastFailure?.isTimeout, isTrue);
  });

  // Regression (device QA 2026-11-23): busy single-threaded staging answered
  // /health after 45 s while API requests allow 90 s, and the fixed 5 s probe
  // blocked the app with "connection timed out". A reachable backend that
  // answers within the configured timeout must stay online.
  _t('a slow but reachable backend within the health timeout stays online', (
    tester,
  ) async {
    final h = _Harness(() async {
      await Future<void>.delayed(const Duration(seconds: 8));
      return _ok();
    }, healthTimeout: const Duration(seconds: 20));
    final states = <ConnectivityState>[];
    h.service.addListener(() => states.add(h.service.state));
    unawaited(h.service.start());
    await tester.pump(const Duration(seconds: 6));
    expect(h.service.state, ConnectivityState.checking);
    await tester.pump(const Duration(seconds: 3));
    expect(h.service.state, ConnectivityState.online);
    expect(states, isNot(contains(ConnectivityState.backendUnreachable)));
  });

  _t('200 with the wrong service is unreachable', (tester) async {
    final h = _Harness(() async => _ok(service: 'something-else'));
    await h.service.start();
    await _settle(tester);
    expect(h.service.state, ConnectivityState.backendUnreachable);
  });

  _t('non-JSON 200 and a 503 are unreachable', (tester) async {
    var answer = http.Response('<html>hi</html>', 200);
    final h = _Harness(() async => answer);
    await h.service.start();
    await _settle(tester);
    expect(h.service.state, ConnectivityState.backendUnreachable);
    answer = http.Response('{}', 503);
    await h.service.retry();
    expect(h.service.state, ConnectivityState.backendUnreachable);
  });

  _t('manual retry recovers: unreachable, recovering, online', (tester) async {
    var up = false;
    final h = _Harness(() async => up ? _ok() : throw _refused());
    await h.service.start();
    await _settle(tester);
    expect(h.service.state, ConnectivityState.backendUnreachable);

    up = true;
    final states = <ConnectivityState>[];
    h.service.addListener(() => states.add(h.service.state));
    await h.service.retry();
    await _settle(tester);
    expect(states, [ConnectivityState.recovering, ConnectivityState.online]);
    expect(h.service.lastFailure, isNull);
  });

  _t('overlapping checks share one request', (tester) async {
    final gate = Completer<http.Response>();
    final h = _Harness(() => gate.future);
    unawaited(h.service.start());
    await tester.pump();
    final a = h.service.retry();
    final b = h.service.retry();
    expect(identical(a, b), isTrue);
    gate.complete(_ok());
    await a;
    expect(h.requests, hasLength(1));
    expect(h.service.state, ConnectivityState.online);
  });

  _t('exponential backoff 5s,10s,20s... capped at 60s, stops online', (
    tester,
  ) async {
    var up = false;
    final h = _Harness(() async => up ? _ok() : throw _refused());
    await h.service.start();
    await _settle(tester);
    expect(h.requests, hasLength(1));

    await tester.pump(const Duration(seconds: 4));
    expect(h.requests, hasLength(1));
    await tester.pump(const Duration(seconds: 1));
    expect(h.requests, hasLength(2));
    await tester.pump(const Duration(seconds: 9));
    expect(h.requests, hasLength(2));
    await tester.pump(const Duration(seconds: 1));
    expect(h.requests, hasLength(3));
    await tester.pump(const Duration(seconds: 20));
    expect(h.requests, hasLength(4));
    await tester.pump(const Duration(seconds: 40));
    expect(h.requests, hasLength(5));
    // Capped: now every 60s.
    await tester.pump(const Duration(seconds: 60));
    expect(h.requests, hasLength(6));
    await tester.pump(const Duration(seconds: 60));
    expect(h.requests, hasLength(7));

    up = true;
    await tester.pump(const Duration(seconds: 60));
    await _settle(tester);
    expect(h.service.state, ConnectivityState.online);
    final sent = h.requests.length;
    await tester.pump(const Duration(minutes: 30));
    expect(h.requests, hasLength(sent), reason: 'stops once online');
  });

  _t('interface change triggers an immediate check', (tester) async {
    var up = false;
    final h = _Harness(() async => up ? _ok() : throw _dns(), up: false);
    await h.service.start();
    await _settle(tester);
    expect(h.service.state, ConnectivityState.noNetwork);
    up = true;
    h.monitor.set(true);
    await _settle(tester);
    expect(h.service.state, ConnectivityState.online);

    h.monitor.set(false);
    await _settle(tester);
    expect(h.service.state, ConnectivityState.noNetwork);
  });

  _t('app resume re-checks, silently while online', (tester) async {
    var up = true;
    final h = _Harness(() async => up ? _ok() : throw _refused());
    await h.service.start();
    await _settle(tester);
    final states = <ConnectivityState>[];
    h.service.addListener(() => states.add(h.service.state));

    h.service.didChangeAppLifecycleState(AppLifecycleState.resumed);
    await _settle(tester);
    expect(h.requests, hasLength(2));
    expect(states, isEmpty, reason: 'no flicker while still online');

    up = false;
    h.service.didChangeAppLifecycleState(AppLifecycleState.resumed);
    await _settle(tester);
    expect(h.service.state, ConnectivityState.backendUnreachable);
  });

  _t('api failure reports are debounced and confirmed by health', (
    tester,
  ) async {
    var up = true;
    final h = _Harness(() async => up ? _ok() : throw _refused());
    await h.service.start();
    await _settle(tester);

    // Burst of failures: one confirming check, still online when healthy.
    for (var i = 0; i < 5; i++) {
      h.service.reportFailure(NetworkFailureKind.connectTimeout);
    }
    await tester.pump(const Duration(seconds: 2));
    expect(h.requests, hasLength(2));
    expect(h.service.state, ConnectivityState.online);

    up = false;
    h.service.reportFailure(NetworkFailureKind.connectionRefused);
    await tester.pump(const Duration(seconds: 2));
    expect(h.service.state, ConnectivityState.backendUnreachable);
  });

  _t('tls and bad responses never feed connectivity', (tester) async {
    final h = _Harness(() async => _ok());
    await h.service.start();
    await _settle(tester);
    h.service.reportFailure(NetworkFailureKind.tls);
    h.service.reportFailure(NetworkFailureKind.badResponse);
    await tester.pump(const Duration(seconds: 5));
    expect(h.requests, hasLength(1));
  });

  _t('an HTTP response proves reachability', (tester) async {
    final h = _Harness(() async => throw _refused());
    await h.service.start();
    await _settle(tester);
    expect(h.service.state, ConnectivityState.backendUnreachable);
    h.service.reportReachable();
    expect(h.service.state, ConnectivityState.online);
    final sent = h.requests.length;
    await tester.pump(const Duration(minutes: 5));
    expect(h.requests, hasLength(sent), reason: 'backoff cancelled');
  });
}
