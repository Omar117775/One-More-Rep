import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/components/buttons.dart';
import 'package:mobile/core/api_exception.dart';
import 'package:mobile/core/app_controller.dart';
import 'package:mobile/core/app_scope.dart';
import 'package:mobile/core/token_store.dart';
import 'package:mobile/data/contract/plan_codes_contract.dart';
import 'package:mobile/data/models/user.dart';
import 'package:mobile/design/app_theme.dart';
import 'package:mobile/features/activation/activation_screen.dart';
import 'package:mobile/features/activation/plan_activation_section.dart';
import 'package:mobile/features/auth/forgot_password_screen.dart';
import 'package:mobile/localization/app_strings.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'fake_activation_repository.dart';
import 'fake_auth_repository.dart';
import 'fakes.dart';

ApiException _server(
  int status, {
  String? code,
  String message = 'server says no',
  Map<String, List<String>> fields = const {},
  int? retryAfter,
}) => ApiException.server(
  message: message,
  statusCode: status,
  code: code,
  fieldErrors: fields,
  retryAfterSeconds: retryAfter,
);

User _user({required bool verified}) => User(
  id: 7,
  name: 'Leonidas',
  email: 'a@b.co',
  roles: const ['trainee'],
  emailVerified: verified,
);

AppController _controller(
  FakeAuthRepository auth, {
  FakeActivationRepository? activation,
  User? user,
}) {
  final controller = AppController(
    initialLanguageCode: 'en',
    auth: auth,
    activation: activation ?? FakeActivationRepository(),
    train: FakeTrainRepository(),
    analytics: FakeAnalyticsRepository(),
    cardio: FakeCardioRepository(),
    progress: FakeProgressRepository(),
    tokenStore: MemoryTokenStore(),
  );
  if (user != null) {
    controller.api.authToken = 'test-token';
    controller.user = user;
  }
  return controller;
}

Future<void> _pump(
  WidgetTester tester,
  AppController controller,
  Widget child, {
  bool screen = false,
}) async {
  tester.view.physicalSize = const Size(390, 1600);
  tester.view.devicePixelRatio = 1.0;
  addTearDown(tester.view.resetPhysicalSize);
  addTearDown(tester.view.resetDevicePixelRatio);
  await tester.pumpWidget(
    AppScope(
      controller: controller,
      child: MaterialApp(
        theme: buildAppTheme(),
        home: AppStringsScope(
          strings: AppStrings.english,
          child: screen
              ? child
              : Scaffold(body: SingleChildScrollView(child: child)),
        ),
      ),
    ),
  );
  await tester.pump();
}

/// Disposes the tree so the cooldown timers are cancelled.
Future<void> _dispose(WidgetTester tester) async {
  await tester.pumpWidget(const SizedBox());
}

final _codeField = find.byKey(const ValueKey('verify-code-field'));
final _verify = find.byKey(const ValueKey('verify-code-submit'));
final _resend = find.byKey(const ValueKey('verify-code-resend'));

bool _enabled(WidgetTester tester, Finder button) =>
    tester
        .widget<OmrButton>(
          find.descendant(of: button, matching: find.byType(OmrButton)),
        )
        .onPressed !=
    null;

