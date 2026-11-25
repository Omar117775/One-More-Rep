import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:mobile/components/progress_ring.dart';
import 'package:mobile/core/app_controller.dart';
import 'package:mobile/core/app_scope.dart';
import 'package:mobile/core/token_store.dart';
import 'package:mobile/data/models/assignment.dart';
import 'package:mobile/design/app_theme.dart';
import 'package:mobile/design/tokens.dart';
import 'package:mobile/features/train/rest_timer_controller.dart';
import 'package:mobile/features/train/session_draft_store.dart';
import 'package:mobile/features/train/session_log_screen.dart';
import 'package:mobile/localization/app_strings.dart';

import 'fake_auth_repository.dart';
import 'fake_program_repository.dart';
import 'fakes.dart';

class _Clock {
  DateTime now = DateTime(2026, 11, 3, 10);
  Duration mono = Duration.zero;
  DateTime call() => now;
  Duration elapsed() => mono;

  void advance(Duration d) {
    now = now.add(d);
    mono += d;
  }
}

ProgramExercise _exercise({
  required int id,
  required String name,
  int sets = 2,
  int? rest,
}) => ProgramExercise(
  id: id,
  exerciseId: id,
  targetSets: sets,
  targetRepsMin: 8,
  targetRepsMax: 10,
  targetWeightKg: 60,
  restSeconds: rest,
  exercise: ExerciseInfo(id: id, name: name, metricType: 'weight_reps'),
);

AppController _appController({
  RestTimerService? restTimer,
  RestTimerSettings? restSettings,
}) {
  final controller = AppController(
    initialLanguageCode: 'en',
    restTimer: restTimer,
    restSettings: restSettings,
    tokenStore: MemoryTokenStore(),
    auth: FakeAuthRepository(),
    train: FakeTrainRepository(),
    analytics: FakeAnalyticsRepository(),
    cardio: FakeCardioRepository(),
    progress: FakeProgressRepository(),
    sessionDrafts: MemorySessionDraftStore(),
  );
  controller.api.authToken = 'test-token';
  controller.user = testUser();
  return controller;
}

class _Rig {
  _Rig({
    List<ProgramExercise>? exercises,
    RestTimerSettings? settings,
    this.arabic = false,
    this.reducedMotion = false,
  }) : clock = _Clock(),
       settings = settings ?? RestTimerSettings(persist: false) {
    timer = RestTimerService(
      clock: clock.call,
      monotonic: clock.elapsed,
      store: MemoryRestTimerStore(),
    );
    app = _appController(restTimer: timer, restSettings: this.settings);
    final plan = fakeProgram(
      exercises: exercises ?? [_exercise(id: 1, name: 'Bench Press', rest: 45)],
    );
    screen = SessionLogScreen(
      assignment: plan.assignment,
      day: plan.days.first,
    );
  }

  final _Clock clock;
  final RestTimerSettings settings;
  final bool arabic;
  final bool reducedMotion;
  late final RestTimerService timer;
  late final AppController app;
  late final SessionLogScreen screen;

  Widget build() {
    final strings = arabic ? AppStrings.arabic : AppStrings.english;
    final Widget home = reducedMotion
        ? Builder(
            builder: (context) => MediaQuery(
              data: MediaQuery.of(context).copyWith(disableAnimations: true),
              child: screen,
            ),
          )
        : screen;
    return AppScope(
      controller: app,
      child: MaterialApp(
        theme: buildAppTheme(),
        locale: Locale(arabic ? 'ar' : 'en'),
        // Same placement as the real app: strings above the navigator, so
        // bottom sheets resolve them too.
        builder: (context, child) => AppStringsScope(
          strings: strings,
          child: Directionality(
            textDirection: arabic ? TextDirection.rtl : TextDirection.ltr,
            child: child!,
          ),
        ),
        home: home,
      ),
    );
  }

  Future<void> advance(WidgetTester tester, Duration d) async {
    clock.advance(d);
    await tester.pump(d);
  }
}

_Rig? _current;

