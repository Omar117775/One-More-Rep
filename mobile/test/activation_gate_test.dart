import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:mobile/app.dart';
import 'package:mobile/components/buttons.dart';
import 'package:mobile/core/api_exception.dart';
import 'package:mobile/core/app_controller.dart';
import 'package:mobile/core/token_store.dart';
import 'package:mobile/data/contract/activation_progress_contract.dart';
import 'package:mobile/data/models/user.dart';
import 'package:mobile/features/activation/activation_repository.dart';
import 'package:mobile/features/activation/activation_screen.dart';
import 'package:mobile/features/auth/register_screen.dart';
import 'package:mobile/features/profile/delete_account_screen.dart';
import 'package:mobile/localization/account_strings.dart';
import 'package:mobile/localization/activation_strings.dart';
import 'package:mobile/localization/checkout_strings.dart';
import 'package:mobile/localization/app_strings.dart';
import 'package:mobile/localization/plan_strings.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'fake_activation_repository.dart';
import 'fake_ai_repository.dart';
import 'fake_auth_repository.dart';
import 'fakes.dart';

ApiException _server(
  int status, {
  String? code,
  String message = 'server says no',
  Map<String, List<String>> fields = const {},
}) => ApiException.server(
  message: message,
  statusCode: status,
  code: code,
  fieldErrors: fields,
);

User _user({
  ActivationInfo? activation,
  List<String> roles = const ['trainee'],
  bool? verified = true,
}) => User(
  id: 7,
  name: 'Leonidas',
  email: 'a@b.co',
  roles: roles,
  activation: activation,
  emailVerified: verified,
);

AppController _controller({
  User? user,
  FakeAuthRepository? auth,
  ActivationRepository? activation,
  http.Client? httpClient,
}) {
  final controller = AppController(
    initialLanguageCode: 'en',
    httpClient: httpClient,
    tokenStore: MemoryTokenStore(),
    auth: auth ?? FakeAuthRepository(),
    activation: activation ?? FakeActivationRepository(),
    train: FakeTrainRepository(),
    analytics: FakeAnalyticsRepository(),
    cardio: FakeCardioRepository(),
    progress: FakeProgressRepository(),
    ai: FakeAiRepository(),
  );
  if (user != null) {
    controller.api.authToken = 'test-token';
    controller.user = user;
  }
  return controller;
}

Future<void> _pump(
  WidgetTester tester,
  AppController controller, {
  Size size = const Size(390, 844),
  double textScale = 1.0,
  bool reducedMotion = false,
}) async {
  tester.view.physicalSize = size;
  tester.view.devicePixelRatio = 1.0;
  tester.platformDispatcher.textScaleFactorTestValue = textScale;
  tester.platformDispatcher.accessibilityFeaturesTestValue = reducedMotion
      ? const FakeAccessibilityFeatures(disableAnimations: true)
      : const FakeAccessibilityFeatures();
  addTearDown(tester.view.resetPhysicalSize);
  addTearDown(tester.view.resetDevicePixelRatio);
  addTearDown(tester.platformDispatcher.clearTextScaleFactorTestValue);
  addTearDown(tester.platformDispatcher.clearAccessibilityFeaturesTestValue);
  await tester.pumpWidget(OneMoreRepApp(controller: controller));
  await tester.pump(const Duration(milliseconds: 120));
  await tester.pump(const Duration(milliseconds: 700));
}

final _shell = find.byKey(const ValueKey('shell-bottom-bar'));
final _activation = find.byType(ActivationScreen);

Finder _text(String s) => find.text(s);

Future<void> _openLegacy(WidgetTester tester) async {
  final toggle = find.byKey(const ValueKey('legacy-code-toggle'));
  await tester.ensureVisible(toggle);
  await tester.tap(toggle);
  await tester.pumpAndSettle();
}

