import 'dart:convert';
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:mobile/components/overlays.dart';
import 'package:mobile/core/api_exception.dart';
import 'package:mobile/core/app_controller.dart';
import 'package:mobile/core/app_scope.dart';
import 'package:mobile/core/connectivity_service.dart';
import 'package:mobile/core/offline/offline_store.dart';
import 'package:mobile/core/offline/outbox.dart';
import 'package:mobile/core/token_store.dart';
import 'package:mobile/data/models/user.dart';
import 'package:mobile/data/models/workout_session.dart';
import 'package:mobile/design/app_theme.dart';
import 'package:mobile/features/connection/connection_gate.dart';
import 'package:mobile/features/offline/offline_banner.dart';
import 'package:mobile/features/train/pending_sessions.dart';
import 'package:mobile/features/train/session_draft_store.dart';
import 'package:mobile/features/train/session_history_screen.dart';
import 'package:mobile/features/train/session_log_screen.dart';
import 'package:mobile/localization/app_strings.dart';
import 'package:mobile/localization/offline_strings.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../fake_auth_repository.dart';
import '../fakes.dart';

const _en = OfflineStrings.english;

class _Server {
  bool online = true;
  int? forceStatus;
  final posts = <Map<String, dynamic>>[];

  SocketException get _down => const SocketException(
    'Network is unreachable',
    osError: OSError('Network is unreachable', 101),
  );

  Future<http.Response> api(http.Request request) async {
    if (!online) throw _down;
    final status = forceStatus;
    if (status != null) {
      return http.Response(jsonEncode({'message': 'Bad sets'}), status);
    }
    if (request.method == 'POST' &&
        request.url.path.endsWith('/trainee/sessions')) {
      posts.add(jsonDecode(request.body) as Map<String, dynamic>);
      return http.Response(
        jsonEncode({
          'data': {'id': 55, 'sets': []},
        }),
        201,
      );
    }
    return http.Response('{}', 200);
  }

  Future<http.Response> health(http.Request request) async {
    if (!online) throw _down;
    return http.Response(jsonEncode({'service': 'one-more-rep'}), 200);
  }
}

class _FailingTrain extends FakeTrainRepository {
  int attempts = 0;

  @override
  Future<WorkoutSessionModel> createSession({
    required Object? assignmentId,
    required DateTime startedAt,
    DateTime? completedAt,
    String? notes,
    Object? scheduleEntryId,
    String? clientSessionId,
    required List<Map<String, dynamic>> sets,
  }) async {
    attempts++;
    throw ApiException.failure(NetworkFailureKind.receiveTimeout);
  }
}

AppController _controller(
  _Server server, {
  FakeTrainRepository? train,
  MemorySessionDraftStore? drafts,
  bool signedIn = true,
}) {
  final controller = AppController(
    initialLanguageCode: 'en',
    tokenStore: MemoryTokenStore(),
    auth: FakeAuthRepository(),
    train: train ?? FakeTrainRepository(),
    analytics: FakeAnalyticsRepository(),
    cardio: FakeCardioRepository(),
    progress: FakeProgressRepository(),
    baseUrl: 'http://pc.test:8000',
    httpClient: MockClient(server.api),
    connectivity: ConnectivityService(
      client: MockClient(server.health),
      baseUrl: () => 'http://pc.test:8000/api/v1',
    ),
    offlineStore: MemoryOfflineStore(),
    sessionDrafts: drafts ?? MemorySessionDraftStore(),
  );
  if (signedIn) {
    controller.api.authToken = 'tok';
    controller.user = testUser();
  }
  addTearDown(controller.dispose);
  return controller;
}

Widget _harness(
  AppController controller,
  Widget home, {
  AppStrings strings = AppStrings.english,
}) => AppScope(
  controller: controller,
  child: MaterialApp(
    theme: buildAppTheme(),
    home: AppStringsScope(strings: strings, child: home),
  ),
);

Future<void> _async(WidgetTester tester, Future<void> Function() body) async {
  await tester.runAsync(() async {
    await body();
    await Future<void>.delayed(const Duration(milliseconds: 20));
  });
  await tester.pump();
}

Future<void> _goOffline(WidgetTester tester, AppController controller) =>
    _async(tester, () => controller.connectivity.start());

