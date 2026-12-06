import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/core/app_controller.dart';
import 'package:mobile/core/app_scope.dart';
import 'package:mobile/core/token_store.dart';
import 'package:mobile/design/app_theme.dart';
import 'package:mobile/features/auth/forgot_password_screen.dart';
import 'package:mobile/features/auth/onboarding_screen.dart';
import 'package:mobile/localization/app_strings.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'fake_auth_repository.dart';
import 'fakes.dart';

AppController _controller() => AppController(
  initialLanguageCode: 'en',
  auth: FakeAuthRepository(),
  train: FakeTrainRepository(),
  analytics: FakeAnalyticsRepository(),
  cardio: FakeCardioRepository(),
  progress: FakeProgressRepository(),
);

Widget _wrap(Widget child, [AppController? controller]) {
  return AppScope(
    controller: controller ?? _controller(),
    child: MaterialApp(
      theme: buildAppTheme(),
      home: AppStringsScope(strings: AppStrings.english, child: child),
    ),
  );
}

void main() {
  setUp(() {
    SharedPreferences.setMockInitialValues({});
  });

  group('Auth Flow Suite', () {
    testWidgets('OnboardingScreen renders slides and handles next/skip', (
      tester,
    ) async {
      var finished = false;
      await tester.pumpWidget(
        _wrap(OnboardingScreen(onFinish: () => finished = true)),
      );
      await tester.pumpAndSettle();

      expect(find.text('Welcome to One More Rep'), findsOneWidget);
      expect(find.text('Skip'), findsOneWidget);
      expect(find.text('Next'), findsOneWidget);

      await tester.tap(find.text('Next'));
      await tester.pumpAndSettle();

      expect(find.text('Train With a Coach'), findsOneWidget);

      await tester.tap(find.text('Skip'));
      await tester.pumpAndSettle();

      expect(finished, isTrue);
    });

    testWidgets('ForgotPasswordScreen requests a reset code from the API', (
      tester,
    ) async {
      var back = false;
      final auth = FakeAuthRepository();
      final ctrl = AppController(
        initialLanguageCode: 'en',
        auth: auth,
        train: FakeTrainRepository(),
        analytics: FakeAnalyticsRepository(),
        cardio: FakeCardioRepository(),
        progress: FakeProgressRepository(),
        tokenStore: MemoryTokenStore(),
      );
      await tester.pumpWidget(
        _wrap(ForgotPasswordScreen(onBackToSignIn: () => back = true), ctrl),
      );
      await tester.pumpAndSettle();

      expect(find.text('RESET PASSWORD'), findsOneWidget);
      expect(find.text('SEND RESET CODE'), findsOneWidget);

      await tester.tap(find.byType(IconButton).first);
      expect(back, isTrue);

      await tester.enterText(find.byType(TextField).at(0), 'spartan@fit.com');
      await tester.tap(find.text('SEND RESET CODE'));
      await tester.pumpAndSettle();

      expect(auth.lastForgotPasswordEmail, 'spartan@fit.com');
      expect(find.byType(SnackBar), findsOneWidget);
    });
  });
}
