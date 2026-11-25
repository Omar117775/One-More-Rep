import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/components/language_toggle_button.dart';
import 'package:mobile/core/app_controller.dart';
import 'package:mobile/core/app_scope.dart';
import 'package:mobile/core/locale_store.dart';
import 'package:mobile/core/token_store.dart';
import 'package:mobile/design/app_theme.dart';
import 'package:mobile/features/auth/forgot_password_screen.dart';
import 'package:mobile/features/auth/onboarding_screen.dart';
import 'package:mobile/features/auth/register_screen.dart';
import 'package:mobile/features/auth/sign_in_screen.dart';
import 'package:mobile/features/onboarding/onboarding_store.dart';
import 'package:mobile/features/splash/splash_screen.dart';
import 'package:mobile/localization/app_strings.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'fake_auth_repository.dart';
import 'fakes.dart';

AppController _controller(LocaleStore store) => AppController(
  tokenStore: MemoryTokenStore(),
  auth: FakeAuthRepository(),
  train: FakeTrainRepository(),
  analytics: FakeAnalyticsRepository(),
  cardio: FakeCardioRepository(),
  progress: FakeProgressRepository(),
  onboardingStore: MemoryOnboardingStore(complete: true),
  localeStore: store,
);

/// Mirrors the app root: strings and locale follow the controller.
Widget _host(AppController controller, Widget home) => AppScope(
  controller: controller,
  child: AnimatedBuilder(
    animation: controller,
    builder: (context, _) => MaterialApp(
      theme: buildAppTheme(),
      locale: controller.locale,
      supportedLocales: supportedLocales,
      // Same delegates as the app root (lib/app.dart): Arabic needs the global
      // Material/Widgets/Cupertino localizations, the defaults are English-only.
      localizationsDelegates: const [
        GlobalMaterialLocalizations.delegate,
        GlobalWidgetsLocalizations.delegate,
        GlobalCupertinoLocalizations.delegate,
      ],
      builder: (context, child) =>
          AppStringsScope(strings: controller.strings, child: child!),
      home: home,
    ),
  ),
);

TextDirection _dir(WidgetTester tester) =>
    Directionality.of(tester.element(find.byType(Scaffold).first));

final _toggle = find.byKey(const Key('language-toggle'));

void main() {
  setUp(() => SharedPreferences.setMockInitialValues({}));

  testWidgets('splash toggle switches to English/LTR and back, persisting', (
    tester,
  ) async {
    final store = MemoryLocaleStore();
    final controller = _controller(store);
    await tester.pumpWidget(
      _host(controller, SplashScreen(onEnterArena: () {})),
    );
    await tester.pump(const Duration(seconds: 3));

    expect(_dir(tester), TextDirection.rtl);
    expect(find.text('English'), findsOneWidget);
    expect(tester.getSize(_toggle).height, greaterThanOrEqualTo(48));

    await tester.tap(_toggle);
    await tester.pump(const Duration(seconds: 1));
    expect(_dir(tester), TextDirection.ltr);
    expect(store.value, 'en');
    expect(find.text(AppStrings.english.splashCta), findsOneWidget);
    expect(find.text('العربية'), findsOneWidget);

    await tester.tap(_toggle);
    await tester.pump(const Duration(seconds: 1));
    expect(_dir(tester), TextDirection.rtl);
    expect(store.value, 'ar');
    expect(find.text(AppStrings.arabic.splashCta), findsOneWidget);
  });

  testWidgets('the toggle is an activatable button for screen readers', (
    tester,
  ) async {
    // Device QA 2026-11-22: excludeSemantics had removed the tap action.
    final handle = tester.ensureSemantics();
    final store = MemoryLocaleStore();
    final controller = _controller(store);
    await tester.pumpWidget(
      _host(controller, SplashScreen(onEnterArena: () {})),
    );
    await tester.pump(const Duration(seconds: 3));

    expect(
      tester.getSemantics(_toggle),
      isSemantics(label: 'English', isButton: true, hasTapAction: true),
    );

    tester.semantics.tap(find.semantics.byLabel('English'));
    await tester.pump(const Duration(seconds: 1));
    expect(store.value, 'en');
    expect(_dir(tester), TextDirection.ltr);
    handle.dispose();
  });

  for (final entry in <String, Widget Function()>{
    'sign-in': () => const SignInScreen(),
    'register': () => RegisterScreen(onBackToSignIn: () {}),
    'forgot-password': () => ForgotPasswordScreen(onBackToSignIn: () {}),
    'onboarding': () => OnboardingScreen(onFinish: () {}),
  }.entries) {
    testWidgets('${entry.key} shows the toggle and switches language', (
      tester,
    ) async {
      tester.view.physicalSize = const Size(320, 640);
      tester.view.devicePixelRatio = 1.0;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);
      final store = MemoryLocaleStore();
      final controller = _controller(store);
      await tester.pumpWidget(_host(controller, entry.value()));
      await tester.pump(const Duration(seconds: 1));

      expect(_toggle, findsOneWidget);
      expect(find.byType(LanguageToggleButton), findsOneWidget);
      expect(tester.takeException(), isNull);
      await tester.tap(_toggle);
      await tester.pump(const Duration(seconds: 1));
      expect(controller.isArabic, isFalse);
      expect(store.value, 'en');
      expect(tester.takeException(), isNull);
    });
  }
}
