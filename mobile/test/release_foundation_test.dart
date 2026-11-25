import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:mobile/core/api_client.dart';
import 'package:mobile/core/api_exception.dart';
import 'package:mobile/core/app_config.dart';
import 'package:mobile/core/app_controller.dart';
import 'package:mobile/core/app_scope.dart';
import 'package:mobile/core/token_store.dart';
import 'package:mobile/design/app_theme.dart';
import 'package:mobile/features/auth/sign_in_screen.dart';
import 'package:mobile/features/library/api_exercise_repository.dart';
import 'package:mobile/features/library/exercise.dart';
import 'package:mobile/localization/app_strings.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'fake_auth_repository.dart';
import 'fakes.dart';

http.Response _json(int status, Object body) => http.Response(
  jsonEncode(body),
  status,
  headers: {'content-type': 'application/json'},
);

void main() {
  group('resolveApiBaseUrl', () {
    test('release requires an https URL', () {
      expect(
        resolveApiBaseUrl(
          defined: 'https://api.example.com/api/v1/',
          isRelease: true,
          isWeb: false,
        ),
        'https://api.example.com/api/v1',
      );
      for (final bad in [
        '',
        'http://api.example.com/api/v1',
        'api.example.com',
        'https://user:pass@api.example.com/api/v1',
        'https://api.example.com/api/v1?x=1',
        'https://api.example.com/api/v1#frag',
      ]) {
        expect(
          () => resolveApiBaseUrl(defined: bad, isRelease: true, isWeb: false),
          throwsA(isA<ApiConfigException>()),
          reason: bad,
        );
      }
    });

    test('debug falls back to local dev URLs and accepts overrides', () {
      expect(
        resolveApiBaseUrl(defined: '', isRelease: false, isWeb: false),
        'http://10.0.2.2:8000/api/v1',
      );
      expect(
        resolveApiBaseUrl(defined: '', isRelease: false, isWeb: true),
        'http://127.0.0.1:8000/api/v1',
      );
      expect(
        resolveApiBaseUrl(
          defined: 'http://192.168.1.5:8000/api/v1',
          isRelease: false,
          isWeb: false,
        ),
        'http://192.168.1.5:8000/api/v1',
      );
    });
  });

  group('token migration', () {
    test(
      'moves a legacy SharedPreferences token into secure storage',
      () async {
        SharedPreferences.setMockInitialValues({
          legacyTokenPrefsKey: 'old-token',
        });
        final store = MemoryTokenStore();

        expect(await readTokenWithMigration(store), 'old-token');
        expect(store.token, 'old-token');
        final prefs = await SharedPreferences.getInstance();
        expect(prefs.containsKey(legacyTokenPrefsKey), isFalse);
      },
    );

    test('keeps the secure token and still deletes the legacy copy', () async {
      SharedPreferences.setMockInitialValues({legacyTokenPrefsKey: 'old'});
      final store = MemoryTokenStore('new');

      expect(await readTokenWithMigration(store), 'new');
      expect(
        (await SharedPreferences.getInstance()).getString(legacyTokenPrefsKey),
        isNull,
      );
    });

    test('deletes the legacy token even when secure storage fails', () async {
      SharedPreferences.setMockInitialValues({legacyTokenPrefsKey: 'old'});

      await expectLater(
        readTokenWithMigration(_FailingTokenStore()),
        throwsA(isA<StateError>()),
      );
      expect(
        (await SharedPreferences.getInstance()).getString(legacyTokenPrefsKey),
        isNull,
      );
    });

    test('returns null when nothing is stored', () async {
      SharedPreferences.setMockInitialValues({});
      expect(await readTokenWithMigration(MemoryTokenStore()), isNull);
    });
  });

  group('ApiClient errors', () {
    test('parses Laravel 422 field errors', () async {
      final client = ApiClient(
        baseUrl: 'https://x.test/api/v1',
        client: MockClient(
          (_) async => _json(422, {
            'message': 'The given data was invalid.',
            'errors': {
              'email': ['Email is invalid.'],
            },
          }),
        ),
      );
      try {
        await client.post('/auth/login', body: {});
        fail('expected ApiException');
      } on ApiException catch (e) {
        expect(e.statusCode, 422);
        expect(e.isValidation, isTrue);
        expect(e.fieldErrors['email'], ['Email is invalid.']);
      }
    });

    test('401 on an authenticated request clears the session', () async {
      final store = MemoryTokenStore('tok');
      final controller = AppController(
        initialLanguageCode: 'en',
        tokenStore: store,
        auth: FakeAuthRepository(),
        train: FakeTrainRepository(),
        baseUrl: 'https://x.test/api/v1',
        httpClient: MockClient(
          (_) async => _json(401, {'message': 'Unauthenticated.'}),
        ),
      );
      controller.api.authToken = 'tok';
      controller.user = testUser();

      await expectLater(
        controller.api.get('/trainee/sessions'),
        throwsA(isA<ApiException>()),
      );
      await Future<void>.delayed(Duration.zero);

      expect(controller.isSignedIn, isFalse);
      expect(controller.api.authToken, isNull);
      expect(controller.sessionExpired, isTrue);
      expect(store.token, isNull);
    });

    test('a late 401 for an old token does not end a newer session', () async {
      late AppController controller;
      controller = AppController(
        initialLanguageCode: 'en',
        tokenStore: MemoryTokenStore('old'),
        auth: FakeAuthRepository(),
        train: FakeTrainRepository(),
        baseUrl: 'https://x.test/api/v1',
        httpClient: MockClient((_) async {
          // The user signs in again while this request is in flight.
          controller.api.authToken = 'new';
          return _json(401, {'message': 'Unauthenticated.'});
        }),
      );
      controller.api.authToken = 'old';
      controller.user = testUser();

      await expectLater(
        controller.api.get('/trainee/sessions'),
        throwsA(isA<ApiException>()),
      );
      await Future<void>.delayed(Duration.zero);

      expect(controller.api.authToken, 'new');
      expect(controller.sessionExpired, isFalse);
    });

    test('401 without a token (bad login) does not flag expiry', () async {
      final controller = AppController(
        initialLanguageCode: 'en',
        tokenStore: MemoryTokenStore(),
        auth: FakeAuthRepository(),
        baseUrl: 'https://x.test/api/v1',
        httpClient: MockClient(
          (_) async => _json(401, {'message': 'Invalid.'}),
        ),
      );
      await expectLater(
        controller.api.post('/auth/login'),
        throwsA(isA<ApiException>()),
      );
      expect(controller.sessionExpired, isFalse);
    });
  });

  test('parseExercise maps backend muscle groups', () {
    final biceps = parseExercise({
      'id': 3,
      'name': 'Curl',
      'muscle_group': 'biceps',
      'equipment': 'resistance_band',
      'instructions': null,
    });
    expect(biceps.group, ExerciseGroup.arms);
    expect(biceps.equipment, 'Resistance band');
    expect(biceps.isCardio, isFalse);
    expect(biceps.difficulty, isNull);
    expect(
      parseExercise({'id': 4, 'name': 'Run', 'muscle_group': 'cardio'})
          .isCardio,
      isTrue,
    );
  });

  test(
    'D7: a slow secure-storage read (3 s) still restores the session',
    () async {
      SharedPreferences.setMockInitialValues({});
      final controller = AppController(
        initialLanguageCode: 'en',
        tokenStore: _SlowTokenStore('stored-token', const Duration(seconds: 3)),
        auth: FakeAuthRepository(),
      );
      expect(await controller.tryRestoreSession(), isTrue);
      expect(controller.isSignedIn, isTrue);
      expect(controller.api.authToken, 'stored-token');
    },
  );

  testWidgets('sign-in offers account creation but no guest entry point', (
    tester,
  ) async {
    SharedPreferences.setMockInitialValues({});
    final controller = AppController(
      initialLanguageCode: 'en',
      tokenStore: MemoryTokenStore(),
      auth: FakeAuthRepository(),
    );
    await tester.pumpWidget(
      AppScope(
        controller: controller,
        child: MaterialApp(
          theme: buildAppTheme(),
          home: const AppStringsScope(
            strings: AppStrings.english,
            child: SignInScreen(),
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Sign Up'), findsNothing);
    expect(find.textContaining('GUEST'), findsNothing);
    expect(find.text('Create account'), findsOneWidget);
    expect(
      find.text('Trainee accounts need activation before use.'),
      findsOneWidget,
    );
  });
}

/// Simulates a slow first Android Keystore decrypt (QA D7).
class _SlowTokenStore implements TokenStore {
  _SlowTokenStore(this._token, this._delay);

  final String _token;
  final Duration _delay;

  @override
  Future<String?> read() => Future.delayed(_delay, () => _token);

  @override
  Future<void> write(String token) async {}

  @override
  Future<void> clear() async {}
}

class _FailingTokenStore implements TokenStore {
  @override
  Future<String?> read() async => null;

  @override
  Future<void> write(String token) async => throw StateError('keystore');

  @override
  Future<void> clear() async {}
}
