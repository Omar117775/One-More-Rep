import 'dart:async';
import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:mobile/core/api_client.dart';
import 'package:mobile/core/api_exception.dart';
import 'package:mobile/core/app_config.dart';
import 'package:mobile/core/connectivity_service.dart';
import 'package:mobile/design/app_theme.dart';
import 'package:mobile/features/connection/connection_lost_screen.dart';
import 'package:mobile/features/connection/waking_status.dart';
import 'package:mobile/features/splash/splash_screen.dart';
import 'package:mobile/localization/app_strings.dart';
import 'package:mobile/localization/connection_strings.dart';

http.Response _ok() => http.Response(
  jsonEncode({'status': 'ok', 'service': 'one-more-rep', 'api': 'v1'}),
  200,
  headers: {'content-type': 'application/json'},
);

ConnectivityService _service(
  Future<http.Response> Function(http.Request) handler, {
  bool wake = true,
}) {
  final service = ConnectivityService(
    client: MockClient(handler),
    baseUrl: () => 'http://pc.test/api/v1',
    healthTimeout: const Duration(seconds: 5),
    wakeProbeTimeout: wake ? apiWakeTimeout : Duration.zero,
    wakeWindow: wake ? apiWakeGiveUpAfter : Duration.zero,
  );
  _live.add(service);
  return service;
}

Widget _host(Widget child, {bool arabic = false}) => AppStringsScope(
  strings: arabic ? AppStrings.arabic : AppStrings.english,
  child: MaterialApp(
    theme: buildAppTheme(),
    locale: Locale(arabic ? 'ar' : 'en'),
    builder: (context, child) => Directionality(
      textDirection: arabic ? TextDirection.rtl : TextDirection.ltr,
      child: child!,
    ),
    home: child,
  ),
);

final _live = <ConnectivityService>[];

/// Runs a widget test and disposes every service created (pending timers).
void _t(String name, Future<void> Function(WidgetTester tester) body) {
  testWidgets(name, (tester) async {
    await body(tester);
    await tester.pumpWidget(const SizedBox.shrink());
    for (final s in _live) {
      s.dispose();
    }
    _live.clear();
    // Let abandoned scripted delays drain.
    await tester.pump(const Duration(minutes: 3));
  });
}

