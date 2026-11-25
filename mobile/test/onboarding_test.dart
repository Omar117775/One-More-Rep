import 'dart:ui';

import 'package:flutter/material.dart';
import 'package:flutter/rendering.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/app.dart';
import 'package:mobile/core/app_controller.dart';
import 'package:mobile/core/app_scope.dart';
import 'package:mobile/core/token_store.dart';
import 'package:mobile/design/app_icons.dart';
import 'package:mobile/design/app_theme.dart';
import 'package:mobile/features/auth/onboarding_screen.dart';
import 'package:mobile/features/onboarding/onboarding_painters.dart';
import 'package:mobile/features/onboarding/onboarding_store.dart';
import 'package:mobile/features/settings/settings_screen.dart';
import 'package:mobile/localization/app_strings.dart';
import 'package:mobile/localization/onboarding_strings.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'fake_auth_repository.dart';
import 'fakes.dart';

AppController _controller({OnboardingStore? store}) => AppController(
  initialLanguageCode: 'en',
  tokenStore: MemoryTokenStore(),
  auth: FakeAuthRepository(),
  train: FakeTrainRepository(),
  analytics: FakeAnalyticsRepository(),
  cardio: FakeCardioRepository(),
  progress: FakeProgressRepository(),
  onboardingStore: store ?? MemoryOnboardingStore(),
);

Widget _screen({
  required VoidCallback onFinish,
  bool arabic = false,
  bool reducedMotion = false,
}) {
  final strings = arabic ? AppStrings.arabic : AppStrings.english;
  return AppScope(
    controller: _controller(),
    child: MaterialApp(
      theme: buildAppTheme(),
      locale: Locale(arabic ? 'ar' : 'en'),
      builder: (context, child) => AppStringsScope(
        strings: strings,
        child: Directionality(
          textDirection: arabic ? TextDirection.rtl : TextDirection.ltr,
          child: reducedMotion
              ? MediaQuery(
                  data: MediaQuery.of(context)
                      .copyWith(disableAnimations: true),
                  child: child!,
                )
              : child!,
        ),
      ),
      home: OnboardingScreen(onFinish: onFinish),
    ),
  );
}

bool _fontsLoaded = false;

Future<void> _loadAppFonts() async {
  if (_fontsLoaded) return;
  const families = {
    'BarlowCondensed': [
      'assets/fonts/barlowcondensed/BarlowCondensed-SemiBold.ttf',
      'assets/fonts/barlowcondensed/BarlowCondensed-Bold.ttf',
      'assets/fonts/barlowcondensed/BarlowCondensed-ExtraBold.ttf',
    ],
    'Manrope': [
      'assets/fonts/static/Manrope-Regular.ttf',
      'assets/fonts/static/Manrope-Medium.ttf',
      'assets/fonts/static/Manrope-SemiBold.ttf',
      'assets/fonts/static/Manrope-Bold.ttf',
    ],
  };
  for (final entry in families.entries) {
    final loader = FontLoader(entry.key);
    for (final asset in entry.value) {
      loader.addFont(rootBundle.load(asset));
    }
    await loader.load();
  }
  _fontsLoaded = true;
}

void _size(WidgetTester tester, Size size, [double textScale = 1]) {
  tester.view.physicalSize = size;
  tester.view.devicePixelRatio = 1.0;
  tester.platformDispatcher.textScaleFactorTestValue = textScale;
  addTearDown(tester.view.resetPhysicalSize);
  addTearDown(tester.view.resetDevicePixelRatio);
  addTearDown(tester.platformDispatcher.clearTextScaleFactorTestValue);
}

