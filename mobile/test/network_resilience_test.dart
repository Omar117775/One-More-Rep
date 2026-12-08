import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:mobile/components/states.dart';
import 'package:mobile/components/subscription_required.dart';
import 'package:mobile/core/api_client.dart';
import 'package:mobile/core/api_exception.dart';
import 'package:mobile/core/app_controller.dart';
import 'package:mobile/core/app_scope.dart';
import 'package:mobile/core/token_store.dart';
import 'package:mobile/data/models/workout_session.dart';
import 'package:mobile/data/repositories/train_repository.dart';
import 'package:mobile/design/app_theme.dart';
import 'package:mobile/features/train/session_draft_store.dart';
import 'package:mobile/features/train/session_log_screen.dart';
import 'package:mobile/localization/app_strings.dart';

import 'fake_auth_repository.dart';
import 'fake_program_repository.dart';
import 'fakes.dart';

import 'package:mobile/design/app_icons.dart';

http.Response _json(int status, Object body) => http.Response(
  jsonEncode(body),
  status,
  headers: {'content-type': 'application/json'},
);

ApiClient _client(MockClient mock) =>
    ApiClient(client: mock, baseUrl: 'https://x.test/api/v1')
      ..retryBackoff = Duration.zero
      ..timeout = const Duration(milliseconds: 50);

Future<ApiException> _failure(Future<dynamic> call) async {
  try {
    await call;
  } on ApiException catch (e) {
    return e;
  }
  fail('expected ApiException');
}

class _FeatureGatedTrain extends FakeTrainRepository {
  @override
  Future<WorkoutSessionModel> createSession({
    required Object? assignmentId,
    required DateTime startedAt,
    DateTime? completedAt,
    String? notes,
    Object? scheduleEntryId,
    String? clientSessionId,
    required List<Map<String, dynamic>> sets,
  }) async => throw const ApiException.server(
    message: 'Plan lacks feature',
    statusCode: 403,
    code: 'subscription_feature_required',
    feature: 'workout',
  );
}

class _FlakyTrain extends FakeTrainRepository {
  _FlakyTrain({this.failures = 0, this.gate, this.serverError = false});

  final bool serverError;
  int failures;
  Completer<void>? gate;
  int createCalls = 0;
  final List<String?> attemptedKeys = [];
  final List<DateTime> attemptedStarts = [];
  final List<DateTime?> attemptedCompletions = [];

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
    createCalls++;
    attemptedKeys.add(clientSessionId);
    attemptedStarts.add(startedAt);
    attemptedCompletions.add(completedAt);
    if (gate != null) await gate!.future;
    if (failures > 0) {
      failures--;
      // A dropped connection now queues the workout offline (test/offline);
      // a server failure keeps the draft and the form.
      throw serverError
          ? const ApiException.server(message: 'Unavailable', statusCode: 503)
          : ApiException.failure(NetworkFailureKind.noNetwork);
    }
    return super.createSession(
      assignmentId: assignmentId,
      startedAt: startedAt,
      completedAt: completedAt,
      notes: notes,
      scheduleEntryId: scheduleEntryId,
      clientSessionId: clientSessionId,
      sets: sets,
    );
  }
}

AppController _controller(
  FakeTrainRepository train,
  MemorySessionDraftStore drafts,
) {
  final controller = AppController(
    initialLanguageCode: 'en',
    tokenStore: MemoryTokenStore(),
    auth: FakeAuthRepository(),
    train: train,
    sessionDrafts: drafts,
  );
  controller.api.authToken = 'test-token';
  controller.user = testUser();
  return controller;
}

Widget _harness(
  AppController controller,
  Widget home, {
  AppStrings strings = AppStrings.english,
  TextDirection direction = TextDirection.ltr,
}) {
  return AppScope(
    controller: controller,
    child: MaterialApp(
      theme: buildAppTheme(),
      home: Directionality(
        textDirection: direction,
        child: AppStringsScope(strings: strings, child: home),
      ),
    ),
  );
}

