import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:mobile/app.dart';
import 'package:mobile/core/app_controller.dart';
import 'package:mobile/core/locale_store.dart';
import 'package:mobile/core/token_store.dart';
import 'package:mobile/data/models/user.dart';
import 'package:mobile/features/auth/forgot_password_screen.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'fake_activation_repository.dart';
import 'fake_ai_repository.dart';
import 'fake_auth_repository.dart';
import 'fakes.dart';

AppController _controller() => AppController(
  initialLanguageCode: 'en',
  tokenStore: MemoryTokenStore(),
  localeStore: MemoryLocaleStore(),
  auth: FakeAuthRepository(),
  activation: FakeActivationRepository(),
  train: FakeTrainRepository(),
  analytics: FakeAnalyticsRepository(),
  cardio: FakeCardioRepository(),
  progress: FakeProgressRepository(),
  ai: FakeAiRepository(),
);

Future<void> _toSignIn(WidgetTester tester, AppController controller) async {
  tester.view.physicalSize = const Size(390, 844);
  tester.view.devicePixelRatio = 1.0;
  addTearDown(tester.view.resetPhysicalSize);
  addTearDown(tester.view.resetDevicePixelRatio);
  await controller.completeOnboarding();
  await tester.pumpWidget(OneMoreRepApp(controller: controller));
  await tester.pump(const Duration(milliseconds: 120));
  await tester.pump(const Duration(milliseconds: 700));
  await tester.pump(const Duration(milliseconds: 1500));
  await tester.tap(find.text(controller.strings.splashCta));
  await tester.pumpAndSettle();
}

void main() {
  setUpAll(() async {
    await initializeDateFormatting('en');
    await initializeDateFormatting('ar');
  });
  setUp(() => SharedPreferences.setMockInitialValues({}));

  testWidgets(
    'D21: Reset password stays open when the keyboard appears (gate rebuild)',
    (tester) async {
      final controller = _controller();
      await _toSignIn(tester, controller);

      await tester.tap(find.text(controller.strings.forgotPasswordLink));
      await tester.pumpAndSettle();
      expect(find.byType(ForgotPasswordScreen), findsOneWidget);

      // The keyboard opening changes the view insets, which rebuilds the gate.
      tester.view.viewInsets = const FakeViewPadding(bottom: 300);
      addTearDown(tester.view.resetViewInsets);
      await tester.pumpAndSettle();
      // Any other gate rebuild while signed out (e.g. a locale change).
      controller.setLocale(const Locale('ar'));
      await tester.pumpAndSettle();

      expect(find.byType(ForgotPasswordScreen), findsOneWidget);
    },
  );

  testWidgets('a session expiry still drops routes pushed over the gate', (
    tester,
  ) async {
    final controller = _controller();
    controller.api.authToken = 'test-token';
    controller.user = const User(
      id: 7,
      name: 'Leonidas',
      email: 'a@b.co',
      roles: ['trainee'],
      emailVerified: true,
    );
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    await controller.completeOnboarding();
    await tester.pumpWidget(OneMoreRepApp(controller: controller));
    await tester.pumpAndSettle();

    final navigator = tester.state<NavigatorState>(
      find.byType(Navigator).first,
    );
    navigator.push(
      MaterialPageRoute<void>(
        builder: (_) => const Scaffold(body: Text('pushed-over-shell')),
      ),
    );
    await tester.pumpAndSettle();
    expect(find.text('pushed-over-shell'), findsOneWidget);

    await controller.signOut();
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 800));
    await tester.pump(const Duration(milliseconds: 800));
    expect(find.text('pushed-over-shell'), findsNothing);
  });
}
