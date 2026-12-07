import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:mobile/core/app_controller.dart';
import 'package:mobile/core/app_scope.dart';
import 'package:mobile/core/token_store.dart';
import 'package:mobile/data/models/assignment.dart';
import 'package:mobile/data/models/last_performance.dart';
import 'package:mobile/data/models/workout_session.dart';
import 'package:mobile/design/app_theme.dart';
import 'package:mobile/features/train/last_performance_logic.dart';
import 'package:mobile/features/train/session_draft_store.dart';
import 'package:mobile/features/train/session_log_screen.dart';
import 'package:mobile/localization/app_strings.dart';

import 'fake_auth_repository.dart';
import 'fakes.dart';

final _bidi = RegExp('[\u2066-\u2069]');

const _bench = ExerciseInfo(id: 501, name: 'Bench Press');
const _planned = ProgramExercise(
  id: 1,
  exerciseId: 501,
  targetSets: 3,
  targetRepsMin: 8,
  targetRepsMax: 12,
  targetWeightKg: 42.5,
  exercise: _bench,
);

LastPerformance _last({int sets = 2}) => LastPerformance.fromJson({
  'exercise_id': 501,
  'session_id': 88,
  'performed_at': '2026-12-03T10:50:00+00:00',
  'sets': [
    for (var i = 1; i <= sets; i++)
      {
        'set_number': i,
        'metric_type': 'weight_reps',
        'weight_kg': '${40 + i}.00',
        'added_load_kg': null,
        'reps': 12 - i,
        'duration_seconds': null,
        'distance_km': null,
      },
  ],
});

SessionSet _sessionSet(int n, {double weight = 70, int reps = 5}) => SessionSet(
  id: n,
  exerciseId: 501,
  setNumber: n,
  weightKg: weight,
  reps: reps,
  exercise: _bench,
);

AppController _controller(
  FakeTrainRepository train,
  SessionDraftStore drafts, {
  String language = 'en',
}) {
  final controller = AppController(
    initialLanguageCode: language,
    tokenStore: MemoryTokenStore(),
    auth: FakeAuthRepository(),
    train: train,
    analytics: FakeAnalyticsRepository(),
    cardio: FakeCardioRepository(),
    progress: FakeProgressRepository(),
    sessionDrafts: drafts,
  );
  controller.api.authToken = 'test-token';
  controller.user = testUser();
  return controller;
}

Widget _app(AppController controller) {
  final assignment = testAssignment();
  return AppScope(
    controller: controller,
    child: MaterialApp(
      theme: buildAppTheme(),
      home: AppStringsScope(
        strings: AppStrings.english,
        child: SessionLogScreen(
          assignment: assignment,
          day: assignment.program.days.first,
        ),
      ),
    ),
  );
}

Future<void> _settle(WidgetTester tester) async {
  await tester.pump();
  await tester.pump(const Duration(milliseconds: 50));
  await tester.pump(const Duration(milliseconds: 600));
}

WorkoutSessionModel _inProgress() => WorkoutSessionModel(
  id: 321,
  workoutAssignmentId: 1,
  startedAt: DateTime.utc(2026, 12, 6, 9),
  sets: [_sessionSet(1), _sessionSet(2)],
);

