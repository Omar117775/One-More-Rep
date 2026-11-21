import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/core/app_controller.dart';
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

void main() {
  test('a chosen language survives an app restart', () async {
    final store = MemoryLocaleStore();
    final first = _controller(store);
    first.setLocale(const Locale('ar'));
    expect(store.value, 'ar');

    final restarted = _controller(store);
    expect(restarted.isArabic, isFalse);
    await restarted.loadLocale();
    expect(restarted.isArabic, isTrue);
  });

  test('a choice made before the saved value loads wins', () async {
    final controller = _controller(MemoryLocaleStore('ar'));
    controller.setLocale(const Locale('en'));
    await controller.loadLocale();
    expect(controller.isArabic, isFalse);
  });

  test('unsupported saved values fall back to English', () async {
    final controller = _controller(MemoryLocaleStore('xx'));
    await controller.loadLocale();
    expect(controller.locale.languageCode, 'en');
  });

  test('PrefsLocaleStore round-trips through shared preferences', () async {
    SharedPreferences.setMockInitialValues({});
    final store = PrefsLocaleStore();
    expect(await store.read(), isNull);
    await store.write('ar');
    expect(await store.read(), 'ar');
  });
}
