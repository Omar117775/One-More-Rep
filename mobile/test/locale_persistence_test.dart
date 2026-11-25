import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/app.dart';
import 'package:mobile/core/app_controller.dart';
import 'package:mobile/localization/app_strings.dart';
import 'package:mobile/core/locale_store.dart';
import 'package:mobile/core/token_store.dart';
import 'package:mobile/features/onboarding/onboarding_store.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'fake_auth_repository.dart';
import 'fakes.dart';

/// QA D19 (2026-11-12): the language chosen in Settings was held in memory
/// only, so every app restart came back in English.
AppController _controller(LocaleStore store) => AppController(
  tokenStore: MemoryTokenStore(),
  auth: FakeAuthRepository(),
  train: FakeTrainRepository(),
  analytics: FakeAnalyticsRepository(),
  cardio: FakeCardioRepository(),
  progress: FakeProgressRepository(),
  onboardingStore: MemoryOnboardingStore(),
  localeStore: store,
);

AppController _signedIn(LocaleStore store) {
  final controller = _controller(store);
  controller.api.authToken = 'test-token';
  controller.user = testUser();
  return controller;
}

void main() {
  test('fresh install starts in Arabic (RTL strings)', () async {
    final controller = _controller(MemoryLocaleStore());
    expect(controller.locale, defaultLocale);
    expect(controller.isArabic, isTrue);
    await controller.loadLocale();
    expect(controller.isArabic, isTrue);
    expect(controller.strings, same(AppStrings.arabic));
  });

  testWidgets('fresh install renders Arabic strings with RTL direction', (
    tester,
  ) async {
    final controller = _signedIn(MemoryLocaleStore());
    await tester.pumpWidget(OneMoreRepApp(controller: controller));
    await tester.pump(const Duration(milliseconds: 120));
    await tester.pump(const Duration(milliseconds: 700));
    final context = tester.element(find.byType(Scaffold).first);
    expect(Directionality.of(context), TextDirection.rtl);
    expect(AppStrings.of(context), same(AppStrings.arabic));
  });

  testWidgets('saved English renders English strings with LTR direction', (
    tester,
  ) async {
    final controller = _signedIn(MemoryLocaleStore('en'));
    await tester.pumpWidget(OneMoreRepApp(controller: controller));
    await tester.pump(const Duration(milliseconds: 120));
    await tester.pump(const Duration(milliseconds: 700));
    final context = tester.element(find.byType(Scaffold).first);
    expect(Directionality.of(context), TextDirection.ltr);
    expect(AppStrings.of(context), same(AppStrings.english));
  });

  test(
    'an explicit English choice persists and is never forced back',
    () async {
      final store = MemoryLocaleStore();
      final first = _controller(store);
      first.setLocale(const Locale('en'));
      expect(store.value, 'en');

      final restarted = _controller(store);
      expect(restarted.isArabic, isTrue); // before the saved value loads
      await restarted.loadLocale();
      expect(restarted.isArabic, isFalse);
      expect(store.value, 'en');
    },
  );

  test('a chosen language survives an app restart (both directions)', () async {
    final store = MemoryLocaleStore();
    _controller(store)
      ..setLocale(const Locale('en'))
      ..setLocale(const Locale('ar'));
    expect(store.value, 'ar');
    final restarted = _controller(store);
    await restarted.loadLocale();
    expect(restarted.isArabic, isTrue);
  });

  test('a choice made before the saved value loads wins', () async {
    final controller = _controller(MemoryLocaleStore('ar'));
    controller.setLocale(const Locale('en'));
    await controller.loadLocale();
    expect(controller.isArabic, isFalse);
  });

  test('unsupported saved values fall back to Arabic', () async {
    final controller = _controller(MemoryLocaleStore('xx'));
    await controller.loadLocale();
    expect(controller.locale, defaultLocale);
    expect(controller.locale.languageCode, 'ar');
  });

  test('requesting an unsupported locale falls back to Arabic', () {
    final controller = _controller(MemoryLocaleStore())
      ..setLocale(const Locale('en'))
      ..setLocale(const Locale('fr'));
    expect(controller.locale.languageCode, 'ar');
  });

  test('PrefsLocaleStore round-trips through shared preferences', () async {
    SharedPreferences.setMockInitialValues({});
    final store = PrefsLocaleStore();
    expect(await store.read(), isNull);
    await store.write('ar');
    expect(await store.read(), 'ar');
  });
}