void main() {
  setUpAll(() async {
    await initializeDateFormatting('en');
    await initializeDateFormatting('ar');
  });
  setUp(() => SharedPreferences.setMockInitialValues({}));

  final en = AppStrings.english;

  group('contract parsing', () {
    test('auth payload carries activation and the verified flag', () {
      final user = User.fromJson({
        'id': 1,
        'email': 'x@y.z',
        'roles': ['trainee'],
        'email_verified_at': null,
        'activation': {
          'status': 'pending',
          'pending_request': {
            'id': 3,
            'reference': 'AR-AAAAAA',
            'status': 'pending',
            'created_at': '2026-11-05T10:00:00+00:00',
          },
        },
      });
      expect(user.activation!.status, ActivationStatus.pending);
      expect(user.activation!.pendingRequest!.reference, 'AR-AAAAAA');
      expect(user.emailVerified, isFalse);
      expect(user.needsActivation, isTrue);
    });

    test('active, grandfathered-style and absent blocks never gate', () {
      expect(
        User.fromJson({
          'id': 1,
          'roles': ['trainee'],
        }).needsActivation,
        isFalse,
      );
      expect(
        User.fromJson({
          'id': 1,
          'roles': ['trainee'],
          'activation': {'status': 'active'},
        }).needsActivation,
        isFalse,
      );
    });

    test('parsing ignores unknown fields from older servers', () {
      final info = parseActivationResponse({
        'data': {
          'status': 'pending',
          'whatsapp_url': 'https://example.invalid/legacy',
          'pending_request': {'id': 1, 'reference': 'AR-OLD111'},
        },
      });
      expect(info.status, ActivationStatus.pending);
      expect(info.pendingRequest!.reference, 'AR-OLD111');
    });

    test('unverified email is recognised on a 403', () {
      expect(
        isEmailUnverifiedError(
          statusCode: 403,
          message: 'Your email address is not verified.',
        ),
        isTrue,
      );
      expect(isEmailUnverifiedError(statusCode: 422, message: 'x'), isFalse);
    });

    test('stable email_unverified code wins over message matching', () {
      expect(
        isEmailUnverifiedError(statusCode: 403, code: 'email_unverified'),
        isTrue,
      );
      // A different stable code is never reinterpreted from its message.
      expect(
        isEmailUnverifiedError(
          statusCode: 403,
          code: 'activation_required',
          message: 'Your email address is not verified.',
        ),
        isFalse,
      );
    });

    test('password rule mirrors the backend', () {
      expect(validateNewPasswordField('short1'), isNotNull);
      expect(validateNewPasswordField('onlyletterslong'), isNotNull);
      expect(validateNewPasswordField('1234567890123'), isNotNull);
      expect(validateNewPasswordField('Strong-pass-123'), isNull);
    });
  });

  group('registration', () {
    testWidgets('D24: deleting right after registering shows the deleted '
        'notice on sign-in, not the stale registration form', (tester) async {
      final auth = FakeAuthRepository()
        ..meUser = _user(activation: ActivationInfo.none, verified: false);
      final controller = _controller(auth: auth);
      await _pumpRegister(tester, controller);
      await tester.enterText(_field('register-name'), 'Leonidas');
      await tester.enterText(_field('register-email'), 'leo@example.com');
      await tester.enterText(_field('register-password'), 'Strong-pass-123');
      await tester.enterText(_field('register-confirm'), 'Strong-pass-123');
      await tester.tap(find.byKey(const ValueKey('register-terms')));
      await tester.pump();
      await tester.tap(find.text(en.registerCreateAccount));
      await tester.pumpAndSettle();
      expect(_activation, findsOneWidget);

      final entry = find.byKey(const ValueKey('activation-delete-account'));
      await tester.ensureVisible(entry);
      await tester.tap(entry);
      await tester.pumpAndSettle();
      await tester.enterText(
        find.byKey(const ValueKey('delete-password')),
        'Strong-pass-123',
      );
      final confirm = find.byKey(const ValueKey('delete-confirm'));
      await tester.ensureVisible(confirm);
      await tester.tap(confirm);
      await tester.pump();
      final button = find.widgetWithText(OmrButton, en.deleteAccountButton);
      await tester.ensureVisible(button);
      await tester.tap(button);
      await tester.pumpAndSettle();
      await tester.tap(
        find.descendant(
          of: find.byType(AlertDialog),
          matching: find.text(en.deleteAccountButton),
        ),
      );
      await tester.pumpAndSettle();

      expect(controller.isSignedIn, isFalse);
      expect(find.byType(RegisterScreen), findsNothing);
      expect(
        find.byKey(const ValueKey('account-deleted-notice')),
        findsOneWidget,
      );

      // Choosing "Create account" again is an explicit new start.
      final create = find.text(en.registerCreateAccount).first;
      await tester.ensureVisible(create);
      await tester.tap(create);
      await tester.pumpAndSettle();
      expect(find.byType(RegisterScreen), findsOneWidget);
      expect(controller.accountDeleted, isFalse);
    });

    testWidgets('form posts the mirrored fields and enters activation', (
      tester,
    ) async {
      final auth = FakeAuthRepository()
        ..meUser = _user(activation: ActivationInfo.none, verified: false);
      final controller = _controller(auth: auth);
      await _pumpRegister(tester, controller);

      await tester.enterText(_field('register-name'), 'Leonidas');
      await tester.enterText(_field('register-email'), 'Leo@Example.com');
      await tester.enterText(_field('register-password'), 'Strong-pass-123');
      await tester.enterText(_field('register-confirm'), 'Strong-pass-123');
      await tester.tap(find.byKey(const ValueKey('register-terms')));
      await tester.pump();
      await tester.tap(find.text(en.registerCreateAccount));
      await tester.pumpAndSettle();

      expect(auth.lastRegister!['accept_terms'], isTrue);
      expect(auth.lastRegister!['locale'], 'en');
      expect(auth.lastRegister!['password_confirmation'], 'Strong-pass-123');
      expect(controller.isSignedIn, isTrue);
      expect(controller.showsActivation, isTrue);
      expect(_activation, findsOneWidget);
      expect(_shell, findsNothing);
    });

    test(
      'D2: a register receive-timeout recovers by signing in once',
      () async {
        final auth = FakeAuthRepository()
          ..registerError = ApiException.failure(
            NetworkFailureKind.receiveTimeout,
          );
        final controller = _controller(auth: auth);
        final user = await controller.register(
          name: 'Leonidas',
          email: 'leo@example.com',
          password: 'Strong-pass-123',
          passwordConfirmation: 'Strong-pass-123',
          timezone: 'UTC',
          acceptTerms: true,
        );
        expect(user, isNotNull);
        expect(controller.isSignedIn, isTrue);
        // The session comes from the sign-in (FakeAuthRepository.login token).
        expect(controller.api.authToken, 'test-token');
      },
    );

    test('D2: when the timed-out registration did not create the account, '
        'the original timeout is reported', () async {
      final auth = FakeAuthRepository(failLogin: true)
        ..registerError = ApiException.failure(
          NetworkFailureKind.receiveTimeout,
        );
      final controller = _controller(auth: auth);
      await expectLater(
        controller.register(
          name: 'Leonidas',
          email: 'leo@example.com',
          password: 'Strong-pass-123',
          passwordConfirmation: 'Strong-pass-123',
          timezone: 'UTC',
          acceptTerms: true,
        ),
        throwsA(
          isA<ApiException>().having(
            (e) => e.networkKind,
            'networkKind',
            NetworkFailureKind.receiveTimeout,
          ),
        ),
      );
      expect(controller.isSignedIn, isFalse);
    });

    test('D2: other failures (no network) never attempt a sign-in', () async {
      final auth = FakeAuthRepository()
        ..registerError = ApiException.failure(NetworkFailureKind.noNetwork);
      final controller = _controller(auth: auth);
      await expectLater(
        controller.register(
          name: 'Leonidas',
          email: 'leo@example.com',
          password: 'Strong-pass-123',
          passwordConfirmation: 'Strong-pass-123',
          timezone: 'UTC',
          acceptTerms: true,
        ),
        throwsA(isA<ApiException>()),
      );
      expect(controller.isSignedIn, isFalse);
    });

    testWidgets('D5: the keyboard Next action walks name, email, password, '
        'confirm', (tester) async {
      final controller = _controller();
      await _pumpRegister(tester, controller);

      EditableText editable(String key) => tester.widget<EditableText>(
        find.descendant(
          of: find.byKey(ValueKey(key)),
          matching: find.byType(EditableText),
        ),
      );
      expect(editable('register-name').textInputAction, TextInputAction.next);
      expect(editable('register-email').textInputAction, TextInputAction.next);
      expect(
        editable('register-password').textInputAction,
        TextInputAction.next,
      );
      expect(
        editable('register-confirm').textInputAction,
        TextInputAction.done,
      );

      await tester.showKeyboard(_field('register-name'));
      for (final next in [
        'register-email',
        'register-password',
        'register-confirm',
      ]) {
        await tester.testTextInput.receiveAction(TextInputAction.next);
        await tester.pump();
        expect(
          editable(next).focusNode.hasFocus,
          isTrue,
          reason: 'Next should focus $next',
        );
      }
    });

    testWidgets('blocks submit until terms are accepted', (tester) async {
      final auth = FakeAuthRepository();
      final controller = _controller(auth: auth);
      await _pumpRegister(tester, controller);
      await tester.enterText(_field('register-name'), 'Leonidas');
      await tester.enterText(_field('register-email'), 'leo@example.com');
      await tester.enterText(_field('register-password'), 'Strong-pass-123');
      await tester.enterText(_field('register-confirm'), 'Strong-pass-123');
      await tester.tap(find.text(en.registerCreateAccount));
      await tester.pump();
      expect(find.text(en.registerErrTerms), findsOneWidget);
      expect(auth.lastRegister, isNull);
    });

    testWidgets('422 errors are mapped to their fields', (tester) async {
      final auth = FakeAuthRepository()
        ..registerError = _server(
          422,
          fields: {
            'email': ['The email has already been taken.'],
            'password': ['The password is too weak.'],
          },
        );
      final controller = _controller(auth: auth);
      await _pumpRegister(tester, controller);
      await _fillValid(tester);
      await tester.tap(find.text(en.registerCreateAccount));
      await tester.pumpAndSettle();

      expect(find.text('The email has already been taken.'), findsOneWidget);
      expect(find.text('The password is too weak.'), findsOneWidget);
      expect(controller.isSignedIn, isFalse);
    });

    testWidgets('429 shows the rate-limit message', (tester) async {
      final auth = FakeAuthRepository()..registerError = _server(429);
      final controller = _controller(auth: auth);
      await _pumpRegister(tester, controller);
      await _fillValid(tester);
      await tester.tap(find.text(en.registerCreateAccount));
      await tester.pumpAndSettle();
      expect(find.text(en.registerRateLimited), findsOneWidget);
    });

    testWidgets('terms are plain text when no legal URL is configured', (
      tester,
    ) async {
      final controller = _controller();
      await _pumpRegister(tester, controller);
      expect(find.textContaining(en.registerTermsLabel), findsOneWidget);
      // Copy-only: no launcher exists; labels carry no tap target here.
      final rich = tester.widget<RichText>(
        find.byWidgetPredicate(
          (w) =>
              w is RichText &&
              w.text.toPlainText().contains(en.registerTermsLabel),
        ),
      );
      var recognizers = 0;
      rich.text.visitChildren((span) {
        if (span is TextSpan && span.recognizer != null) recognizers++;
        return true;
      });
      expect(recognizers, 0);
    });

    for (final arabic in [false, true]) {
      testWidgets('layout at 320dp x1.3 (${arabic ? 'AR' : 'EN'})', (
        tester,
      ) async {
        final controller = _controller();
        if (arabic) controller.setLocale(const Locale('ar'));
        await _pumpRegister(
          tester,
          controller,
          size: const Size(320, 640),
          textScale: 1.3,
        );
        expect(tester.takeException(), isNull);
        final direction = Directionality.of(
          tester.element(find.byType(RegisterScreen)),
        );
        expect(direction, arabic ? TextDirection.rtl : TextDirection.ltr);
      });
    }
  });

  group('gate routing', () {
    testWidgets('none and pending trainees see activation, never the shell', (
      tester,
    ) async {
      for (final info in [
        ActivationInfo.none,
        FakeActivationRepository.pending(),
      ]) {
        final controller = _controller(user: _user(activation: info));
        await _pump(tester, controller);
        expect(_activation, findsOneWidget);
        expect(_shell, findsNothing);
        await tester.pumpWidget(const SizedBox());
      }
    });

    testWidgets(
      'activated, grandfathered and unknown trainees go straight in',
      (tester) async {
        for (final info in [ActivationInfo.active, null]) {
          final controller = _controller(user: _user(activation: info));
          await _pump(tester, controller);
          expect(_shell, findsOneWidget);
          expect(_activation, findsNothing);
          await tester.pumpWidget(const SizedBox());
        }
      },
    );

    testWidgets('coaches and admins never see activation', (tester) async {
      for (final role in ['coach', 'super_admin']) {
        final controller = _controller(
          user: _user(activation: ActivationInfo.none, roles: [role]),
        );
        await _pump(tester, controller);
        expect(_activation, findsNothing);
        expect(_shell, findsOneWidget);
        await tester.pumpWidget(const SizedBox());
      }
    });

    testWidgets('a global 403 activation_required redirects', (tester) async {
      final client = MockClient((request) async {
        if (request.url.path.endsWith('/boom')) {
          return http.Response(
            jsonEncode({
              'message': 'Account not activated.',
              'code': 'activation_required',
              'activation': {'status': 'none'},
            }),
            403,
            headers: {'content-type': 'application/json'},
          );
        }
        return http.Response('{}', 200);
      });
      final controller = _controller(
        user: _user(activation: ActivationInfo.active),
        httpClient: client,
      );
      await _pump(tester, controller);
      expect(_shell, findsOneWidget);

      await expectLater(
        controller.api.get('/boom'),
        throwsA(
          isA<ApiException>().having(
            (e) => e.isActivationRequired,
            'flag',
            true,
          ),
        ),
      );
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 700));

      expect(_activation, findsOneWidget);
      expect(_shell, findsNothing);
    });

    testWidgets('the Spartan AI panel button uses the central handler', (
      tester,
    ) async {
      final controller = _controller(
        user: _user(activation: ActivationInfo.active),
      );
      await _pump(tester, controller);
      controller.requireActivation();
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 700));
      expect(_activation, findsOneWidget);
    });

    testWidgets('the language toggle is available on the activation gate', (
      tester,
    ) async {
      final controller = _controller(
        user: _user(activation: ActivationInfo.none),
      );
      await _pump(tester, controller);
      expect(find.byKey(const Key('language-toggle')), findsOneWidget);
      expect(find.text('العربية'), findsOneWidget);
    });

    testWidgets('sign out is available', (tester) async {
      final controller = _controller(
        user: _user(activation: ActivationInfo.none),
      );
      await _pump(tester, controller);
      await tester.ensureVisible(find.text(en.signOut));
      await tester.tap(find.text(en.signOut));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 700));
      expect(controller.isSignedIn, isFalse);
    });

    testWidgets('D23: an unactivated trainee can delete the account in-app; '
        'success closes the screen and shows the deleted notice', (
      tester,
    ) async {
      final auth = FakeAuthRepository();
      final controller = _controller(
        user: _user(activation: ActivationInfo.none),
        auth: auth,
      );
      await _pump(tester, controller);
      final entry = find.byKey(const ValueKey('activation-delete-account'));
      await tester.ensureVisible(entry);
      await tester.tap(entry);
      await tester.pumpAndSettle();
      expect(find.text(en.deleteAccountTitle), findsWidgets);

      await tester.enterText(
        find.byKey(const ValueKey('delete-password')),
        'Secret-pass-1',
      );
      final confirm = find.byKey(const ValueKey('delete-confirm'));
      await tester.ensureVisible(confirm);
      await tester.tap(confirm);
      await tester.pump();
      final button = find.widgetWithText(OmrButton, en.deleteAccountButton);
      await tester.ensureVisible(button);
      await tester.tap(button);
      await tester.pumpAndSettle();
      await tester.tap(
        find.descendant(
          of: find.byType(AlertDialog),
          matching: find.text(en.deleteAccountButton),
        ),
      );
      await tester.pumpAndSettle();

      expect(auth.deletedWithPassword, 'Secret-pass-1');
      expect(controller.isSignedIn, isFalse);
      expect(find.byType(DeleteAccountScreen), findsNothing);
      expect(
        find.byKey(const ValueKey('account-deleted-notice')),
        findsOneWidget,
      );
    });
  });

  group('activation screen', () {
    testWidgets('none: explains checkout; no request action; legacy code entry '
        'is collapsed', (tester) async {
      final controller = _controller(
        user: _user(activation: ActivationInfo.none),
      );
      await _pump(tester, controller);
      expect(_text(en.actWhyTitle), findsOneWidget);
      expect(find.byKey(const ValueKey('legacy-code-toggle')), findsOneWidget);
      expect(_text(en.legacyCodeEntry), findsOneWidget);
      expect(find.byKey(const ValueKey('activation-code')), findsNothing);
      expect(find.text('Request activation'), findsNothing);
      expect(find.byKey(const ValueKey('activation-status')), findsNothing);
    });

    testWidgets(
      'gate copy leads with choosing a plan, never requesting a code',
      (tester) async {
        final controller = _controller(
          user: _user(activation: ActivationInfo.none),
        );
        await _pump(tester, controller);
        expect(find.text(en.planChooseTitle), findsWidgets);
        for (final text in [
          en.actWhyBody,
          en.planChooseBody,
          en.checkoutActBody,
          en.subNoneBody,
          en.subExpiredBody,
          AppStrings.arabic.subNoneBody,
          AppStrings.arabic.subExpiredBody,
        ]) {
          expect(
            text,
            isNot(matches(RegExp('request|activation code|رمز تفعيل|طلب'))),
          );
        }
        expect(
          find.textContaining(RegExp('request', caseSensitive: false)),
          findsNothing,
        );
      },
    );

    testWidgets('a legacy pending user sees the same checkout screen', (
      tester,
    ) async {
      final controller = _controller(
        user: _user(activation: FakeActivationRepository.pending()),
        activation: FakeActivationRepository(
          status: FakeActivationRepository.pending(),
        ),
      );
      await _pump(tester, controller);
      expect(_activation, findsOneWidget);
      expect(find.byKey(const ValueKey('activation-reference')), findsNothing);
    });

    testWidgets('no external-contact action is shown', (tester) async {
      final controller = _controller(
        user: _user(activation: ActivationInfo.none),
      );
      await _pump(tester, controller);
      expect(
        find.textContaining(RegExp('whatsapp', caseSensitive: false)),
        findsNothing,
      );
      expect(find.textContaining('واتساب'), findsNothing);
    });

    testWidgets('redeem success shows the success moment, then the shell', (
      tester,
    ) async {
      final repo = FakeActivationRepository();
      final auth = FakeAuthRepository()
        ..meUser = _user(activation: ActivationInfo.active);
      final controller = _controller(
        user: _user(activation: ActivationInfo.none),
        auth: auth,
        activation: repo,
      );
      await _pump(tester, controller);

      await _openLegacy(tester);
      await tester.enterText(
        find.byKey(const ValueKey('activation-code')),
        'ABCD-1234',
      );
      await tester.ensureVisible(find.text(en.actRedeemCta));
      await tester.tap(find.text(en.actRedeemCta));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 700));

      expect(repo.lastCode, 'ABCD-1234');
      expect(_text(en.actSuccessTitle), findsOneWidget);
      expect(_shell, findsNothing);

      await tester.tap(find.text(en.actEnter));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 700));
      expect(_shell, findsOneWidget);
    });

    testWidgets('success moment is static under reduced motion', (
      tester,
    ) async {
      final auth = FakeAuthRepository()
        ..meUser = _user(activation: ActivationInfo.active);
      final controller = _controller(
        user: _user(activation: ActivationInfo.none),
        auth: auth,
      );
      await _pump(tester, controller, reducedMotion: true);
      await _openLegacy(tester);
      await tester.enterText(
        find.byKey(const ValueKey('activation-code')),
        'ABCD',
      );
      await tester.ensureVisible(find.text(en.actRedeemCta));
      await tester.tap(find.text(en.actRedeemCta));
      await tester.pump();
      await tester.pump();
      final scale = tester.widget<TweenAnimationBuilder<double>>(
        find.byKey(const ValueKey('activation-success')),
      );
      expect(scale.duration, Duration.zero);
    });

    testWidgets('invalid or expired code: one generic message', (tester) async {
      final repo = FakeActivationRepository()
        ..redeemError = _server(422, message: 'The code is invalid.');
      final controller = _controller(
        user: _user(activation: ActivationInfo.none),
        activation: repo,
      );
      await _pump(tester, controller);
      await _openLegacy(tester);
      await tester.enterText(
        find.byKey(const ValueKey('activation-code')),
        'WRONG',
      );
      await tester.ensureVisible(find.text(en.actRedeemCta));
      await tester.tap(find.text(en.actRedeemCta));
      await tester.pumpAndSettle();
      expect(_text(en.actCodeInvalid), findsOneWidget);
      expect(find.textContaining('The code is invalid.'), findsNothing);
      expect(_activation, findsOneWidget);
    });

    testWidgets('429 shows the lockout message', (tester) async {
      final repo = FakeActivationRepository()..redeemError = _server(429);
      final controller = _controller(
        user: _user(activation: ActivationInfo.none),
        activation: repo,
      );
      await _pump(tester, controller);
      await _openLegacy(tester);
      await tester.enterText(
        find.byKey(const ValueKey('activation-code')),
        'WRONG',
      );
      await tester.ensureVisible(find.text(en.actRedeemCta));
      await tester.tap(find.text(en.actRedeemCta));
      await tester.pumpAndSettle();
      expect(_text(en.actLockout), findsOneWidget);
    });

    testWidgets('unverified email: verify prompt with resend, code editable', (
      tester,
    ) async {
      final auth = FakeAuthRepository();
      final controller = _controller(
        user: _user(activation: ActivationInfo.none, verified: false),
        auth: auth,
      );
      await _pump(tester, controller);
      expect(find.byKey(const ValueKey('verify-email-prompt')), findsOneWidget);
      await _openLegacy(tester);
      final field = tester.widget<TextFormField>(
        find.descendant(
          of: find.byKey(const ValueKey('activation-code')),
          matching: find.byType(TextFormField),
        ),
      );
      expect(field.enabled, isTrue);

      await tester.ensureVisible(find.text(en.otpResend));
      await tester.tap(find.text(en.otpResend));
      await tester.pump();
      await tester.pump();
      expect(auth.resendCalls, 1);
      expect(_text(en.otpResent), findsOneWidget);
      // The resend cooldown timer ends with the screen.
      await tester.pumpWidget(const SizedBox());
    });

    testWidgets('a server 403 "not verified" on redeem opens the prompt', (
      tester,
    ) async {
      final repo = FakeActivationRepository()
        ..redeemError = _server(
          403,
          message: 'Your email address is not verified.',
        );
      final controller = _controller(
        user: _user(activation: ActivationInfo.none, verified: null),
        activation: repo,
      );
      await _pump(tester, controller);
      expect(find.byKey(const ValueKey('verify-email-prompt')), findsNothing);
      await _openLegacy(tester);
      await tester.enterText(
        find.byKey(const ValueKey('activation-code')),
        'CODE',
      );
      await tester.ensureVisible(find.text(en.actRedeemCta));
      await tester.tap(find.text(en.actRedeemCta));
      await tester.pumpAndSettle();
      expect(find.byKey(const ValueKey('verify-email-prompt')), findsOneWidget);
    });

    for (final arabic in [false, true]) {
      testWidgets('layout at 320dp x1.3 (${arabic ? 'AR' : 'EN'})', (
        tester,
      ) async {
        final controller = _controller(
          user: _user(
            activation: FakeActivationRepository.pending(),
            verified: false,
          ),
          activation: FakeActivationRepository(
            status: FakeActivationRepository.pending(),
          ),
        );
        if (arabic) controller.setLocale(const Locale('ar'));
        await _pump(
          tester,
          controller,
          size: const Size(320, 640),
          textScale: 1.3,
        );
        expect(tester.takeException(), isNull);
        expect(_activation, findsOneWidget);
        final direction = Directionality.of(tester.element(_activation));
        expect(direction, arabic ? TextDirection.rtl : TextDirection.ltr);
        if (arabic) {
          expect(find.text(AppStrings.arabic.actTitle), findsWidgets);
        }
      });
    }
  });
}

