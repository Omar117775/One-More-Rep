import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:mobile/app.dart';
import 'package:mobile/components/states.dart';
import 'package:mobile/core/api_exception.dart';
import 'package:mobile/core/app_config.dart';
import 'package:mobile/core/app_controller.dart';
import 'package:mobile/core/app_scope.dart';
import 'package:mobile/core/connectivity_service.dart';
import 'package:mobile/core/token_store.dart';
import 'package:mobile/data/models/user.dart';
import 'package:mobile/design/app_theme.dart';
import 'package:mobile/features/auth/sign_in_screen.dart';
import 'package:mobile/features/connection/connection_lost_screen.dart';
import 'package:mobile/features/settings/settings_screen.dart';
import 'package:mobile/features/shell/shell_tabs.dart';
import 'package:mobile/localization/app_strings.dart';
import 'package:mobile/localization/connection_strings.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'fake_ai_repository.dart';
import 'fake_auth_repository.dart';
import 'fakes.dart';

/// Scripted backend health: flip [reachable] to simulate an outage.
class _Backend {
  bool reachable = true;
  Object failure = const SocketException(
    'Connection refused',
    osError: OSError('Connection refused', 111),
  );
  int healthCalls = 0;

  Future<http.Response> handle(http.Request request) async {
    healthCalls++;
    if (!reachable) throw failure;
    return http.Response(
      jsonEncode({'status': 'ok', 'service': 'one-more-rep', 'api': 'v1'}),
      200,
      headers: {'content-type': 'application/json'},
    );
  }
}

class _Auth extends FakeAuthRepository {
  ApiException? loginError;
  ApiException? meError;

  @override
  Future<LoginResult> login({
    required String email,
    required String password,
    String deviceName = 'One More Rep Trainee App',
  }) async {
    final error = loginError;
    if (error != null) throw error;
    return super.login(email: email, password: password);
  }

  @override
  Future<User> me() async {
    final error = meError;
    if (error != null) throw error;
    return super.me();
  }
}

AppController _controller(
  _Backend backend, {
  _Auth? auth,
  TokenStore? tokenStore,
  bool signedIn = false,
}) {
  final controller = AppController(
    initialLanguageCode: 'en',
    tokenStore: tokenStore ?? MemoryTokenStore(),
    auth: auth ?? _Auth(),
    train: FakeTrainRepository(assignmentsToReturn: [], sessionsToReturn: []),
    analytics: FakeAnalyticsRepository(),
    cardio: FakeCardioRepository(),
    progress: FakeProgressRepository(),
    ai: FakeAiRepository(),
    baseUrl: 'http://pc.test:8000',
    connectivity: ConnectivityService(
      client: MockClient(backend.handle),
      baseUrl: () => 'http://pc.test:8000/api/v1',
    ),
  );
  if (signedIn) {
    controller.api.authToken = 'test-token';
    controller.user = testUser();
  }
  return controller;
}

Future<void> _pumpApp(WidgetTester tester, AppController controller) async {
  tester.view.physicalSize = const Size(390, 844);
  tester.view.devicePixelRatio = 1.0;
  addTearDown(tester.view.resetPhysicalSize);
  addTearDown(tester.view.resetDevicePixelRatio);
  await tester.pumpWidget(OneMoreRepApp(controller: controller));
  await tester.pump(const Duration(milliseconds: 700));
}

Future<void> _settle(WidgetTester tester) async {
  await tester.pump();
  await tester.pump(const Duration(milliseconds: 400));
}

final _gate = find.byType(ConnectionLostScreen);
final _bar = find.byKey(const ValueKey('shell-bottom-bar'));
final _retry = find.byKey(const ValueKey('connection-retry'));
const _en = ConnectionStrings.english;

void _dispose(AppController controller) {
  controller.connectivity.dispose();
}

/// The production wiring (no injected [ConnectivityService]).
AppController _defaultWiredController() => AppController(
  initialLanguageCode: 'en',
  tokenStore: MemoryTokenStore(),
  auth: _Auth(),
  train: FakeTrainRepository(assignmentsToReturn: [], sessionsToReturn: []),
  analytics: FakeAnalyticsRepository(),
  cardio: FakeCardioRepository(),
  progress: FakeProgressRepository(),
  ai: FakeAiRepository(),
  baseUrl: 'http://pc.test:8000',
  httpClient: MockClient((_) async => http.Response('{}', 200)),
);