Future<void> _settle(WidgetTester tester) async {
  await tester.pump();
  await tester.pump(const Duration(milliseconds: 100));
  await tester.pump(const Duration(milliseconds: 100));
}

void main() {
  group('ApiClient exception mapping', () {
    test('SocketException maps to offline', () async {
      final e = await _failure(
        _client(
          MockClient((_) async => throw const SocketException('no route')),
        ).post('/x'),
      );
      expect(e.isNetwork, isTrue);
      expect(e.networkKind, NetworkFailureKind.noNetwork);
    });

    test('TimeoutException and a slow server map to timeout', () async {
      final thrown = await _failure(
        _client(MockClient((_) async => throw TimeoutException('t')))
            .post('/x'),
      );
      expect(thrown.networkKind, NetworkFailureKind.receiveTimeout);

      final slow = await _failure(
        _client(
          MockClient((_) async {
            await Future<void>.delayed(const Duration(milliseconds: 300));
            return _json(200, {});
          }),
        ).post('/x'),
      );
      expect(slow.networkKind, NetworkFailureKind.receiveTimeout);
    });

    test('HandshakeException maps to tls', () async {
      final e = await _failure(
        _client(
          MockClient((_) async => throw const HandshakeException('bad cert')),
        ).post('/x'),
      );
      expect(e.networkKind, NetworkFailureKind.tls);
    });

    test('invalid JSON on a 2xx maps to badResponse', () async {
      final e = await _failure(
        _client(
          MockClient((_) async => http.Response('<html>portal</html>', 200)),
        ).post('/x'),
      );
      expect(e.isNetwork, isTrue);
      expect(e.networkKind, NetworkFailureKind.badResponse);
    });

    test('server errors stay server errors', () async {
      final e = await _failure(
        _client(MockClient((_) async => _json(500, {'message': 'boom'})))
            .get('/x'),
      );
      expect(e.isNetwork, isFalse);
      expect(e.statusCode, 500);
    });

    test('every kind has a recognisable fallback message', () {
      for (final kind in NetworkFailureKind.values) {
        expect(
          networkKindOfMessage(ApiException.failure(kind).message),
          isNotNull,
        );
      }
      expect(networkKindOfMessage('Validation failed'), isNull);
    });
  });

  group('retry policy', () {
    test('GET is retried exactly once and then succeeds', () async {
      var calls = 0;
      final client = _client(
        MockClient((_) async {
          calls++;
          if (calls == 1) throw const SocketException('flaky');
          return _json(200, {'ok': true});
        }),
      );
      expect(await client.get('/x'), {'ok': true});
      expect(calls, 2);
    });

    test('GET gives up after one retry', () async {
      var calls = 0;
      final client = _client(
        MockClient((_) async {
          calls++;
          throw const SocketException('down');
        }),
      );
      await _failure(client.get('/x'));
      expect(calls, 2);
    });

    test('GET does not retry server errors or TLS failures', () async {
      var calls = 0;
      await _failure(
        _client(
          MockClient((_) async {
            calls++;
            return _json(500, {'message': 'x'});
          }),
        ).get('/x'),
      );
      expect(calls, 1);
      await _failure(
        _client(
          MockClient((_) async {
            calls++;
            throw const HandshakeException('x');
          }),
        ).get('/x'),
      );
      expect(calls, 2);
    });

    test('POST, PATCH and DELETE are never retried', () async {
      var calls = 0;
      final client = _client(
        MockClient((_) async {
          calls++;
          throw const SocketException('down');
        }),
      );
      await _failure(client.post('/x', body: {}));
      await _failure(client.patch('/x', body: {}));
      await _failure(client.delete('/x'));
      expect(calls, 3);
    });
  });

  group('network error state', () {
    testWidgets('renders offline copy and Retry, distinct from server errors', (
      tester,
    ) async {
      var retries = 0;
      await tester.pumpWidget(
        _harness(
          _controller(FakeTrainRepository(), MemorySessionDraftStore()),
          Scaffold(
            body: OmrErrorPanel(
              message: ApiException.failure(NetworkFailureKind.noNetwork)
                  .message,
              onRetry: () => retries++,
            ),
          ),
        ),
      );
      expect(find.text('No connection'), findsOneWidget);
      expect(find.byIcon(AppIcons.offline), findsOneWidget);
      await tester.tap(find.text('Retry'));
      expect(retries, 1);

      await tester.pumpWidget(
        _harness(
          _controller(FakeTrainRepository(), MemorySessionDraftStore()),
          const Scaffold(body: OmrErrorPanel(message: 'Server exploded')),
        ),
      );
      expect(find.text('Server exploded'), findsOneWidget);
      expect(find.text('No connection'), findsNothing);
    });

    testWidgets('timeout copy is localized in Arabic under RTL', (
      tester,
    ) async {
      await tester.pumpWidget(
        _harness(
          _controller(FakeTrainRepository(), MemorySessionDraftStore()),
          Scaffold(
            body: OmrErrorPanel(
              message: ApiException.failure(NetworkFailureKind.receiveTimeout)
                  .message,
              onRetry: () {},
            ),
          ),
          strings: AppStrings.arabic,
          direction: TextDirection.rtl,
        ),
      );
      expect(find.text(AppStrings.arabic.networkTimeoutTitle), findsOneWidget);
      expect(find.text(AppStrings.arabic.retry), findsOneWidget);
    });
  });

  group('session draft', () {
    final program = fakeProgram(
      exercises: [
        fakeProgramExercise(id: 1, name: 'Bench', sets: 1, repsMin: 8),
      ],
    );

    Widget screen(AppController c) => _harness(
      c,
      SessionLogScreen(
        assignment: program.assignment!,
        day: program.days.first,
      ),
    );

    testWidgets(
      'server failure keeps input, persists a draft, restores it and clears on success',
      (tester) async {
        final drafts = MemorySessionDraftStore();
        final train = _FlakyTrain(failures: 1, serverError: true);
        final controller = _controller(train, drafts);

        await tester.pumpWidget(screen(controller));
        await _settle(tester);
        await tester.enterText(find.byType(TextField).at(0), '77');
        await tester.tap(find.text('Finish session'));
        await _settle(tester);

        // Input kept, non-destructive error shown, draft persisted.
        expect(find.text('77'), findsOneWidget);
        expect(find.text(AppStrings.english.saveSessionFailed), findsOneWidget);
        expect(drafts.drafts, hasLength(1));
        expect(
          drafts.drafts.values.single.exercises.values.single.first.weight,
          '77',
        );

        // Leave the screen and reopen: restore prompt, then restore.
        await tester.pumpWidget(const SizedBox());
        await tester.pumpWidget(screen(controller));
        await _settle(tester);
        expect(find.text('Restore unsent workout?'), findsOneWidget);
        await tester.tap(find.text('Restore'));
        await _settle(tester);
        expect(find.text('77'), findsOneWidget);

        // Successful submit clears the draft.
        await tester.tap(find.text('Finish session'));
        await _settle(tester);
        expect(train.lastCreatedSets, isNotNull);
        expect(train.lastCreatedSets!.first['weight_kg'], 77);
        expect(drafts.drafts, isEmpty);
      },
    );

    testWidgets(
      'subscription_feature_required keeps sets and draft and shows the panel',
      (tester) async {
        final drafts = MemorySessionDraftStore();
        final controller = _controller(_FeatureGatedTrain(), drafts);
        await tester.pumpWidget(screen(controller));
        await _settle(tester);
        await tester.enterText(find.byType(TextField).at(0), '77');
        await tester.tap(find.text('Finish session'));
        await _settle(tester);

        expect(find.byType(SubscriptionFeatureRequiredPanel), findsOneWidget);
        expect(find.text('View plans'), findsOneWidget);
        expect(find.text('77'), findsOneWidget);
        expect(drafts.drafts, hasLength(1));
      },
    );

    testWidgets('client_session_id is stable across retry and draft restore, '
        'and a new draft gets a new key', (tester) async {
      final drafts = MemorySessionDraftStore();
      final train = _FlakyTrain(failures: 2, serverError: true);
      final controller = _controller(train, drafts);

      await tester.pumpWidget(screen(controller));
      await _settle(tester);
      await tester.enterText(find.byType(TextField).at(0), '77');
      await tester.tap(find.text('Finish session'));
      await _settle(tester);
      // Persisted inside the draft.
      final key = drafts.drafts.values.single.clientSessionId;
      expect(key, isNotNull);
      expect(train.attemptedKeys, [key]);

      // Manual retry re-sends the same key.
      await tester.tap(find.text('Finish session'));
      await _settle(tester);
      expect(train.attemptedKeys, [key, key]);

      // Reopen + restore: same key again; success clears the draft.
      await tester.pumpWidget(const SizedBox());
      await tester.pumpWidget(screen(controller));
      await _settle(tester);
      await tester.tap(find.text('Restore'));
      await _settle(tester);
      await tester.tap(find.text('Finish session'));
      await _settle(tester);
      expect(train.attemptedKeys, [key, key, key]);
      expect(drafts.drafts, isEmpty);

      // A brand-new draft gets a different key.
      await tester.pumpWidget(const SizedBox());
      await tester.pumpWidget(screen(controller));
      await _settle(tester);
      await tester.tap(find.text('Finish session'));
      await _settle(tester);
      expect(train.attemptedKeys, hasLength(4));
      expect(train.attemptedKeys.last, isNot(key));
    });

    // Regression QA-1117-04: started_at was set at save time, so it always
    // equalled completed_at and the workout duration was lost.
    testWidgets('started_at is when the workout opened and survives restore', (
      tester,
    ) async {
      final drafts = MemorySessionDraftStore();
      final train = _FlakyTrain(failures: 1);
      final controller = _controller(train, drafts);

      await tester.pumpWidget(screen(controller));
      await _settle(tester);
      await tester.runAsync(
        () => Future<void>.delayed(const Duration(milliseconds: 1100)),
      );
      await tester.enterText(find.byType(TextField).at(0), '77');
      await tester.tap(find.text('Finish session'));
      await _settle(tester);

      final firstStart = train.attemptedStarts.single;
      final firstEnd = train.attemptedCompletions.single!;
      expect(
        firstEnd.difference(firstStart),
        greaterThanOrEqualTo(const Duration(seconds: 1)),
      );
      expect(drafts.drafts.values.single.startedAt, firstStart);

      // Reopen later and restore: the original start time is kept.
      await tester.pumpWidget(const SizedBox());
      await tester.runAsync(
        () => Future<void>.delayed(const Duration(milliseconds: 1100)),
      );
      await tester.pumpWidget(screen(controller));
      await _settle(tester);
      await tester.tap(find.text('Restore'));
      await _settle(tester);
      await tester.tap(find.text('Finish session'));
      await _settle(tester);

      expect(train.attemptedStarts, hasLength(2));
      expect(train.attemptedStarts.last, firstStart);
      expect(train.attemptedCompletions.last!.isAfter(firstEnd), isTrue);
    });

    test('draft encodes started_at and still decodes legacy drafts', () {
      final start = DateTime.utc(2026, 11, 17, 23, 41, 5);
      final decoded = SessionDraft.decode(
        SessionDraft(
          notes: 'n',
          exercises: const {},
          clientSessionId: 'k',
          startedAt: start,
        ).encode(),
      );
      expect(decoded!.startedAt, start);
      expect(decoded.clientSessionId, 'k');

      final legacy = SessionDraft.decode(
        '{"v":1,"client_session_id":"k","notes":"","exercises":{}}',
      );
      expect(legacy, isNotNull);
      expect(legacy!.startedAt, isNull);
    });

    test(
      'create treats a 200 as success and sends the key; PATCH has none',
      () async {
        final bodies = <String, Map<String, dynamic>>{};
        final repo = ApiTrainRepository(
          _client(
            MockClient((request) async {
              bodies[request.method] =
                  jsonDecode(request.body) as Map<String, dynamic>;
              return _json(200, {
                'data': {'id': 5, 'sets': []},
              });
            }),
          ),
        );
        final created = await repo.createSession(
          assignmentId: 1,
          startedAt: DateTime.utc(2026, 11, 1),
          clientSessionId: 'abc',
          sets: const [],
        );
        expect(created.id, 5);
        expect(bodies['POST']!['client_session_id'], 'abc');

        await repo.updateSession(5, notes: 'x', sets: const []);
        expect(bodies['PATCH']!.containsKey('client_session_id'), isFalse);
      },
    );

    testWidgets('Discard removes the stored draft', (tester) async {
      final drafts = MemorySessionDraftStore();
      final controller = _controller(_FlakyTrain(failures: 1), drafts);
      await tester.pumpWidget(screen(controller));
      await _settle(tester);
      await tester.enterText(find.byType(TextField).at(0), '55');
      await tester.tap(find.text('Finish session'));
      await _settle(tester);
      expect(drafts.drafts, hasLength(1));

      await tester.pumpWidget(const SizedBox());
      await tester.pumpWidget(screen(controller));
      await _settle(tester);
      await tester.tap(find.text('Discard'));
      await _settle(tester);
      expect(drafts.drafts, isEmpty);
    });

    testWidgets(
      'Retry in the banner resubmits and no double submit while pending',
      (tester) async {
        final gate = Completer<void>();
        final train = _FlakyTrain(gate: gate);
        final controller = _controller(train, MemorySessionDraftStore());
        await tester.pumpWidget(screen(controller));
        await _settle(tester);

        await tester.tap(find.text('Finish session'));
        await tester.pump();
        // Both buttons are disabled while the request is in flight.
        final saveDraft = tester.widget<OutlinedButton>(
          find.widgetWithText(OutlinedButton, AppStrings.english.saveDraft),
        );
        expect(saveDraft.onPressed, isNull);
        expect(find.byType(CircularProgressIndicator), findsOneWidget);
        await tester.tap(find.byType(FilledButton), warnIfMissed: false);
        await tester.pump();
        expect(train.createCalls, 1);

        gate.complete();
        await _settle(tester);
        expect(train.createCalls, 1);
      },
    );
  });

  group('401 handling', () {
    test('concurrent 401s sign out once, do not retry, keep nothing', () async {
      var calls = 0;
      final store = MemoryTokenStore('tok');
      final controller = AppController(
        initialLanguageCode: 'en',
        tokenStore: store,
        auth: FakeAuthRepository(),
        train: FakeTrainRepository(),
        baseUrl: 'https://x.test/api/v1',
        httpClient: MockClient((_) async {
          calls++;
          return _json(401, {'message': 'Unauthenticated.'});
        }),
      );
      controller.api.authToken = 'tok';
      controller.user = testUser();
      var notifications = 0;
      controller.addListener(() => notifications++);

      await Future.wait([
        _failure(controller.api.get('/a')),
        _failure(controller.api.get('/b')),
        _failure(controller.api.post('/c', body: {})),
      ]);
      await Future<void>.delayed(Duration.zero);

      expect(calls, 3); // no GET retry on 401
      expect(notifications, 1); // routed to sign-in once
      expect(controller.sessionExpired, isTrue);
      expect(controller.user, isNull);
      expect(controller.api.authToken, isNull);
      expect(store.token, isNull);

      // A later request without a token never re-triggers the handler.
      await _failure(controller.api.get('/d'));
      expect(notifications, 1);
    });
  });
}