Finder _field(String key) => find.descendant(
  of: find.byKey(ValueKey(key)),
  matching: find.byType(TextFormField),
);

Future<void> _fillValid(WidgetTester tester) async {
  await tester.enterText(_field('register-name'), 'Leonidas');
  await tester.enterText(_field('register-email'), 'leo@example.com');
  await tester.enterText(_field('register-password'), 'Strong-pass-123');
  await tester.enterText(_field('register-confirm'), 'Strong-pass-123');
  await tester.tap(find.byKey(const ValueKey('register-terms')));
  await tester.pump();
}

Future<void> _pumpRegister(
  WidgetTester tester,
  AppController controller, {
  Size size = const Size(390, 1200),
  double textScale = 1.0,
}) async {
  tester.view.physicalSize = size;
  tester.view.devicePixelRatio = 1.0;
  tester.platformDispatcher.textScaleFactorTestValue = textScale;
  addTearDown(tester.view.resetPhysicalSize);
  addTearDown(tester.view.resetDevicePixelRatio);
  addTearDown(tester.platformDispatcher.clearTextScaleFactorTestValue);
  await controller.completeOnboarding();
  await tester.pumpWidget(OneMoreRepApp(controller: controller));
  await tester.pump(const Duration(milliseconds: 120));
  await tester.pump(const Duration(milliseconds: 700));
  // Splash -> (onboarding done) -> sign-in -> "Create account".
  await tester.pump(const Duration(milliseconds: 1500));
  await tester.tap(find.text(controller.strings.splashCta));
  await tester.pumpAndSettle();
  await tester.ensureVisible(
    find.text(controller.strings.registerCreateAccount).first,
  );
  await tester.tap(find.text(controller.strings.registerCreateAccount).first);
  await tester.pumpAndSettle();
}