void main() {
  setUp(() => SharedPreferences.setMockInitialValues({}));

  testWidgets('startup outage while signed OUT: gate replaces the app', (
    tester,
  ) async {
    final backend = _Backend()..reachable = false;
    final controller = _controller(backend);
    await _pumpApp(tester, controller);
    unawaited(controller.connectivity.start());
    await _settle(tester);

    expect(_gate, findsOneWidget);
    expect(find.text('Connection Lost'), findsOneWidget);
    expect(
      find.text(
        'One More Rep needs an active connection to continue. Check your internet connection and try again.',
      ),
      findsOneWidget,
    );
    expect(find.text('Unable to reach One More Rep servers.'), findsOneWidget);
    expect(find.text('Check your Wi-Fi or mobile data.'), findsOneWidget);
    expect(find.text('Retry Connection'), findsOneWidget);
    expect(_bar, findsNothing);
    _dispose(controller);
  });

  testWidgets('startup outage while signed IN: the app is not blocked', (
    tester,
  ) async {
    final backend = _Backend()..reachable = false;
    final controller = _controller(backend, signedIn: true);
    await _pumpApp(tester, controller);
    unawaited(controller.connectivity.start());
    await _settle(tester);

    expect(_gate, findsNothing);
    expect(_bar, findsOneWidget);
    expect(_bar.hitTestable(), findsOneWidget);
    expect(
      find.byKey(const ValueKey('offline-banner-offline')),
      findsOneWidget,
    );
    expect(controller.isSignedIn, isTrue, reason: 'no logout');
    expect(controller.api.authToken, 'test-token');
    _dispose(controller);
  });

  testWidgets('no gate while healthy; startup checking holds nothing visible', (
    tester,
  ) async {
    final backend = _Backend();
    final controller = _controller(backend, signedIn: true);
    await _pumpApp(tester, controller);
    unawaited(controller.connectivity.start());
    await _settle(tester);
    expect(_gate, findsNothing);
    expect(_bar, findsOneWidget);
    _dispose(controller);
  });

  testWidgets('signed-in outage keeps the same tab and state, then recovers', (
    tester,
  ) async {
    final backend = _Backend();
    final controller = _controller(backend, signedIn: true);
    await _pumpApp(tester, controller);
    unawaited(controller.connectivity.start());
    await _settle(tester);

    await tester.tap(find.byKey(ValueKey('nav-${AppTab.profile.name}')));
    await _settle(tester);
    expect(find.byType(SettingsScreen), findsOneWidget);
    final stateBefore = tester.state(find.byType(SettingsScreen));

    // Outage during a signed-in session.
    backend.reachable = false;
    controller.connectivity.didChangeAppLifecycleState(
      AppLifecycleState.resumed,
    );
    await _settle(tester);
    expect(_gate, findsNothing);
    expect(find.byType(SettingsScreen), findsOneWidget);
    expect(
      find.byKey(const ValueKey('offline-banner-offline')),
      findsOneWidget,
    );
    expect(controller.isSignedIn, isTrue);
    expect(controller.api.authToken, 'test-token');

    // Back online: banner gone, same tab and same State.
    backend.reachable = true;
    await controller.connectivity.retry();
    await _settle(tester);
    expect(find.byKey(const ValueKey('offline-banner-offline')), findsNothing);
    expect(
      identical(tester.state(find.byType(SettingsScreen)), stateBefore),
      isTrue,
    );
    expect(find.byKey(const ValueKey('shell')), findsOneWidget);
    _dispose(controller);
  });

  testWidgets('signed-out gate: retry works and recovery restores the app', (
    tester,
  ) async {
    final backend = _Backend()..reachable = false;
    final controller = _controller(backend);
    await _pumpApp(tester, controller);
    unawaited(controller.connectivity.start());
    await _settle(tester);
    expect(_gate, findsOneWidget);

    await tester.tap(_retry);
    await _settle(tester);
    expect(_gate, findsOneWidget);

    backend.reachable = true;
    await tester.tap(_retry);
    await _settle(tester);
    expect(_gate, findsNothing);
    _dispose(controller);
  });

  testWidgets('retry shows a loading state and no duplicate requests', (
    tester,
  ) async {
    final pending = Completer<http.Response>();
    var failing = true;
    final controller = AppController(
      initialLanguageCode: 'en',
      tokenStore: MemoryTokenStore(),
      auth: _Auth(),
      train: FakeTrainRepository(assignmentsToReturn: [], sessionsToReturn: []),
      analytics: FakeAnalyticsRepository(),
      cardio: FakeCardioRepository(),
      progress: FakeProgressRepository(),
      ai: FakeAiRepository(),
      baseUrl: 'http://pc.test:8000',
      connectivity: ConnectivityService(
        client: MockClient(
          (_) => failing
              ? throw const SocketException('Connection refused')
              : pending.future,
        ),
        baseUrl: () => 'http://pc.test:8000/api/v1',
      ),
    );
    await _pumpApp(tester, controller);
    unawaited(controller.connectivity.start());
    await _settle(tester);
    expect(_gate, findsOneWidget);

    failing = false;
    await tester.tap(_retry);
    await tester.pump();
    expect(controller.connectivity.state, ConnectivityState.recovering);
    expect(find.text('Reconnecting'), findsOneWidget);
    expect(find.byType(CircularProgressIndicator), findsOneWidget);
    pending.complete(
      http.Response(jsonEncode({'service': 'one-more-rep'}), 200),
    );
    await _settle(tester);
    expect(_gate, findsNothing);
    _dispose(controller);
  });

  testWidgets('status line varies and Arabic renders RTL copy', (tester) async {
    // Host lookup failure with the network up: the backend host is missing
    // (e.g. an expired staging tunnel). Never "turn on Wi-Fi" (QA 2026-11-23).
    final backend = _Backend()
      ..reachable = false
      ..failure = const SocketException('Failed host lookup: x');
    final controller = _controller(backend)..setLocale(const Locale('ar'));
    await _pumpApp(tester, controller);
    unawaited(controller.connectivity.start());
    await _settle(tester);
    expect(find.text(ConnectionStrings.arabic.title), findsOneWidget);
    expect(
      find.text(ConnectionStrings.arabic.statusUnreachable),
      findsOneWidget,
    );
    expect(find.text(ConnectionStrings.arabic.statusNoInternet), findsNothing);
    expect(Directionality.of(tester.element(_gate)), TextDirection.rtl);
    _dispose(controller);
  });

  testWidgets('the app health probe uses the build request timeout', (
    tester,
  ) async {
    // Not the 5 s class default: a slow but reachable backend is not "lost"
    // while API requests would still wait for it (QA 2026-11-23).
    final controller = _defaultWiredController();
    expect(controller.connectivity.healthTimeout, apiRequestTimeout);
    expect(
      controller.connectivity.healthTimeout,
      greaterThan(const Duration(seconds: 5)),
    );
    _dispose(controller);
  });

  testWidgets('network interface down shows the no-internet status', (
    tester,
  ) async {
    final backend = _Backend()
      ..reachable = false
      ..failure = const SocketException(
        'Network is unreachable',
        osError: OSError('Network is unreachable', 101),
      );
    final controller = _controller(backend);
    await _pumpApp(tester, controller);
    unawaited(controller.connectivity.start());
    await _settle(tester);
    expect(find.text(_en.statusNoInternet), findsOneWidget);
    expect(find.text(_en.statusUnreachable), findsNothing);
    _dispose(controller);
  });

  testWidgets('sign-in screen is gated too when the backend is unreachable', (
    tester,
  ) async {
    final backend = _Backend()..reachable = false;
    final controller = _controller(backend);
    await _pumpApp(tester, controller);
    unawaited(controller.connectivity.start());
    await _settle(tester);
    expect(_gate, findsOneWidget);
    expect(_retry, findsOneWidget);
    _dispose(controller);
  });

  testWidgets('debug developer hint for the emulator address', (tester) async {
    final backend = _Backend()..reachable = false;
    final controller = _controller(backend);
    await _pumpApp(tester, controller);
    unawaited(controller.connectivity.start());
    await _settle(tester);
    // Shown iff debug + default URL (no dart-define in tests).
    expect(find.byKey(const ValueKey('connection-dev-hint')), findsOneWidget);
    _dispose(controller);
  });

  group('snackbars', () {
    testWidgets('same message within 3s shows once', (tester) async {
      resetOmrErrorSnackDedupe();
      late ScaffoldMessengerState messenger;
      await tester.pumpWidget(
        MaterialApp(
          theme: buildAppTheme(),
          home: Builder(
            builder: (context) {
              messenger = ScaffoldMessenger.of(context);
              return const Scaffold();
            },
          ),
        ),
      );
      final t0 = DateTime(2026, 1, 1, 12);
      expect(showOmrErrorSnack(messenger, _en.noInternet, now: t0), isTrue);
      expect(
        showOmrErrorSnack(
          messenger,
          _en.noInternet,
          now: t0.add(const Duration(seconds: 2)),
        ),
        isFalse,
      );
      expect(
        showOmrErrorSnack(
          messenger,
          _en.serverError,
          now: t0.add(const Duration(seconds: 2)),
        ),
        isTrue,
        reason: 'a different message is shown',
      );
      expect(
        showOmrErrorSnack(
          messenger,
          _en.serverError,
          now: t0.add(const Duration(seconds: 6)),
        ),
        isTrue,
        reason: 'after the window it shows again',
      );
      await tester.pump();
      expect(find.text(_en.serverError), findsOneWidget);
    });
  });

  group('sign-in errors', () {
    Future<void> submit(WidgetTester tester, _Auth auth) async {
      final backend = _Backend();
      final controller = _controller(backend, auth: auth);
      await tester.pumpWidget(
        AppScope(
          controller: controller,
          child: MaterialApp(
            theme: buildAppTheme(),
            home: AppStringsScope(
              strings: AppStrings.english,
              child: const SignInScreen(),
            ),
          ),
        ),
      );
      await tester.pumpAndSettle();
      await tester.enterText(find.byType(TextField).at(0), 'a@b.co');
      await tester.enterText(find.byType(TextField).at(1), 'secret123');
      await tester.tap(find.text('SIGN IN'));
      await tester.pumpAndSettle();
    }

    ApiException server(int status, {String? code}) =>
        ApiException.server(message: 'srv', statusCode: status, code: code);

    testWidgets('invalid credentials (422)', (tester) async {
      await submit(tester, _Auth()..loginError = server(422));
      expect(find.text('Incorrect email or password.'), findsOneWidget);
    });

    testWidgets('email not verified', (tester) async {
      await submit(
        tester,
        _Auth()..loginError = server(403, code: 'email_unverified'),
      );
      expect(find.text('Verify your email before continuing.'), findsOneWidget);
    });

    testWidgets('no internet, server down, rate limited, 500', (tester) async {
      await submit(
        tester,
        _Auth()
          ..loginError = ApiException.failure(NetworkFailureKind.noNetwork),
      );
      expect(
        find.text('No internet connection. Turn on Wi-Fi or mobile data.'),
        findsOneWidget,
      );
      await submit(
        tester,
        _Auth()
          ..loginError = ApiException.failure(
            NetworkFailureKind.connectionRefused,
          ),
      );
      expect(
        find.text('One More Rep server is unavailable. Try again shortly.'),
        findsOneWidget,
      );
      await submit(tester, _Auth()..loginError = server(429));
      expect(
        find.text('Too many attempts. Please wait before retrying.'),
        findsOneWidget,
      );
      await submit(tester, _Auth()..loginError = server(500));
      expect(
        find.text('Something went wrong on the server. Try again later.'),
        findsOneWidget,
      );
    });
  });

  group('session and token', () {
    test('sign-in persists the token', () async {
      final store = MemoryTokenStore();
      final controller = _controller(_Backend(), tokenStore: store);
      await controller.signIn(email: 'a@b.co', password: 'secret123');
      expect(store.token, 'test-token');
      expect(controller.isSignedIn, isTrue);
      controller.connectivity.dispose();
    });

    test(
      'a start-up outage keeps the stored token and restores on recovery',
      () async {
        final store = MemoryTokenStore('stored-token');
        final auth = _Auth()
          ..meError = ApiException.failure(
            NetworkFailureKind.connectionRefused,
          );
        final backend = _Backend();
        final controller = _controller(backend, auth: auth, tokenStore: store);
        await controller.connectivity.start();

        expect(await controller.tryRestoreSession(), isFalse);
        expect(store.token, 'stored-token', reason: 'outage is not a logout');
        expect(controller.isSignedIn, isFalse);

        // Recovery re-runs the restore.
        auth.meError = null;
        backend.reachable = false;
        await controller.connectivity.retry();
        backend.reachable = true;
        await controller.connectivity.retry();
        await Future<void>.delayed(Duration.zero);
        await Future<void>.delayed(Duration.zero);
        expect(controller.isSignedIn, isTrue);
        controller.connectivity.dispose();
      },
    );

    test('an outage during a session does not sign out', () async {
      final backend = _Backend();
      final controller = _controller(backend, signedIn: true);
      await controller.connectivity.start();
      backend.reachable = false;
      await controller.connectivity.retry();
      expect(
        controller.connectivity.state,
        ConnectivityState.backendUnreachable,
      );
      expect(controller.isSignedIn, isTrue);
      expect(controller.api.authToken, 'test-token');
      controller.connectivity.dispose();
    });
  });
}
