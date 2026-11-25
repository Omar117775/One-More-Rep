import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/app.dart';
import 'package:mobile/core/app_controller.dart';
import 'package:mobile/core/token_store.dart';

import 'fake_auth_repository.dart';
import 'fakes.dart';

AppController _controller() {
  final controller = AppController(
    initialLanguageCode: 'en',
    tokenStore: MemoryTokenStore(),
    auth: FakeAuthRepository(),
    train: FakeTrainRepository(),
    analytics: FakeAnalyticsRepository(),
  );
  controller.api.authToken = 'test-token';
  controller.user = testUser();
  return controller;
}

void main() {
  testWidgets('Arabic locale renders RTL across the shell and home screens', (
    tester,
  ) async {
    final controller = _controller()..setLocale(const Locale('ar'));
    await tester.pumpWidget(OneMoreRepApp(controller: controller));
    await tester.pump(const Duration(milliseconds: 120));
    await tester.pump(const Duration(milliseconds: 700));

    // Shell labels localized to Arabic (nav titles only appear in `wide` rail;
    // phone width uses NavigationBar which shows them too).
    expect(find.text('الرئيسية'), findsOneWidget);

    // Localized home copy from the centralized strings map.
    expect(find.text('لا يوجد برنامج نشط بعد'), findsOneWidget);
    expect(find.text('آخر ٣٠ يوماً'), findsOneWidget);

    // Directionality resolves through the widgets down the localized tree.
    final dirArabic = Directionality.of(tester.element(find.text('الرئيسية')));
    expect(dirArabic, TextDirection.rtl);
  });

  testWidgets('toggling language from Arabic back to English restores LTR', (
    tester,
  ) async {
    final controller = _controller()..setLocale(const Locale('ar'));
    await tester.pumpWidget(OneMoreRepApp(controller: controller));
    await tester.pump(const Duration(milliseconds: 400));

    controller.setLocale(const Locale('en'));
    await tester.pump(const Duration(milliseconds: 400));

    final dirEnglish = Directionality.of(tester.element(find.text('Home')));
    expect(dirEnglish, TextDirection.ltr);
    expect(find.text('Home'), findsOneWidget);
  });
}