void main() {
  setUpAll(() async {
    await initializeDateFormatting('en');
    await initializeDateFormatting('ar');
  });

  group('pre-fill priority', () {
    test('session beats last performance beats targets', () {
      final session = resolvePrefill(
        planned: _planned,
        setNumber: 1,
        metricType: 'weight_reps',
        session: _sessionSet(1),
        last: _last(),
      );
      expect((session.weight, session.reps), ('70', '5'));

      final last = resolvePrefill(
        planned: _planned,
        setNumber: 1,
        metricType: 'weight_reps',
        last: _last(),
      );
      expect((last.weight, last.reps), ('41', '11'));

      final target = resolvePrefill(
        planned: _planned,
        setNumber: 1,
        metricType: 'weight_reps',
      );
      expect((target.weight, target.reps), ('42.5', '8'));
    });

    test('extra program sets reuse the last known set', () {
      final v = resolvePrefill(
        planned: _planned,
        setNumber: 3,
        metricType: 'weight_reps',
        last: _last(),
      );
      expect((v.weight, v.reps), ('42', '10'));
    });

    test('cardio uses duration and distance', () {
      const run = ProgramExercise(
        id: 2,
        exerciseId: 9,
        exercise: ExerciseInfo(id: 9, metricType: 'distance_duration'),
        targetDurationSeconds: 600,
        targetDistanceKm: 2,
      );
      final last = LastPerformance.fromJson({
        'exercise_id': 9,
        'sets': [
          {
            'set_number': 1,
            'metric_type': 'distance_duration',
            'duration_seconds': 1800,
            'distance_km': '5.25',
          },
        ],
      });
      final v = resolvePrefill(
        planned: run,
        setNumber: 1,
        metricType: 'distance_duration',
        last: last,
      );
      expect((v.duration, v.distance), ('1800', '5.25'));
    });
  });

  group('labels', () {
    final set = _last().sets.first; // 41 kg x 11
    final date = DateTime(2026, 12, 3, 12);

    test('English last-time label', () {
      final text = lastTimeText(AppStrings.english, set, date, 'weight_reps');
      expect(
        text.replaceAll(_bidi, ''),
        contains('Last time: 11 reps × 41 kg · Dec 3'),
      );
    });

    test('Arabic last-time label uses Arabic-Indic digits and month', () {
      final text = lastTimeText(AppStrings.arabic, set, date, 'weight_reps');
      final clean = text.replaceAll(_bidi, '');
      expect(clean, contains('آخر مرة: ١١ عدة × ٤١ كجم · ٣ ديسمبر'));
    });

    test('cardio label shows distance and duration', () {
      final cardio = LastSet.fromJson({
        'set_number': 1,
        'metric_type': 'distance_duration',
        'duration_seconds': 1800,
        'distance_km': '5.25',
      });
      final text = lastTimeText(
        AppStrings.english,
        cardio,
        null,
        'distance_duration',
      );
      expect(text, contains('5.25 km'));
      expect(text, contains('30m'));
    });

    test('improvement highlight for reps and weight, none otherwise', () {
      String? clean(String? s) => s?.replaceAll(_bidi, '');
      expect(
        clean(
          improvementText(
            AppStrings.english,
            set,
            'weight_reps',
            reps: 13,
            load: 41,
          ),
        ),
        '+2 reps vs last time',
      );
      expect(
        clean(
          improvementText(
            AppStrings.english,
            set,
            'weight_reps',
            reps: 11,
            load: 43.5,
          ),
        ),
        '+2.5 kg vs last time',
      );
      expect(
        clean(
          improvementText(
            AppStrings.arabic,
            set,
            'weight_reps',
            reps: 13,
            load: 41,
          ),
        ),
        '+٢ عدة عن آخر مرة',
      );
      expect(
        clean(
          improvementText(
            AppStrings.arabic,
            set,
            'weight_reps',
            reps: 11,
            load: 43.5,
          ),
        ),
        '+٢٫٥ كجم عن آخر مرة',
      );
      expect(
        improvementText(
          AppStrings.english,
          set,
          'weight_reps',
          reps: 11,
          load: 41,
        ),
        isNull,
      );
    });
  });

  group('session screen', () {
    testWidgets('new workout is pre-filled from last performance', (
      tester,
    ) async {
      tester.view.physicalSize = const Size(390, 2400);
      tester.view.devicePixelRatio = 1.0;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);
      final train = FakeTrainRepository()..lastPerformanceToReturn = [_last()];
      await tester.pumpWidget(
        _app(_controller(train, MemorySessionDraftStore())),
      );
      await _settle(tester);

      expect(train.lastPerformanceCalls.single, [501]);
      expect(find.text('41'), findsOneWidget);
      expect(find.text('11'), findsOneWidget);
      expect(find.byKey(const Key('set-last-1')), findsOneWidget);
      // Beating last time shows the highlight.
      await tester.enterText(find.byType(TextField).at(1), '13');
      await tester.pump();
      expect(find.byKey(const Key('set-better-1')), findsOneWidget);
    });

    testWidgets('in-progress session is continued and save sends a PATCH', (
      tester,
    ) async {
      tester.view.physicalSize = const Size(390, 2400);
      tester.view.devicePixelRatio = 1.0;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);
      final train = FakeTrainRepository(sessionsToReturn: [_inProgress()])
        ..lastPerformanceToReturn = [_last()];
      await tester.pumpWidget(
        _app(_controller(train, MemorySessionDraftStore())),
      );
      await _settle(tester);

      // Saved values win over last performance and program targets.
      expect(find.text('70'), findsNWidgets(2));
      expect(find.text('42.5'), findsNothing);

      await tester.enterText(find.byType(TextField).at(0), '72.5');
      await tester.tap(find.text('Save in progress'));
      await _settle(tester);

      expect(train.lastUpdatedSessionId, 321);
      expect(train.createdClientSessionIds, isEmpty);
      expect(train.lastUpdateSets!.first['weight_kg'], 72.5);
      expect(train.lastUpdateSets!.first['reps'], 5);
      expect(train.lastUpdateCompletedAt, isNull);
    });

    testWidgets('local draft is restored after a simulated restart', (
      tester,
    ) async {
      tester.view.physicalSize = const Size(390, 2400);
      tester.view.devicePixelRatio = 1.0;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);
      final store = MemorySessionDraftStore();
      final train = FakeTrainRepository()..lastPerformanceToReturn = [_last()];

      // First run: type a value; it is mirrored to the store, then app dies.
      await tester.pumpWidget(_app(_controller(train, store)));
      await _settle(tester);
      await tester.enterText(find.byType(TextField).at(0), '99');
      await tester.pump(const Duration(milliseconds: 700));
      expect(store.drafts, hasLength(1));
      await tester.pumpWidget(const SizedBox());
      await tester.pump();

      // Second run with the same store.
      await tester.pumpWidget(_app(_controller(train, store)));
      await _settle(tester);
      expect(find.text('Restore unsent workout?'), findsOneWidget);
      await tester.tap(find.text('Restore'));
      await _settle(tester);
      expect(find.text('99'), findsOneWidget);
    });

    testWidgets('draft is cleared after saving', (tester) async {
      tester.view.physicalSize = const Size(390, 2400);
      tester.view.devicePixelRatio = 1.0;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);
      final store = MemorySessionDraftStore();
      final train = FakeTrainRepository(sessionsToReturn: [_inProgress()]);
      await tester.pumpWidget(_app(_controller(train, store)));
      await _settle(tester);
      await tester.enterText(find.byType(TextField).at(0), '71');
      await tester.pump(const Duration(milliseconds: 700));
      expect(store.drafts, hasLength(1));
      await tester.tap(find.text('Finish session'));
      await _settle(tester);
      expect(store.drafts, isEmpty);
      expect(train.lastUpdateCompletedAt, isNotNull);
    });
  });
}