void main() {
  setUp(() => SharedPreferences.setMockInitialValues({}));
  setUpAll(() async {
    await initializeDateFormatting('en');
    await initializeDateFormatting('ar');
  });

  group('banner decision', () {
    OfflineBannerState state(
      ConnectivityState c, {
      bool waking = false,
      int problems = 0,
      int pending = 0,
    }) => offlineBannerState(
      connectivity: c,
      waking: waking,
      problems: problems,
      pending: pending,
    );

    test('hidden, connecting, offline, problems, syncing', () {
      expect(state(ConnectivityState.online), OfflineBannerState.hidden);
      expect(state(ConnectivityState.checking), OfflineBannerState.hidden);
      expect(
        state(ConnectivityState.backendUnreachable, waking: true),
        OfflineBannerState.connecting,
      );
      expect(
        state(ConnectivityState.noNetwork, problems: 2, pending: 1),
        OfflineBannerState.offline,
      );
      expect(
        state(ConnectivityState.online, problems: 1, pending: 3),
        OfflineBannerState.problems,
      );
      expect(
        state(ConnectivityState.online, pending: 2),
        OfflineBannerState.syncing,
      );
    });

    test('the gate never blocks a signed-in user, still blocks signed out', () {
      for (final s in ConnectivityState.values) {
        expect(ConnectionGate.blocks(s, signedIn: true), isFalse, reason: '$s');
      }
      expect(
        ConnectionGate.blocks(ConnectivityState.noNetwork, signedIn: false),
        isTrue,
      );
      expect(
        ConnectionGate.blocks(
          ConnectivityState.backendUnreachable,
          signedIn: false,
        ),
        isTrue,
      );
      expect(
        ConnectionGate.blocks(ConnectivityState.online, signedIn: false),
        isFalse,
      );
    });
  });

  group('offline workout save', () {
    final assignment = testAssignment();

    Widget launcher(
      AppController controller,
      void Function(WorkoutSessionModel?) onResult,
    ) => _harness(
      controller,
      Builder(
        builder: (context) => Scaffold(
          body: TextButton(
            onPressed: () async => onResult(
              await SessionLogScreen.push(
                context,
                assignment: assignment,
                day: assignment.program.days.first,
              ),
            ),
            child: const Text('open'),
          ),
        ),
      ),
    );

    testWidgets('offline finish queues once; reconnect posts exactly once', (
      tester,
    ) async {
      final server = _Server()..online = false;
      final train = FakeTrainRepository();
      final drafts = MemorySessionDraftStore();
      final controller = _controller(server, train: train, drafts: drafts);
      await _goOffline(tester, controller);
      expect(controller.isKnownOffline, isTrue);

      WorkoutSessionModel? result;
      await tester.pumpWidget(launcher(controller, (r) => result = r));
      await tester.tap(find.text('open'));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 400));

      await tester.tap(find.text('Finish session'));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 100));
      await _async(tester, () async {});
      await tester.pump(const Duration(milliseconds: 400));

      expect(find.text(_en.savedOnPhone), findsOneWidget);
      expect(result?.isPending, isTrue);
      expect(controller.sync.items, hasLength(1));
      expect(train.createdClientSessionIds, isEmpty, reason: 'no wait online');
      expect(server.posts, isEmpty);
      expect(drafts.drafts, isEmpty, reason: 'draft cleared');
      final key = controller.sync.items.single.body['client_session_id'];
      expect(key, result!.clientSessionId);

      // Connection returns: exactly one POST with the same key.
      server.online = true;
      await _async(tester, () => controller.connectivity.retry());
      await _async(tester, () async {});
      expect(server.posts, hasLength(1));
      expect(server.posts.single['client_session_id'], key);
      expect(controller.sync.items, isEmpty);
      // More triggers never resend.
      await _async(tester, () => controller.sync.flush());
      expect(server.posts, hasLength(1));
    });

    testWidgets('connection lost mid-save queues the same create once', (
      tester,
    ) async {
      final server = _Server()..online = false;
      final train = _FailingTrain();
      final controller = _controller(server, train: train);
      // Connectivity has not noticed yet (monitoring not started).
      expect(controller.isKnownOffline, isFalse);

      await tester.pumpWidget(launcher(controller, (_) {}));
      await tester.tap(find.text('open'));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 400));
      await tester.tap(find.text('Finish session'));
      await tester.pump();
      await _async(tester, () async {});
      await tester.pump(const Duration(milliseconds: 400));

      expect(train.attempts, 1);
      expect(controller.sync.items, hasLength(1));
      expect(find.text(_en.savedOnPhone), findsOneWidget);
      final key = controller.sync.items.single.body['client_session_id'];

      server.online = true;
      await _async(tester, () => controller.sync.flush());
      expect(server.posts, hasLength(1));
      expect(server.posts.single['client_session_id'], key);
      expect(controller.sync.items, isEmpty);
    });

    testWidgets('offline "save in progress" keeps only the local draft', (
      tester,
    ) async {
      final server = _Server()..online = false;
      final drafts = MemorySessionDraftStore();
      final controller = _controller(server, drafts: drafts);
      await _goOffline(tester, controller);

      await tester.pumpWidget(launcher(controller, (_) {}));
      await tester.tap(find.text('open'));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 400));
      await tester.tap(find.text('Save in progress'));
      await tester.pump();
      await _async(tester, () async {});

      expect(find.text(_en.draftSavedOnPhone), findsOneWidget);
      expect(controller.sync.items, isEmpty, reason: 'no queue');
      expect(drafts.drafts, hasLength(1));
    });
  });

  group('history and banner', () {
    Future<void> queueSession(AppController controller) {
      final assignment = testAssignment();
      final payload = buildSessionPayload(
        clientSessionId: 'c-1',
        assignmentId: assignment.id,
        startedAt: DateTime.utc(2026, 12, 8, 9),
        completedAt: DateTime.utc(2026, 12, 8, 10),
        sets: [
          buildSetPayload(exerciseId: 501, setNumber: 1, reps: 8, weightKg: 40),
        ],
      );
      return controller.sync.enqueue(
        method: 'POST',
        path: '/trainee/sessions',
        body: payload,
        kind: OutboxKind.sessionCreate,
        meta: {
          'session': pendingSessionSnapshot(
            payload: payload,
            exercisesById: {
              for (final p in assignment.program.days.first.exercises)
                '${p.exerciseId}': p.exercise,
            },
          ),
        },
      );
    }

    testWidgets('history shows a pending session read-only with a badge', (
      tester,
    ) async {
      final server = _Server()..online = false;
      final controller = _controller(server);
      await _goOffline(tester, controller);
      await _async(tester, () => queueSession(controller));

      await tester.pumpWidget(
        _harness(controller, const SessionHistoryScreen()),
      );
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 100));

      expect(
        find.byKey(const ValueKey('session-pending-badge')),
        findsOneWidget,
      );
      expect(find.text(_en.waitingToSync), findsOneWidget);
      expect(find.byTooltip('Edit session'), findsNothing);
      expect(find.byTooltip('Delete session'), findsNothing);
    });

    testWidgets('offline banner with the cached-data time, then hidden', (
      tester,
    ) async {
      final server = _Server()..online = false;
      final controller = _controller(server);
      await tester.pumpWidget(_harness(controller, const OfflineBanner()));
      expect(
        find.byKey(const ValueKey('offline-banner-hidden')),
        findsOneWidget,
      );

      await _goOffline(tester, controller);
      expect(find.text(_en.offlineBanner), findsOneWidget);
      expect(find.byKey(const ValueKey('offline-banner-cached')), findsNothing);

      controller.sync.noteServedFromCache(DateTime(2026, 12, 8, 9, 30));
      await tester.pump();
      expect(find.textContaining('Showing data saved at'), findsOneWidget);

      server.online = true;
      await _async(tester, () => controller.connectivity.retry());
      expect(
        find.byKey(const ValueKey('offline-banner-hidden')),
        findsOneWidget,
      );
    });

    testWidgets('banner shows "Syncing N" while entries wait', (tester) async {
      final server = _Server()..forceStatus = 503;
      final controller = _controller(server);
      await tester.pumpWidget(_harness(controller, const OfflineBanner()));
      await _async(tester, () => queueSession(controller));
      await _async(tester, () async {});
      expect(find.text('Syncing 1…'), findsOneWidget);
      expect(controller.sync.items.single.attempts, 1);
    });

    testWidgets('failed entries: banner, sheet, retry and confirmed discard', (
      tester,
    ) async {
      final server = _Server()..forceStatus = 422;
      final controller = _controller(server);
      await tester.pumpWidget(_harness(controller, const OfflineBanner()));
      await _async(tester, () => queueSession(controller));
      await _async(tester, () async {});

      expect(find.text(_en.couldntSyncOne), findsOneWidget);
      await tester.tap(find.text(_en.couldntSyncOne));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 400));
      expect(find.text(_en.syncSheetTitle), findsOneWidget);
      expect(find.text('Bad sets'), findsOneWidget);
      expect(find.text(_en.retry), findsOneWidget);

      // Discard asks first; cancelling keeps the entry.
      await tester.tap(find.text(_en.discard));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 300));
      expect(find.byType(OmrDialog), findsOneWidget);
      await tester.tap(find.text(_en.cancel));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 300));
      expect(controller.sync.items, hasLength(1));

      await tester.tap(find.text(_en.discard));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 300));
      await tester.tap(
        find.descendant(
          of: find.byType(OmrDialog),
          matching: find.text(_en.discard),
        ),
      );
      await _async(tester, () async {});
      await tester.pump(const Duration(milliseconds: 400));
      expect(controller.sync.items, isEmpty);
      expect(
        find.byKey(const ValueKey('offline-banner-hidden')),
        findsOneWidget,
      );
    });

    test('blocked entry explains the subscription reason', () {
      OutboxItem blocked(String code) => OutboxItem(
        id: '1',
        userId: '7',
        method: 'POST',
        path: '/trainee/sessions',
        body: const {},
        kind: OutboxKind.sessionCreate,
        createdAt: DateTime(2026),
        status: OutboxStatus.blocked,
        lastCode: code,
      );
      expect(
        SyncProblemsList.reasonOf(_en, blocked('subscription_expired')),
        _en.reasonSubscriptionExpired,
      );
      expect(
        SyncProblemsList.reasonOf(
          _en,
          blocked('subscription_feature_required'),
        ),
        _en.reasonFeatureRequired,
      );
    });

    testWidgets('Arabic banner renders RTL copy', (tester) async {
      final server = _Server()..online = false;
      final controller = _controller(server)..setLocale(const Locale('ar'));
      await tester.pumpWidget(
        _harness(controller, const OfflineBanner(), strings: AppStrings.arabic),
      );
      await _goOffline(tester, controller);
      expect(find.text(OfflineStrings.arabic.offlineBanner), findsOneWidget);
    });
  });

  group('privacy', () {
    test('sign-out wipes the read cache but keeps unsynced entries', () async {
      final server = _Server();
      final controller = _controller(server);
      await controller.responseCache.write(7, '/trainee/a', null, {'a': 1});
      await controller.outbox.enqueue(
        userId: 7,
        method: 'POST',
        path: '/trainee/sessions',
        body: {'client_session_id': 'k'},
        kind: OutboxKind.sessionCreate,
      );
      await controller.signOut();
      expect(
        await controller.responseCache.read(7, '/trainee/a', null),
        isNull,
      );
      expect(await controller.outbox.items(7), hasLength(1));
      expect(controller.sync.items, isEmpty, reason: 'signed out sees nothing');
    });

    test('account deletion wipes the cache and the outbox', () async {
      final server = _Server();
      final controller = _controller(server);
      await controller.responseCache.write(7, '/trainee/a', null, {'a': 1});
      await controller.outbox.enqueue(
        userId: 7,
        method: 'POST',
        path: '/trainee/sessions',
        body: {'client_session_id': 'k'},
        kind: OutboxKind.sessionCreate,
      );
      await controller.deleteAccount(password: 'secret');
      expect(
        await controller.responseCache.read(7, '/trainee/a', null),
        isNull,
      );
      expect(await controller.outbox.items(7), isEmpty);
    });

    test('another account never sees or sends the first user queue', () async {
      final server = _Server();
      final controller = _controller(server, signedIn: false);
      await controller.outbox.enqueue(
        userId: 7,
        method: 'POST',
        path: '/trainee/sessions',
        body: {'client_session_id': 'k'},
        kind: OutboxKind.sessionCreate,
      );
      // A different account signs in on the same phone.
      controller.api.authToken = 'other';
      controller.user = User(id: 8, name: 'Other', email: 'o@example.com');
      await controller.sync.userChanged();
      await controller.sync.flush();
      expect(controller.sync.items, isEmpty);
      expect(server.posts, isEmpty);
      expect(await controller.outbox.items(7), hasLength(1));
    });
  });
}