/// testWidgets that unmounts the screen and disposes the rig's timer before
/// the framework checks for pending timers.
void rigTest(String name, Future<void> Function(WidgetTester tester) body) {
  testWidgets(name, (tester) async {
    await body(tester);
    await tester.pumpWidget(const SizedBox());
    _current?.timer.dispose();
    _current = null;
  });
}

Future<void> _open(WidgetTester tester, _Rig rig) async {
  _current = rig;
  await tester.pumpWidget(rig.build());
  await tester.pump();
  await tester.pump(const Duration(milliseconds: 50));
}

/// The countdown text inside the progress ring.
Finder _ringText(String text) => find.descendant(
  of: find.byType(OmrProgressRing),
  matching: find.text(text),
);

Finder _setCheckbox(int index) => find.byType(Checkbox).at(index);

Future<void> _tapSet(WidgetTester tester, int index) async {
  await tester.ensureVisible(_setCheckbox(index));
  await tester.tap(_setCheckbox(index));
  await tester.pump();
}

void _clean(WidgetTester tester) {
  final error = tester.takeException();
  expect(
    error,
    isNull,
    reason: error is FlutterError ? error.toStringDeep() : '$error',
  );
}

void main() {
  setUpAll(() async {
    await initializeDateFormatting('en');
    await initializeDateFormatting('ar');
  });

  void mockPlatform(WidgetTester tester, List<String> calls) {
    tester.binding.defaultBinaryMessenger.setMockMethodCallHandler(
      SystemChannels.platform,
      (call) async {
        if (call.method.startsWith('HapticFeedback') ||
            call.method.startsWith('SystemSound')) {
          calls.add('${call.method}:${call.arguments}');
        }
        return null;
      },
    );
    addTearDown(
      () => tester.binding.defaultBinaryMessenger.setMockMethodCallHandler(
        SystemChannels.platform,
        null,
      ),
    );
  }

  group('set tracking', () {
    rigTest('shows set rows, per-exercise and overall progress', (
      tester,
    ) async {
      final rig = _Rig(
        exercises: [
          _exercise(id: 1, name: 'Bench Press', sets: 3, rest: 45),
          _exercise(id: 2, name: 'Row', sets: 2),
        ],
      );
      await _open(tester, rig);

      expect(find.byType(Checkbox), findsNWidgets(5));
      expect(find.text('Sets completed'), findsOneWidget);
      expect(find.text('0/5'), findsOneWidget);
      expect(find.byKey(const Key('sets-done-1')), findsOneWidget);
      expect(
        tester.widget<Text>(find.byKey(const Key('sets-done-1'))).data,
        '0/3 sets',
      );

      await _tapSet(tester, 0);
      await tester.drag(find.byType(ListView), const Offset(0, 600));
      await tester.pump();
      expect(find.text('1/5'), findsOneWidget);
      expect(
        tester.widget<Text>(find.byKey(const Key('sets-done-1'))).data,
        '1/3 sets',
      );
    });

    rigTest('target shows next to actual values once they differ', (
      tester,
    ) async {
      final rig = _Rig();
      await _open(tester, rig);
      expect(find.byKey(const Key('set-target-1')), findsNothing);
      await tester.enterText(find.byType(TextField).first, '70');
      await tester.pump();
      expect(find.byKey(const Key('set-target-1')), findsOneWidget);
      expect(find.textContaining('Target: 60 kg x 8-10'), findsOneWidget);
    });
  });

  group('auto-start', () {
    rigTest('completing a set starts the timer with rest_seconds', (
      tester,
    ) async {
      final rig = _Rig();
      await _open(tester, rig);
      expect(rig.timer.status, RestTimerStatus.idle);
      expect(find.byKey(const Key('rest-timer-panel')), findsNothing);

      await _tapSet(tester, 0);
      expect(rig.timer.status, RestTimerStatus.running);
      expect(rig.timer.value.total, const Duration(seconds: 45));
      expect(find.byKey(const Key('rest-timer-panel')), findsOneWidget);
      expect(_ringText('00:45'), findsOneWidget);
      expect(find.text('Resting'), findsOneWidget);

      await rig.advance(tester, const Duration(seconds: 5));
      expect(_ringText('00:40'), findsOneWidget);
    });

    rigTest('defaults to 90 s when the exercise has no rest target', (
      tester,
    ) async {
      final rig = _Rig(exercises: [_exercise(id: 1, name: 'Squat')]);
      await _open(tester, rig);
      await _tapSet(tester, 0);
      expect(rig.timer.value.total, const Duration(seconds: 90));
      expect(_ringText('01:30'), findsOneWidget);
    });

    rigTest('does not start after the last remaining set', (tester) async {
      final rig = _Rig(
        exercises: [_exercise(id: 1, name: 'Bench Press', sets: 1, rest: 45)],
      );
      await _open(tester, rig);
      await _tapSet(tester, 0);
      expect(rig.timer.status, RestTimerStatus.idle);
    });

    rigTest('unticking a set never starts the timer', (tester) async {
      final rig = _Rig();
      await _open(tester, rig);
      await _tapSet(tester, 0);
      rig.timer.skip();
      await tester.pump();
      await _tapSet(tester, 0);
      expect(rig.timer.status, RestTimerStatus.idle);
    });

    rigTest('the auto-start setting disables it', (tester) async {
      final rig = _Rig(
        settings: RestTimerSettings(persist: false, autoStart: false),
      );
      await _open(tester, rig);
      await _tapSet(tester, 0);
      expect(rig.timer.status, RestTimerStatus.idle);
      expect(find.byKey(const Key('rest-timer-panel')), findsNothing);
    });

    rigTest('settings sheet toggles auto-start', (tester) async {
      final rig = _Rig();
      await _open(tester, rig);
      await _tapSet(tester, 0);
      await tester.tap(find.byTooltip('Rest timer settings'));
      await tester.pumpAndSettle();
      expect(find.text('Auto-start rest timer'), findsOneWidget);
      await tester.tap(find.text('Auto-start rest timer'));
      await tester.pump();
      expect(rig.settings.autoStart, isFalse);
      await tester.tap(find.text('Sound'));
      await tester.tap(find.text('Vibration'));
      await tester.pump();
      expect(rig.settings.sound, isFalse);
      expect(rig.settings.vibration, isFalse);
    });
  });

  group('single sequential timer', () {
    rigTest('a second set completed during rest is rejected', (tester) async {
      final rig = _Rig(
        exercises: [_exercise(id: 1, name: 'Bench Press', sets: 3, rest: 45)],
      );
      await _open(tester, rig);
      await _tapSet(tester, 0);
      await rig.advance(tester, const Duration(seconds: 5));
      await _tapSet(tester, 1);
      await _tapSet(tester, 1);
      expect(rig.timer.binding?.setIndex, 0);
      expect(rig.timer.value.remainingSeconds, 40);
      expect(rig.timer.status, RestTimerStatus.running);
    });

    rigTest('zero does not auto-start; the next set completion does', (
      tester,
    ) async {
      final rig = _Rig(
        exercises: [_exercise(id: 1, name: 'Bench Press', sets: 3, rest: 45)],
      );
      await _open(tester, rig);
      await _tapSet(tester, 0);
      await rig.advance(tester, const Duration(seconds: 46));
      await tester.pump(const Duration(milliseconds: 400));
      expect(rig.timer.status, RestTimerStatus.done);
      expect(find.text('Rest complete'), findsOneWidget);

      await rig.advance(tester, const Duration(minutes: 5));
      expect(rig.timer.status, RestTimerStatus.done);
      expect(rig.timer.binding?.setIndex, 0);

      // Completing set 2 starts the next rest; set 1 never comes back.
      await _tapSet(tester, 1);
      expect(rig.timer.status, RestTimerStatus.running);
      expect(rig.timer.binding?.setIndex, 1);
      expect(_ringText('00:45'), findsOneWidget);
      await _tapSet(tester, 0);
      await _tapSet(tester, 0);
      expect(rig.timer.binding?.setIndex, 1);
    });

    rigTest('the done panel disables revival controls; skip dismisses it', (
      tester,
    ) async {
      final rig = _Rig();
      await _open(tester, rig);
      await _tapSet(tester, 0);
      await rig.advance(tester, const Duration(seconds: 46));
      await tester.pump(const Duration(milliseconds: 400));
      await tester.tap(find.byTooltip('Add 15 seconds'), warnIfMissed: false);
      await tester.pump();
      expect(rig.timer.status, RestTimerStatus.done);
      await tester.tap(find.text('Skip'));
      await tester.pump();
      expect(rig.timer.status, RestTimerStatus.idle);
      expect(find.byKey(const Key('rest-timer-panel')), findsNothing);
    });

    rigTest('leaving the screen and coming back keeps the same timer', (
      tester,
    ) async {
      final rig = _Rig();
      await _open(tester, rig);
      await _tapSet(tester, 0);
      await rig.advance(tester, const Duration(seconds: 10));
      final binding = rig.timer.binding;

      await tester.pumpWidget(const SizedBox());
      await rig.advance(tester, const Duration(seconds: 5));
      expect(rig.timer.status, RestTimerStatus.running);

      await tester.pumpWidget(rig.build());
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 50));
      // The unsent-workout draft prompt appears; keep going with the draft.
      await tester.tap(find.text(AppStrings.english.restoreAction));
      await tester.pumpAndSettle(const Duration(milliseconds: 100));
      expect(rig.timer.binding, binding);
      expect(find.byKey(const Key('rest-timer-panel')), findsOneWidget);
      expect(rig.timer.value.remainingSeconds, 30);
      expect(_ringText('00:30'), findsOneWidget);
    });
  });

  group('completion feedback', () {
    rigTest('plays sound and haptics once when enabled', (tester) async {
      final calls = <String>[];
      mockPlatform(tester, calls);
      final rig = _Rig();
      await _open(tester, rig);
      await _tapSet(tester, 0);

      await rig.advance(tester, const Duration(seconds: 46));
      expect(rig.timer.status, RestTimerStatus.done);
      expect(find.text('Rest complete'), findsOneWidget);
      await tester.pump(const Duration(milliseconds: 400));
      expect(
        calls.where((c) => c.startsWith('SystemSound.play')),
        hasLength(1),
      );
      expect(
        calls.where((c) => c.startsWith('HapticFeedback.vibrate')),
        hasLength(2),
      );

      // More ticks do not fire again.
      await rig.advance(tester, const Duration(seconds: 5));
      expect(calls, hasLength(3));
    });

    rigTest('sound and vibration can be switched off', (tester) async {
      final calls = <String>[];
      mockPlatform(tester, calls);
      final rig = _Rig(
        settings: RestTimerSettings(
          persist: false,
          sound: false,
          vibration: false,
        ),
      );
      await _open(tester, rig);
      await _tapSet(tester, 0);
      await rig.advance(tester, const Duration(seconds: 46));
      await tester.pump(const Duration(milliseconds: 400));
      expect(rig.timer.status, RestTimerStatus.done);
      expect(calls, isEmpty);
    });

    rigTest('vibration only: no alert sound', (tester) async {
      final calls = <String>[];
      mockPlatform(tester, calls);
      final rig = _Rig(
        settings: RestTimerSettings(persist: false, sound: false),
      );
      await _open(tester, rig);
      await _tapSet(tester, 0);
      await rig.advance(tester, const Duration(seconds: 46));
      await tester.pump(const Duration(milliseconds: 400));
      expect(calls.any((c) => c.startsWith('SystemSound')), isFalse);
      expect(calls, hasLength(2));
    });

    rigTest('lifecycle resume past the end shows done immediately', (
      tester,
    ) async {
      final calls = <String>[];
      mockPlatform(tester, calls);
      final rig = _Rig();
      await _open(tester, rig);
      await _tapSet(tester, 0);

      // Backgrounded: wall time passes but no frame or timer runs.
      rig.clock.advance(const Duration(minutes: 5));
      expect(rig.timer.status, RestTimerStatus.running);
      tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.resumed);
      await tester.pump();
      expect(rig.timer.status, RestTimerStatus.done);
      expect(find.text('Rest complete'), findsOneWidget);
      await tester.pump(const Duration(milliseconds: 400));
      tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.resumed);
      await tester.pump(const Duration(seconds: 1));
      expect(calls.where((c) => c.startsWith('SystemSound')), hasLength(1));
    });
  });

  group('panel', () {
    rigTest('pause, resume, reset, +/-15 and skip', (tester) async {
      final rig = _Rig();
      await _open(tester, rig);
      await _tapSet(tester, 0);

      await tester.tap(find.byTooltip('Add 15 seconds'));
      await tester.pump();
      expect(_ringText('01:00'), findsOneWidget);
      await tester.tap(find.byTooltip('Subtract 15 seconds'));
      await tester.pump();
      expect(rig.timer.value.remainingSeconds, 45);

      await tester.tap(find.byTooltip('Pause'));
      await tester.pump();
      expect(find.text('Paused'), findsOneWidget);
      await rig.advance(tester, const Duration(seconds: 20));
      expect(rig.timer.value.remainingSeconds, 45);

      await tester.tap(find.byTooltip('Resume'));
      await rig.advance(tester, const Duration(seconds: 5));
      expect(rig.timer.value.remainingSeconds, 40);

      await tester.tap(find.text('Reset'));
      await tester.pump();
      expect(find.text('Resting'), findsOneWidget);
      expect(rig.timer.value.remainingSeconds, 60);

      await tester.tap(find.text('Skip'));
      await tester.pump();
      expect(rig.timer.status, RestTimerStatus.idle);
      expect(find.byKey(const Key('rest-timer-panel')), findsNothing);
    });

    rigTest('duration picker bottom sheet changes the duration', (
      tester,
    ) async {
      final rig = _Rig();
      await _open(tester, rig);
      await _tapSet(tester, 0);

      await tester.tap(find.byTooltip('Set duration'));
      await tester.pumpAndSettle();
      expect(find.byKey(const Key('rest-duration-value')), findsOneWidget);
      await tester.tap(find.text('02:00'));
      await tester.pump();
      await tester.tap(find.text('Apply'));
      await tester.pumpAndSettle();
      expect(rig.timer.value.total, const Duration(seconds: 120));
      expect(rig.timer.status, RestTimerStatus.running);
    });

    rigTest('app bar timer icon opens a ready timer and closes it', (
      tester,
    ) async {
      final rig = _Rig();
      await _open(tester, rig);
      expect(find.byTooltip('REST TIMER'), findsOneWidget);
      await tester.tap(find.byTooltip('REST TIMER'));
      await tester.pump();
      expect(find.byKey(const Key('rest-timer-panel')), findsOneWidget);
      expect(rig.timer.value.isReady, isTrue);
      expect(find.text('Ready'), findsOneWidget);
      await tester.tap(find.byTooltip('Start'));
      await tester.pump();
      expect(rig.timer.status, RestTimerStatus.running);
      await tester.tap(find.byTooltip('REST TIMER'));
      await tester.pump();
      expect(find.byKey(const Key('rest-timer-panel')), findsNothing);
      expect(rig.timer.status, RestTimerStatus.idle);
    });

    rigTest('live region announces every 10 s and on completion', (
      tester,
    ) async {
      final semantics = tester.ensureSemantics();
      final rig = _Rig();
      await _open(tester, rig);
      await _tapSet(tester, 0);

      expect(find.bySemanticsLabel('Rest, 00:45 remaining'), findsOneWidget);
      await rig.advance(tester, const Duration(seconds: 3));
      expect(find.bySemanticsLabel('Rest, 00:45 remaining'), findsOneWidget);
      await rig.advance(tester, const Duration(seconds: 2));
      expect(find.bySemanticsLabel('Rest, 00:40 remaining'), findsOneWidget);
      await rig.advance(tester, const Duration(seconds: 4));
      expect(find.bySemanticsLabel('Rest, 00:40 remaining'), findsOneWidget);
      await rig.advance(tester, const Duration(seconds: 40));
      expect(find.bySemanticsLabel('Rest complete'), findsOneWidget);
      semantics.dispose();
    });
  });

  group('done state and motion', () {
    BoxDecoration panelDecoration(WidgetTester tester) =>
        tester
                .widget<Container>(find.byKey(const Key('rest-timer-panel')))
                .decoration!
            as BoxDecoration;

    rigTest('reduced motion: static gold highlight, nothing animating', (
      tester,
    ) async {
      final rig = _Rig(reducedMotion: true);
      await _open(tester, rig);
      await _tapSet(tester, 0);
      await rig.advance(tester, const Duration(seconds: 46));
      await tester.pump(const Duration(milliseconds: 400));

      expect(find.text('Rest complete'), findsOneWidget);
      final border = panelDecoration(tester).border! as Border;
      expect(border.top.color, AppColors.gold);
      expect(tester.hasRunningAnimations, isFalse);
    });

    rigTest('normal motion flashes, then settles on the highlight', (
      tester,
    ) async {
      final rig = _Rig();
      await _open(tester, rig);
      await _tapSet(tester, 0);
      await rig.advance(tester, const Duration(seconds: 46));
      await tester.pump(const Duration(milliseconds: 100));
      expect(tester.hasRunningAnimations, isTrue);
      await tester.pumpAndSettle();
      expect(tester.hasRunningAnimations, isFalse);
      final border = panelDecoration(tester).border! as Border;
      expect(border.top.width, 2);
      expect(border.top.color, isNot(AppColors.border));
    });
  });

  group('layout', () {
    for (final arabic in [false, true]) {
      final lang = arabic ? 'ar' : 'en';

      rigTest('RTL/LTR render with timer running and done ($lang)', (
        tester,
      ) async {
        final rig = _Rig(arabic: arabic);
        await _open(tester, rig);
        await _tapSet(tester, 0);
        _clean(tester);
        expect(
          Directionality.of(tester.element(find.byType(Checkbox).first)),
          arabic ? TextDirection.rtl : TextDirection.ltr,
        );
        await rig.advance(tester, const Duration(seconds: 46));
        await tester.pump(const Duration(milliseconds: 400));
        expect(
          find.text(arabic ? 'انتهت فترة الراحة' : 'Rest complete'),
          findsOneWidget,
        );
        _clean(tester);
      });

      rigTest('fits 320 dp at text scale 1.3 ($lang)', (tester) async {
        tester.view.physicalSize = const Size(320, 640);
        tester.view.devicePixelRatio = 1.0;
        tester.platformDispatcher.textScaleFactorTestValue = 1.3;
        addTearDown(tester.view.resetPhysicalSize);
        addTearDown(tester.view.resetDevicePixelRatio);
        addTearDown(tester.platformDispatcher.clearTextScaleFactorTestValue);

        final rig = _Rig(
          arabic: arabic,
          exercises: [
            _exercise(
              id: 1,
              name: 'Incline Dumbbell Bench Press',
              sets: 3,
              rest: 60,
            ),
            _exercise(id: 2, name: 'Row', sets: 2),
          ],
        );
        await _open(tester, rig);
        _clean(tester);

        await _tapSet(tester, 0);
        _clean(tester);
        await rig.advance(tester, const Duration(seconds: 7));
        _clean(tester);

        await tester.tap(find.byTooltip(arabic ? 'ضبط المدة' : 'Set duration'));
        await tester.pumpAndSettle();
        _clean(tester);
        await tester.tap(find.text(arabic ? 'تطبيق' : 'Apply'));
        await tester.pumpAndSettle();

        await rig.advance(tester, const Duration(minutes: 3));
        expect(rig.timer.status, RestTimerStatus.done);
        await tester.pump(const Duration(milliseconds: 400));
        _clean(tester);
        await tester.pumpAndSettle();
        _clean(tester);
      });
    }
  });
}