void main() {
  test('the cold-start durations live in app_config', () {
    expect(apiWakeTimeout, greaterThanOrEqualTo(const Duration(seconds: 60)));
    expect(apiWakeTimeout, lessThanOrEqualTo(const Duration(seconds: 75)));
    expect(apiWakeHintAfter, const Duration(seconds: 8));
    expect(apiWakeGiveUpAfter, const Duration(seconds: 90));
  });

  group('ConnectivityService wake-up', () {
    _t('a 40 s cold start succeeds on the first probe (waking, then '
        'online); normal timeout would have failed', (tester) async {
      final requests = <String>[];
      final service = _service((request) async {
        requests.add(request.url.path);
        await Future<void>.delayed(const Duration(seconds: 40));
        return _ok();
      });
      unawaited(service.start());
      await tester.pump();
      expect(requests, ['/api/v1/health']);
      expect(service.isWaking, isTrue);
      await tester.pump(const Duration(seconds: 39));
      expect(service.isWaking, isTrue);
      await tester.pump(const Duration(seconds: 2));
      expect(service.state, ConnectivityState.online);
      expect(service.isWaking, isFalse);
      expect(requests, hasLength(1), reason: 'one probe, no retry needed');
    });

    _t('without wake settings the normal short timeout applies', (
      tester,
    ) async {
      final service = _service((request) async {
        await Future<void>.delayed(const Duration(seconds: 40));
        return _ok();
      }, wake: false);
      unawaited(service.start());
      await tester.pump(const Duration(seconds: 6));
      expect(service.state, isNot(ConnectivityState.online));
      expect(service.isWaking, isFalse);
    });

    _t('server still answering 503 retries by itself, then gives up '
        'waking after the window', (tester) async {
      var calls = 0;
      final service = _service((request) async {
        calls++;
        return http.Response('booting', 503);
      });
      unawaited(service.start());
      await tester.pump();
      await tester.pump(const Duration(seconds: 1));
      expect(service.state, ConnectivityState.backendUnreachable);
      expect(service.isWaking, isTrue);
      await tester.pump(const Duration(seconds: 30));
      expect(calls, greaterThan(1), reason: 'automatic retries with backoff');
      expect(service.isWaking, isTrue);
      await tester.pump(const Duration(seconds: 61));
      expect(service.isWaking, isFalse);
    });

    _t('a down network interface is never "waking"', (tester) async {
      final service = ConnectivityService(
        client: MockClient((r) async => throw http.ClientException('down')),
        baseUrl: () => 'http://pc.test/api/v1',
        monitor: _DownMonitor(),
        wakeProbeTimeout: apiWakeTimeout,
        wakeWindow: apiWakeGiveUpAfter,
      );
      _live.add(service);
      unawaited(service.start());
      await tester.pump();
      await tester.pump();
      expect(service.state, ConnectivityState.noNetwork);
      expect(service.isWaking, isFalse);
    });
  });

  group('waking UI', () {
    testWidgets('friendly line first, second line after 8 s (EN)', (
      tester,
    ) async {
      await tester.pumpWidget(_host(const Scaffold(body: WakingStatus())));
      expect(find.text('Getting your account ready...'), findsOneWidget);
      expect(find.byKey(const ValueKey('waking-hint')), findsNothing);
      await tester.pump(const Duration(seconds: 7));
      expect(find.byKey(const ValueKey('waking-hint')), findsNothing);
      await tester.pump(const Duration(seconds: 1));
      expect(
        find.text(
          'Waking up the server, this can take up to a minute the first time.',
        ),
        findsOneWidget,
      );
    });

    testWidgets('Arabic copy', (tester) async {
      await tester.pumpWidget(
        _host(const Scaffold(body: WakingStatus()), arabic: true),
      );
      expect(find.text('بنجهّز حسابك...'), findsOneWidget);
      await tester.pump(apiWakeHintAfter);
      expect(find.text(ConnectionStrings.arabic.wakeHint), findsOneWidget);
    });

    _t('gate screen: no Retry while waking, Retry after the window', (
      tester,
    ) async {
      final service = _service((request) async => http.Response('boot', 503));
      unawaited(service.start());
      await tester.pump();
      await tester.pump(const Duration(seconds: 1));
      await tester.pumpWidget(_host(ConnectionLostScreen(service: service)));
      expect(find.byKey(const ValueKey('waking-title')), findsOneWidget);
      expect(find.byKey(const ValueKey('connection-retry')), findsNothing);
      await tester.pump(apiWakeGiveUpAfter + const Duration(seconds: 1));
      expect(find.byKey(const ValueKey('waking-title')), findsNothing);
      expect(find.byKey(const ValueKey('connection-retry')), findsOneWidget);
    });

    _t('splash shows the status only while the first check runs', (
      tester,
    ) async {
      final gate = Completer<http.Response>();
      final service = _service((request) => gate.future);
      unawaited(service.start());
      await tester.pump();
      await tester.pumpWidget(
        _host(SplashScreen(onEnterArena: () {}, connectivity: service)),
      );
      await tester.pump(const Duration(seconds: 2));
      expect(find.byKey(const ValueKey('waking-title')), findsOneWidget);
      gate.complete(_ok());
      await tester.pump();
      await tester.pump();
      expect(find.byKey(const ValueKey('waking-title')), findsNothing);
    });
  });

  group('ApiClient first-request budget', () {
    testWidgets('the first request may take the wake budget; later ones use '
        'the normal timeout', (tester) async {
      final client =
          ApiClient(
              client: MockClient((request) async {
                await Future<void>.delayed(const Duration(seconds: 30));
                return http.Response('{}', 200);
              }),
              baseUrl: 'http://pc.test',
            )
            ..timeout = const Duration(seconds: 5)
            ..wakeTimeout = const Duration(seconds: 60);

      final first = client.get('/ping');
      await tester.pump(const Duration(seconds: 31));
      await first;

      Object? error;
      final second = client.get('/ping').catchError((Object e) {
        error = e;
        return null;
      });
      await tester.pump(const Duration(seconds: 6));
      await tester.pump(const Duration(seconds: 6));
      await tester.pump(const Duration(seconds: 6));
      await tester.pump(const Duration(minutes: 2));
      await second;
      expect(error, isA<ApiException>());
    });
  });
}

class _DownMonitor implements NetworkInterfaceMonitor {
  @override
  Future<bool> isUp() async => false;

  @override
  Stream<bool> get changes => const Stream.empty();
}
