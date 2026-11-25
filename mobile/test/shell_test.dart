import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/app.dart';
import 'package:mobile/core/app_controller.dart';
import 'package:mobile/core/token_store.dart';
import 'package:mobile/design/app_icons.dart';
import 'package:mobile/features/home/home_screen.dart';
import 'package:mobile/features/shell/shell_tabs.dart';
import 'package:mobile/localization/ai_strings.dart';
import 'package:mobile/localization/app_strings.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'fake_ai_repository.dart';
import 'fake_auth_repository.dart';
import 'fakes.dart';

Future<AppController> _pump(
  WidgetTester tester, {
  required Size size,
  double textScale = 1.0,
  bool arabic = false,
}) async {
  tester.view.physicalSize = size;
  tester.view.devicePixelRatio = 1.0;
  tester.platformDispatcher.textScaleFactorTestValue = textScale;
  addTearDown(tester.view.resetPhysicalSize);
  addTearDown(tester.view.resetDevicePixelRatio);
  addTearDown(tester.platformDispatcher.clearTextScaleFactorTestValue);

  final controller = AppController(
    initialLanguageCode: 'en',
    tokenStore: MemoryTokenStore(),
    auth: FakeAuthRepository(),
    train: FakeTrainRepository(assignmentsToReturn: [], sessionsToReturn: []),
    analytics: FakeAnalyticsRepository(),
    cardio: FakeCardioRepository(),
    progress: FakeProgressRepository(),
    ai: FakeAiRepository(),
  );
  controller.api.authToken = 'test-token';
  controller.user = testUser();
  if (arabic) controller.setLocale(const Locale('ar'));
  await tester.pumpWidget(OneMoreRepApp(controller: controller));
  await tester.pump(const Duration(milliseconds: 120));
  await tester.pump(const Duration(milliseconds: 700));
  return controller;
}

Finder _nav(AppTab tab) => find.byKey(ValueKey('nav-${tab.name}'));

Future<void> _open(WidgetTester tester, AppTab tab) async {
  await tester.ensureVisible(_nav(tab));
  await tester.tap(_nav(tab));
  await tester.pump();
  await tester.pump(const Duration(milliseconds: 400));
}

void main() {
  setUp(() => SharedPreferences.setMockInitialValues({}));

  testWidgets('shows exactly five destinations with the expected labels', (
    tester,
  ) async {
    await _pump(tester, size: const Size(390, 844));
    expect(find.byKey(const ValueKey('shell-bottom-bar')), findsOneWidget);
    expect(find.byKey(const ValueKey('shell-rail')), findsNothing);
    for (final tab in AppTab.values) {
      expect(_nav(tab), findsOneWidget);
    }
    expect(AppTab.values.length, 5);
    final en = AppStrings.english;
    for (final label in [
      en.navHome,
      en.navWorkout,
      en.navNutrition,
      'Spartan AI',
      en.navProfile,
    ]) {
      expect(
        find.descendant(
          of: find.byKey(const ValueKey('shell-bottom-bar')),
          matching: find.text(label),
        ),
        findsOneWidget,
        reason: label,
      );
    }
    // Long, spoken label for the AI destination.
    expect(find.bySemanticsLabel('Chat with Spartan AI'), findsOneWidget);
  });

  testWidgets('active destination uses the filled icon, inactive the regular', (
    tester,
  ) async {
    await _pump(tester, size: const Size(390, 844));
    expect(
      find.descendant(
        of: _nav(AppTab.home),
        matching: find.byIcon(AppIcons.homeActive),
      ),
      findsOneWidget,
    );
    expect(
      find.descendant(
        of: _nav(AppTab.workout),
        matching: find.byIcon(AppIcons.workout),
      ),
      findsOneWidget,
    );
    await _open(tester, AppTab.workout);
    expect(
      find.descendant(
        of: _nav(AppTab.workout),
        matching: find.byIcon(AppIcons.workoutActive),
      ),
      findsOneWidget,
    );
    expect(
      find.descendant(
        of: _nav(AppTab.home),
        matching: find.byIcon(AppIcons.home),
      ),
      findsOneWidget,
    );
  });

  testWidgets('tab state is preserved across switches', (tester) async {
    await _pump(tester, size: const Size(390, 480));
    final homeState = tester.state(find.byType(HomeScreen));
    final scrollable = find.descendant(
      of: find.byType(HomeScreen),
      matching: find.byType(CustomScrollView),
    );
    await tester.drag(scrollable, const Offset(0, -200));
    await tester.pump();
    final scrollState = tester.state<ScrollableState>(
      find.descendant(of: scrollable, matching: find.byType(Scrollable)).first,
    );
    final offset = scrollState.position.pixels;
    expect(offset, greaterThan(0));
    // The bar must not swallow the screen.
    expect(
      tester.getSize(find.byKey(const ValueKey('shell-bottom-bar'))).height,
      lessThan(120),
    );

    await _open(tester, AppTab.workout);
    await _open(tester, AppTab.spartanAi);
    expect(find.text(AppStrings.english.aiEmptyTitle), findsOneWidget);
    await _open(tester, AppTab.home);

    expect(identical(tester.state(find.byType(HomeScreen)), homeState), isTrue);
    expect(scrollState.position.pixels, offset);
  });

  testWidgets('uses the navigation rail from 600dp width', (tester) async {
    await _pump(tester, size: const Size(900, 700));
    expect(find.byKey(const ValueKey('shell-rail')), findsOneWidget);
    expect(find.byKey(const ValueKey('shell-bottom-bar')), findsNothing);
    for (final tab in AppTab.values) {
      expect(_nav(tab), findsOneWidget);
    }
    await _open(tester, AppTab.spartanAi);
    expect(find.text(AppStrings.english.aiEmptyTitle), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('bar below 600dp, rail at exactly 600dp', (tester) async {
    await _pump(tester, size: const Size(599, 800));
    expect(find.byKey(const ValueKey('shell-bottom-bar')), findsOneWidget);
    await _pump(tester, size: const Size(600, 800));
    expect(find.byKey(const ValueKey('shell-rail')), findsOneWidget);
  });

  for (final size in const [Size(320, 640), Size(640, 320)]) {
    testWidgets('no overflow at ${size.width.toInt()}x${size.height.toInt()} '
        'with text scale 1.3 across all tabs', (tester) async {
      await _pump(tester, size: size, textScale: 1.3);
      expect(tester.takeException(), isNull);
      for (final tab in AppTab.values) {
        await _open(tester, tab);
        expect(tester.takeException(), isNull, reason: tab.name);
      }
    });
  }

  testWidgets('renders in Arabic RTL with a mirrored destination order', (
    tester,
  ) async {
    await _pump(tester, size: const Size(390, 844), arabic: true);
    expect(tester.takeException(), isNull);
    expect(
      Directionality.of(tester.element(find.byKey(const ValueKey('nav-home')))),
      TextDirection.rtl,
    );
    final home = tester.getCenter(_nav(AppTab.home)).dx;
    final profile = tester.getCenter(_nav(AppTab.profile)).dx;
    expect(
      home,
      greaterThan(profile),
      reason: 'Home sits at the start (right)',
    );
    final ar = AppStrings.arabic;
    expect(find.text(ar.navProfile), findsWidgets);
    await _open(tester, AppTab.spartanAi);
    expect(find.text(ar.aiEmptyTitle), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('RTL rail sits on the right edge', (tester) async {
    await _pump(tester, size: const Size(900, 700), arabic: true);
    final rail = tester.getRect(find.byKey(const ValueKey('shell-rail')));
    expect(rail.right, 900);
    expect(tester.takeException(), isNull);
  });
}
