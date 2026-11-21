import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:mobile/design/app_icons.dart';
import 'package:mobile/features/coach/coach_screen.dart';
import 'package:mobile/features/train/session_history_screen.dart';
import 'package:mobile/features/train/session_log_screen.dart';
import 'package:mobile/features/train/train_screen.dart';
import 'package:mobile/features/train/workout_path.dart';
import 'package:mobile/localization/app_strings.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'fake_program_repository.dart';
import 'workout_fixtures.dart';

final _en = AppStrings.english;

Future<void> _settle(WidgetTester tester) async {
  await tester.pump();
  await tester.pump(const Duration(milliseconds: 400));
  await tester.pump(const Duration(milliseconds: 400));
}

Future<void> _pumpTab(WidgetTester tester, WorkoutHarness h) async {
  tester.view.physicalSize = const Size(390, 1600);
  tester.view.devicePixelRatio = 1.0;
  addTearDown(tester.view.resetPhysicalSize);
  addTearDown(tester.view.resetDevicePixelRatio);
  await tester.pumpWidget(workoutHost(h.controller, const TrainScreen()));
  await _settle(tester);
}

void main() {
  setUpAll(() async {
    await initializeDateFormatting('en');
    await initializeDateFormatting('ar');
  });
  setUp(() => SharedPreferences.setMockInitialValues({}));

  WorkoutHarness both({WorkoutPath? stored}) => workoutHarness(
    coach: [coachPlan()],
    own: [personalPlan()],
    relationships: [activeCoach()],
    storedPath: stored,
    sessions: [
      sessionFor(201, startedAt: '2026-05-21T10:00:00Z'),
      sessionFor(77, startedAt: '2026-05-22T10:00:00Z'),
    ],
  );

  group('Workout tab paths', () {
    testWidgets('coach path shows only coach-assigned plans', (tester) async {
      final h = both(stored: WorkoutPath.coach);
      await _pumpTab(tester, h);

      expect(find.text('Coach Push Plan'), findsOneWidget);
      expect(find.text('Coach Sam'), findsOneWidget);
      expect(find.text('My Home Plan'), findsNothing);
      expect(find.text(_en.workoutCreateNew), findsNothing);
      expect(find.text(_en.workoutStart), findsNothing);
    });

    testWidgets('personal path shows only own plans', (tester) async {
      final h = both(stored: WorkoutPath.personal);
      await _pumpTab(tester, h);

      expect(find.text('My Home Plan'), findsOneWidget);
      expect(find.text('Coach Push Plan'), findsNothing);
      expect(find.text('Coach Sam'), findsNothing);
      expect(find.text(_en.workoutCreateNew), findsOneWidget);
      expect(find.text(_en.workoutStart), findsOneWidget);
    });

    testWidgets('switching never mixes plans and the choice is remembered', (
      tester,
    ) async {
      final h = both(stored: WorkoutPath.coach);
      await _pumpTab(tester, h);

      await tester.tap(find.text(_en.workoutPathPersonal));
      await _settle(tester);
      expect(find.text('My Home Plan'), findsOneWidget);
      expect(find.text('Coach Push Plan'), findsNothing);
      expect(await h.controller.workoutPathStore.read(), WorkoutPath.personal);

      await tester.tap(find.text(_en.workoutPathCoach));
      await _settle(tester);
      expect(find.text('Coach Push Plan'), findsOneWidget);
      expect(find.text('My Home Plan'), findsNothing);
      expect(await h.controller.workoutPathStore.read(), WorkoutPath.coach);
    });

    testWidgets('last used path is restored on the next visit', (tester) async {
      final h = both(stored: WorkoutPath.personal);
      await _pumpTab(tester, h);
      expect(find.text('My Home Plan'), findsOneWidget);
      expect(find.text('Coach Push Plan'), findsNothing);
    });

    testWidgets('a personal plan with a coach-owned id never leaks in', (
      tester,
    ) async {
      // Only an own program and its self-assignment exist: the coach path
      // must stay empty even though an assignment is present.
      final h = workoutHarness(
        own: [personalPlan()],
        relationships: [activeCoach()],
        storedPath: WorkoutPath.coach,
      );
      await _pumpTab(tester, h);
      expect(find.text('My Home Plan'), findsNothing);
      expect(find.text(_en.workoutNoPlansTitle), findsOneWidget);
    });

    testWidgets(
      'empty coach path explains admin assignment and links coaches',
      (tester) async {
        final h = workoutHarness(
          own: [personalPlan()],
          storedPath: WorkoutPath.coach,
        );
        await _pumpTab(tester, h);

        expect(find.text(_en.workoutNoCoachTitle), findsOneWidget);
        expect(find.text(_en.workoutNoCoachSub), findsOneWidget);
        expect(find.text('My Home Plan'), findsNothing);

        await tester.tap(find.text(_en.coachTitle));
        await _settle(tester);
        expect(find.byType(CoachScreen), findsOneWidget);
      },
    );

    testWidgets('independent path works with zero coaches', (tester) async {
      // No stored path, no coach: the tab opens on the personal path.
      final h = workoutHarness(own: [personalPlan()]);
      await _pumpTab(tester, h);

      expect(find.text(_en.workoutPersonalHeroTitle), findsOneWidget);
      expect(find.text('My Home Plan'), findsOneWidget);
      expect(find.text(_en.workoutCreateNew), findsOneWidget);
      expect(find.text(_en.workoutHistory), findsOneWidget);
      expect(find.text(_en.workoutProgressPersonal), findsOneWidget);
    });

    testWidgets('independent path with no plans invites creating one', (
      tester,
    ) async {
      final h = workoutHarness(storedPath: WorkoutPath.personal);
      await _pumpTab(tester, h);
      expect(find.text(_en.workoutMyPlansEmptyTitle), findsOneWidget);
      expect(find.text(_en.workoutCreateNew), findsOneWidget);
    });

    testWidgets('Start Workout on a personal plan opens the session log', (
      tester,
    ) async {
      final h = both(stored: WorkoutPath.personal);
      await _pumpTab(tester, h);

      await tester.tap(find.text(_en.workoutStart));
      await _settle(tester);

      expect(find.byType(SessionLogScreen), findsOneWidget);
      expect(find.text('Bench Press'), findsOneWidget);

      await tester.tap(find.text(_en.finishSession));
      await _settle(tester);
      // The session is created against the plan's self-assignment.
      expect(h.train.createdClientSessionIds, hasLength(1));
    });

    testWidgets('an inactive personal plan offers no Start Workout', (
      tester,
    ) async {
      final h = workoutHarness(
        own: [fakeProgram(id: 10, name: 'My Home Plan', active: false)],
        storedPath: WorkoutPath.personal,
      );
      await _pumpTab(tester, h);
      expect(find.text('My Home Plan'), findsOneWidget);
      expect(find.text(_en.workoutStart), findsNothing);
    });
  });

  group('Workout history per path', () {
    Future<int> historyCards(WidgetTester tester, WorkoutPath? path) async {
      final h = both();
      tester.view.physicalSize = const Size(390, 1600);
      tester.view.devicePixelRatio = 1.0;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);
      await tester.pumpWidget(
        workoutHost(h.controller, SessionHistoryScreen(path: path)),
      );
      await _settle(tester);
      return tester.widgetList(find.byIcon(AppIcons.trash)).length;
    }

    testWidgets('personal history lists only own-plan sessions', (
      tester,
    ) async {
      expect(await historyCards(tester, WorkoutPath.personal), 1);
      expect(find.text('PERSONAL'), findsOneWidget);
      expect(find.text('COACH'), findsNothing);
    });

    testWidgets('coach history lists only coach-plan sessions', (tester) async {
      expect(await historyCards(tester, WorkoutPath.coach), 1);
      expect(find.text('COACH'), findsOneWidget);
      expect(find.text('PERSONAL'), findsNothing);
    });

    testWidgets('unfiltered history still lists everything', (tester) async {
      expect(await historyCards(tester, null), 2);
    });
  });

  group('WorkoutPathScope', () {
    test('splits sessions strictly by assignment ownership', () {
      final coach = coachPlan();
      final own = personalPlan();
      final scope = WorkoutPathScope(
        assignments: [coach.assignment!, own.assignment!],
      );
      final sessions = [
        sessionFor(201),
        sessionFor(77),
        sessionFor(999), // unknown assignment: belongs to neither path
        sessionFor(null, id: 'orphan'),
      ];
      expect(scope.sessionsFor(WorkoutPath.coach, sessions).map((s) => s.id), [
        'session-201',
      ]);
      expect(
        scope.sessionsFor(WorkoutPath.personal, sessions).map((s) => s.id),
        ['session-77'],
      );
    });
  });
}