void main() {
  setUp(() => SharedPreferences.setMockInitialValues({}));

  group('Email verification code', () {
    testWidgets('digits only, 6 max, one-time-code autofill in a group', (
      tester,
    ) async {
      final auth = FakeAuthRepository();
      await _pump(
        tester,
        _controller(auth, user: _user(verified: false)),
        const VerifyEmailCard(),
      );
      final field = tester.widget<TextField>(
        find.descendant(of: _codeField, matching: find.byType(TextField)),
      );
      expect(field.autofillHints, contains(AutofillHints.oneTimeCode));
      expect(field.keyboardType, TextInputType.number);
      expect(field.maxLength, 6);
      expect(find.byType(AutofillGroup), findsWidgets);

      await tester.enterText(
        find.descendant(of: _codeField, matching: find.byType(TextField)),
        'a1b2c3d4e5f6g7',
      );
      expect(
        tester
            .widget<TextField>(
              find.descendant(of: _codeField, matching: find.byType(TextField)),
            )
            .controller!
            .text,
        '123456',
      );
      await _dispose(tester);
    });

    testWidgets('short code is rejected locally, valid code is sent', (
      tester,
    ) async {
      final auth = FakeAuthRepository();
      var verified = 0;
      await _pump(
        tester,
        _controller(auth, user: _user(verified: false)),
        VerifyEmailCard(onVerified: () => verified++),
      );
      final input = find.descendant(
        of: _codeField,
        matching: find.byType(TextField),
      );
      await tester.enterText(input, '123');
      await tester.tap(_verify);
      await tester.pump();
      expect(auth.verifyCalls, 0);
      expect(find.text('Enter the 6-digit code.'), findsOneWidget);

      await tester.enterText(input, '123456');
      await tester.tap(_verify);
      await tester.pump();
      await tester.pump();
      expect(auth.lastVerifyCode, '123456');
      expect(verified, 1);
      await _dispose(tester);
    });

    testWidgets('server 422 message is shown', (tester) async {
      final auth = FakeAuthRepository()
        ..verifyError = _server(
          422,
          code: 'validation_failed',
          fields: {
            'code': ['This code has expired.'],
          },
        );
      var verified = 0;
      await _pump(
        tester,
        _controller(auth, user: _user(verified: false)),
        VerifyEmailCard(onVerified: () => verified++),
      );
      await tester.enterText(
        find.descendant(of: _codeField, matching: find.byType(TextField)),
        '111111',
      );
      await tester.tap(_verify);
      await tester.pump();
      await tester.pump();
      expect(find.text('This code has expired.'), findsOneWidget);
      expect(verified, 0);
      await _dispose(tester);
    });

    testWidgets('resend countdown disables the button then re-enables it', (
      tester,
    ) async {
      final auth = FakeAuthRepository()..resendCooldown = 42;
      await _pump(
        tester,
        _controller(auth, user: _user(verified: false)),
        const VerifyEmailCard(),
      );
      expect(_enabled(tester, _resend), isTrue);
      await tester.tap(_resend);
      await tester.pump();
      await tester.pump();
      expect(auth.resendCalls, 1);
      expect(find.text('Resend code in 0:42'), findsOneWidget);
      expect(_enabled(tester, _resend), isFalse);

      await tester.tap(_resend, warnIfMissed: false);
      await tester.pump();
      expect(auth.resendCalls, 1);

      await tester.pump(const Duration(seconds: 1));
      expect(find.text('Resend code in 0:41'), findsOneWidget);
      await tester.pump(const Duration(seconds: 41));
      expect(find.text('Resend code'), findsOneWidget);
      expect(_enabled(tester, _resend), isTrue);
      await _dispose(tester);
    });

    testWidgets('429 retry_after starts the countdown and shows the message', (
      tester,
    ) async {
      final auth = FakeAuthRepository()
        ..resendError = _server(
          429,
          code: 'code_resend_cooldown',
          message: 'Please wait before requesting another code.',
          retryAfter: 30,
        );
      await _pump(
        tester,
        _controller(auth, user: _user(verified: false)),
        const VerifyEmailCard(),
      );
      await tester.tap(_resend);
      await tester.pump();
      await tester.pump();
      expect(find.text('Resend code in 0:30'), findsOneWidget);
      expect(_enabled(tester, _resend), isFalse);
      expect(
        find.text('Please wait before requesting another code.'),
        findsOneWidget,
      );
      await _dispose(tester);
    });
  });

  group('Refresh after verification', () {
    testWidgets('verifying reloads user, activation and the plans list', (
      tester,
    ) async {
      final auth = FakeAuthRepository();
      final activation = FakeActivationRepository();
      auth.onVerified = () {
        auth.meUser = _user(verified: true);
        activation.plansToReturn = const [
          ActivationPlan(
            id: 1,
            name: 'Gold Plan',
            durationUnit: 'month',
            durationValue: 1,
            priceDisplay: 'EGP 500',
          ),
        ];
      };
      final controller = _controller(
        auth,
        activation: activation,
        user: _user(verified: false),
      );
      await _pump(tester, controller, const ActivationScreen(), screen: true);
      await tester.pump(const Duration(milliseconds: 800));
      expect(activation.plansCalls, 1);
      expect(find.text('Gold Plan'), findsNothing);
      expect(find.byKey(const ValueKey('verify-email-prompt')), findsOneWidget);

      await tester.enterText(
        find.descendant(of: _codeField, matching: find.byType(TextField)),
        '123456',
      );
      await tester.ensureVisible(_verify);
      await tester.tap(_verify);
      await tester.pump();
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 800));

      expect(auth.verifyCalls, 1);
      expect(controller.user?.emailVerified, isTrue);
      expect(activation.plansCalls, 2);
      expect(find.text('Gold Plan'), findsOneWidget);
      expect(find.byKey(const ValueKey('verify-email-prompt')), findsNothing);
      await _dispose(tester);
    });

    testWidgets('"I have verified my email" reloads the plans too', (
      tester,
    ) async {
      final auth = FakeAuthRepository();
      final activation = FakeActivationRepository();
      final controller = _controller(
        auth,
        activation: activation,
        user: _user(verified: false),
      );
      await _pump(tester, controller, const ActivationScreen(), screen: true);
      await tester.pump(const Duration(milliseconds: 800));
      expect(activation.plansCalls, 1);

      auth.meUser = _user(verified: true);
      activation.plansToReturn = const [
        ActivationPlan(id: 2, name: 'Silver Plan', priceDisplay: 'EGP 300'),
      ];
      await tester.tap(find.text("I've verified my email"));
      await tester.pump();
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 800));

      expect(activation.plansCalls, 2);
      expect(find.text('Silver Plan'), findsOneWidget);
      await _dispose(tester);
    });
  });

  group('Password reset with a code', () {
    Future<void> toCodeStep(
      WidgetTester tester,
      FakeAuthRepository auth,
    ) async {
      await tester.enterText(find.byType(TextField).first, 'a@b.co');
      await tester.tap(find.text('SEND RESET CODE'));
      await tester.pump();
      await tester.pump();
    }

    Future<void> fillReset(
      WidgetTester tester, {
      String code = '654321',
    }) async {
      await tester.enterText(
        find.descendant(
          of: find.byKey(const ValueKey('reset-code')),
          matching: find.byType(TextField),
        ),
        code,
      );
      await tester.enterText(
        find.descendant(
          of: find.byKey(const ValueKey('reset-password')),
          matching: find.byType(TextField),
        ),
        'Str0ngPassw0rd',
      );
      await tester.enterText(
        find.descendant(
          of: find.byKey(const ValueKey('reset-confirm')),
          matching: find.byType(TextField),
        ),
        'Str0ngPassw0rd',
      );
    }

    testWidgets('happy path: email, code, new password, back to sign-in', (
      tester,
    ) async {
      final auth = FakeAuthRepository();
      var back = false;
      await _pump(
        tester,
        _controller(auth),
        ForgotPasswordScreen(onBackToSignIn: () => back = true),
        screen: true,
      );
      await toCodeStep(tester, auth);
      expect(auth.lastForgotPasswordEmail, 'a@b.co');
      expect(find.byKey(const ValueKey('reset-code')), findsOneWidget);
      // Client-side cooldown after the first send.
      expect(find.text('Resend code in 1:00'), findsOneWidget);
      final resend = find.byKey(const ValueKey('reset-resend'));
      expect(_enabled(tester, resend), isFalse);

      await fillReset(tester);
      await tester.tap(find.byKey(const ValueKey('reset-submit')));
      await tester.pump();
      await tester.pump();

      expect(auth.lastReset, {
        'email': 'a@b.co',
        'code': '654321',
        'password': 'Str0ngPassw0rd',
        'password_confirmation': 'Str0ngPassw0rd',
      });
      expect(back, isTrue);
      expect(
        find.text('Your password was changed. Sign in with the new one.'),
        findsOneWidget,
      );
      await _dispose(tester);
    });

    testWidgets('server 422 on the code stays on the form with the message', (
      tester,
    ) async {
      final auth = FakeAuthRepository()
        ..resetError = _server(
          422,
          code: 'validation_failed',
          fields: {
            'code': ['The code is invalid or expired.'],
          },
        );
      var back = false;
      await _pump(
        tester,
        _controller(auth),
        ForgotPasswordScreen(onBackToSignIn: () => back = true),
        screen: true,
      );
      await toCodeStep(tester, auth);
      await fillReset(tester);
      await tester.tap(find.byKey(const ValueKey('reset-submit')));
      await tester.pump();
      await tester.pump();

      expect(find.text('The code is invalid or expired.'), findsOneWidget);
      expect(back, isFalse);
      await _dispose(tester);
    });

    testWidgets('a rejected (breached) password shows the server message', (
      tester,
    ) async {
      final auth = FakeAuthRepository()
        ..resetError = _server(
          422,
          code: 'validation_failed',
          fields: {
            'password': ['Server: this password was leaked.'],
          },
        );
      await _pump(
        tester,
        _controller(auth),
        ForgotPasswordScreen(onBackToSignIn: () {}),
        screen: true,
      );
      await toCodeStep(tester, auth);
      await fillReset(tester);
      await tester.tap(find.byKey(const ValueKey('reset-submit')));
      await tester.pump();
      await tester.pump();
      expect(find.text('Server: this password was leaked.'), findsOneWidget);
      await _dispose(tester);
    });
  });
}