void main() {
  setUp(() => SharedPreferences.setMockInitialValues({}));

  final en = AppStrings.english;

  group('seven screens', () {
    testWidgets('all seven in order with Previous from screen 2 and '
        'Get Started on the last', (tester) async {
      var finished = 0;
      await tester.pumpWidget(_screen(onFinish: () => finished++));
      await tester.pumpAndSettle();

      expect(find.byKey(const Key('onboarding-previous')), findsNothing);
      for (var i = 0; i < 7; i++) {
        expect(find.text(en.onbTitle(i)), findsOneWidget, reason: 'screen $i');
        expect(find.text(en.onbDescription(i)), findsOneWidget);
        expect(
          find.text(
            en.onbStepOf
                .replaceAll('{n}', '${i + 1}')
                .replaceAll('{total}', '7'),
          ),
          findsOneWidget,
        );
        if (i > 0) {
          expect(find.byKey(const Key('onboarding-previous')), findsOneWidget);
        }
        if (i < 6) {
          expect(find.text('Next'), findsOneWidget);
          expect(find.text('Get Started'), findsNothing);
          expect(find.byKey(const Key('onboarding-skip')), findsOneWidget);
          await tester.tap(find.byKey(const Key('onboarding-next')));
          await tester.pumpAndSettle();
        }
      }
      expect(find.text('Get Started'), findsOneWidget);
      final skipVisibility = tester.widget<Visibility>(
        find.ancestor(
          of: find.byKey(const Key('onboarding-skip')),
          matching: find.byType(Visibility),
        ),
      );
      expect(skipVisibility.visible, isFalse);
      expect(finished, 0);
      await tester.tap(find.text('Get Started'));
      await tester.pumpAndSettle();
      expect(finished, 1);
    });

    testWidgets('titles match the owner list', (tester) async {
      expect(
        [for (var i = 0; i < 7; i++) en.onbTitle(i)],
        [
          'Welcome to One More Rep',
          'Train With a Coach',
          'Independent Workout Plans',
          'Exercise Tracking & Performance Progress',
          'Nutrition Planning',
          'Chat with Spartan AI',
          'Your Personal Fitness Journey',
        ],
      );
    });

    testWidgets('RTL arrows rely on matchTextDirection (no manual swap)', (
      tester,
    ) async {
      // Device QA 2026-11-22: the screen swapped arrowBack/arrowForward by hand
      // in RTL while the icons already mirror themselves, so Arabic showed
      // "التالي →". Next must use arrowForward and Previous arrowBack in both
      // directions; matchTextDirection renders them as ← / → in RTL.
      IconData iconOf(String key) => tester
          .widget<Icon>(
            find.descendant(
              of: find.byKey(Key(key)),
              matching: find.byType(Icon),
            ),
          )
          .icon!;

      for (final arabic in [true, false]) {
        await tester.pumpWidget(_screen(onFinish: () {}, arabic: arabic));
        await tester.pumpAndSettle();
        expect(iconOf('onboarding-next'), AppIcons.arrowForward);
        await tester.tap(find.byKey(const Key('onboarding-next')));
        await tester.pumpAndSettle();
        expect(iconOf('onboarding-previous'), AppIcons.arrowBack);
      }
      expect(AppIcons.arrowForward.matchTextDirection, isTrue);
      expect(AppIcons.arrowBack.matchTextDirection, isTrue);
    });

    testWidgets('Previous goes back one screen', (tester) async {
      await tester.pumpWidget(_screen(onFinish: () {}));
      await tester.pumpAndSettle();
      await tester.tap(find.byKey(const Key('onboarding-next')));
      await tester.pumpAndSettle();
      await tester.tap(find.byKey(const Key('onboarding-next')));
      await tester.pumpAndSettle();
      expect(find.text(en.onbTitle(2)), findsOneWidget);
      await tester.tap(find.byKey(const Key('onboarding-previous')));
      await tester.pumpAndSettle();
      expect(find.text(en.onbTitle(1)), findsOneWidget);
      await tester.tap(find.byKey(const Key('onboarding-previous')));
      await tester.pumpAndSettle();
      expect(find.text(en.onbTitle(0)), findsOneWidget);
      expect(find.byKey(const Key('onboarding-previous')), findsNothing);
    });

    testWidgets('Skip finishes from any screen', (tester) async {
      var finished = 0;
      await tester.pumpWidget(_screen(onFinish: () => finished++));
      await tester.pumpAndSettle();
      await tester.tap(find.byKey(const Key('onboarding-next')));
      await tester.pumpAndSettle();
      await tester.tap(find.byKey(const Key('onboarding-skip')));
      await tester.pump();
      expect(finished, 1);
    });

    testWidgets('swiping moves between screens', (tester) async {
      await tester.pumpWidget(_screen(onFinish: () {}));
      await tester.pumpAndSettle();
      await tester.fling(find.byType(PageView), const Offset(-400, 0), 1000);
      await tester.pumpAndSettle();
      expect(find.text(en.onbTitle(1)), findsOneWidget);
    });
  });

  group('illustrations', () {
    testWidgets('each screen draws its own code-made illustration', (
      tester,
    ) async {
      await tester.pumpWidget(_screen(onFinish: () {}));
      await tester.pumpAndSettle();
      for (var i = 0; i < 7; i++) {
        final painters = tester
            .widgetList<CustomPaint>(find.byType(CustomPaint))
            .map((p) => p.painter)
            .whereType<OnboardingIllustrationPainter>()
            .where((p) => p.index == i);
        expect(painters, isNotEmpty, reason: 'illustration $i');
        if (i < 6) {
          await tester.tap(find.byKey(const Key('onboarding-next')));
          await tester.pumpAndSettle();
        }
      }
    });

    test('every scene paints at several sizes and progress values', () {
      for (var i = 0; i < OnboardingIllustrationPainter.sceneCount; i++) {
        for (final progress in [0.0, 0.5, 1.0]) {
          final painter = OnboardingIllustrationPainter(i, progress: progress);
          for (final size in [const Size(120, 90), const Size(600, 300)]) {
            final recorder = PictureRecorder();
            painter.paint(Canvas(recorder), size);
            recorder.endRecording().dispose();
          }
        }
      }
    });

    testWidgets('illustrations are exposed as images with a text alternative', (
      tester,
    ) async {
      final handle = tester.ensureSemantics();
      await tester.pumpWidget(_screen(onFinish: () {}));
      await tester.pumpAndSettle();
      expect(find.bySemanticsLabel(en.onbIllustration(0)), findsOneWidget);
      handle.dispose();
    });

    testWidgets('reduced motion renders the final frame at once', (
      tester,
    ) async {
      await tester.pumpWidget(_screen(onFinish: () {}, reducedMotion: true));
      await tester.pump();
      expect(tester.hasRunningAnimations, isFalse);
      final painter = tester
          .widgetList<CustomPaint>(find.byType(CustomPaint))
          .map((p) => p.painter)
          .whereType<OnboardingIllustrationPainter>()
          .first;
      expect(painter.progress, 1);
    });
  });

  group('accessibility, RTL and responsive layout', () {
    testWidgets('headings and progress have semantics', (tester) async {
      final handle = tester.ensureSemantics();
      await tester.pumpWidget(_screen(onFinish: () {}));
      await tester.pumpAndSettle();
      expect(find.bySemanticsLabel('Step 1 of 7'), findsOneWidget);
      expect(
        tester.getSemantics(find.text(en.onbTitle(0))),
        matchesSemantics(isHeader: true, label: en.onbTitle(0)),
      );
      handle.dispose();
    });

    for (final arabic in [false, true]) {
      final lang = arabic ? 'ar' : 'en';
      final strings = arabic ? AppStrings.arabic : AppStrings.english;

      testWidgets('walks all screens without overflow ($lang)', (tester) async {
        _size(tester, const Size(320, 568), 1.3);
        await tester.pumpWidget(_screen(onFinish: () {}, arabic: arabic));
        await tester.pumpAndSettle();
        for (var i = 0; i < 7; i++) {
          expect(find.text(strings.onbTitle(i)), findsOneWidget);
          expect(tester.takeException(), isNull, reason: 'screen $i');
          if (i < 6) {
            await tester.tap(find.byKey(const Key('onboarding-next')));
            await tester.pumpAndSettle();
          }
        }
        expect(
          Directionality.of(tester.element(find.text(strings.onbTitle(6)))),
          arabic ? TextDirection.rtl : TextDirection.ltr,
        );
      });

      testWidgets('D1: Previous and Next are equal and "Previous" is not '
          'truncated on a Pixel 7 width ($lang)', (tester) async {
        // Real app fonts: the default test font has square glyphs and cannot
        // measure truncation the way the phone renders it.
        await _loadAppFonts();
        _size(tester, const Size(411, 914));
        await tester.pumpWidget(_screen(onFinish: () {}, arabic: arabic));
        await tester.pumpAndSettle();
        await tester.tap(find.byKey(const Key('onboarding-next')));
        await tester.pumpAndSettle();

        final previous = find.byKey(const Key('onboarding-previous'));
        final next = find.byKey(const Key('onboarding-next'));
        expect(
          tester.getSize(previous).width,
          moreOrLessEquals(tester.getSize(next).width, epsilon: 1),
        );
        final label = tester.renderObject<RenderParagraph>(
          find.descendant(
            of: previous,
            matching: find.text(strings.onbPrevious),
          ),
        );
        expect(label.didExceedMaxLines, isFalse);
      });

      testWidgets('wide landscape layout ($lang)', (tester) async {
        _size(tester, const Size(1000, 500));
        await tester.pumpWidget(_screen(onFinish: () {}, arabic: arabic));
        await tester.pumpAndSettle();
        expect(tester.takeException(), isNull);
        expect(find.text(strings.onbTitle(0)), findsOneWidget);
      });
    }
  });

  group('first launch gate', () {
    Future<void> enterArena(WidgetTester tester) async {
      await tester.pump(const Duration(milliseconds: 120));
      await tester.pump(const Duration(milliseconds: 1500));
      await tester.tap(find.text(en.splashCta));
      await tester.pumpAndSettle();
    }

    testWidgets('first launch: splash, onboarding, then registration; '
        'completion is persisted and is not activation', (tester) async {
      _size(tester, const Size(390, 844));
      final store = MemoryOnboardingStore();
      final controller = _controller(store: store);
      await tester.pumpWidget(OneMoreRepApp(controller: controller));
      await enterArena(tester);

      expect(find.text(en.onbTitle(0)), findsOneWidget);
      expect(store.complete, isFalse);
      await tester.tap(find.byKey(const Key('onboarding-skip')));
      await tester.pumpAndSettle();

      expect(store.complete, isTrue);
      expect(controller.onboardingComplete, isTrue);
      expect(controller.isSignedIn, isFalse, reason: 'not activated');
      expect(find.byKey(const ValueKey('register-terms')), findsOneWidget);
      expect(find.text('WELCOME BACK'), findsNothing);
    });

    testWidgets('later launches skip the onboarding', (tester) async {
      _size(tester, const Size(390, 844));
      final controller = _controller(
        store: MemoryOnboardingStore(complete: true),
      );
      await tester.pumpWidget(OneMoreRepApp(controller: controller));
      await enterArena(tester);
      expect(find.text(en.onbTitle(0)), findsNothing);
      expect(find.text('WELCOME BACK'), findsOneWidget);
    });

    test('preferences store round-trips and defaults to not seen', () async {
      SharedPreferences.setMockInitialValues({});
      final store = PrefsOnboardingStore();
      expect(await store.isComplete(), isFalse);
      await store.markComplete();
      expect(await PrefsOnboardingStore().isComplete(), isTrue);
    });
  });

  group('replay', () {
    testWidgets('Settings has "Replay onboarding" that reopens the intro', (
      tester,
    ) async {
      _size(tester, const Size(390, 844));
      final controller = _controller(
        store: MemoryOnboardingStore(complete: true),
      );
      await tester.pumpWidget(
        AppScope(
          controller: controller,
          child: MaterialApp(
            theme: buildAppTheme(),
            builder: (context, child) =>
                AppStringsScope(strings: en, child: child!),
            home: const SettingsScreen(),
          ),
        ),
      );
      await tester.pumpAndSettle();
      await tester.tap(find.text(en.onbReplay));
      await tester.pumpAndSettle();
      expect(find.text(en.onbTitle(0)), findsOneWidget);

      await tester.tap(find.byKey(const Key('onboarding-skip')));
      await tester.pumpAndSettle();
      expect(
        find.text(en.onbReplay),
        findsOneWidget,
        reason: 'back in settings',
      );
      expect(controller.onboardingStore, isA<MemoryOnboardingStore>());
    });
  });
}
