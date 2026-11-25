import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:mobile/components/charts.dart';
import 'package:mobile/core/api_client.dart';
import 'package:mobile/core/app_controller.dart';
import 'package:mobile/core/app_scope.dart';
import 'package:mobile/core/token_store.dart';
import 'package:mobile/data/contract/activation_progress_contract.dart';
import 'package:mobile/design/app_theme.dart';
import 'package:mobile/features/performance/exercise_performance_screen.dart';
import 'package:mobile/features/performance/performance_repository.dart';
import 'package:mobile/features/performance/performance_series.dart';
import 'package:mobile/features/performance/performance_summary_screen.dart';
import 'package:mobile/localization/app_strings.dart';
import 'package:mobile/localization/performance_strings.dart';

import 'fake_auth_repository.dart';

Map<String, dynamic> _config(
  double weight,
  int best, {
  int? delta,
  int sets = 3,
}) => {
  'metric_type': 'weight_reps',
  'weight_kg': weight,
  'added_load_kg': null,
  'distance_km': null,
  'sets': sets,
  'best_reps': best,
  'total_reps': best * sets,
  'reps_delta': delta,
  'best_duration_seconds': null,
  'duration_delta_seconds': null,
  'volume_kg': weight * best * sets,
};

Map<String, dynamic> _session(
  int id,
  String at,
  List<Map<String, dynamic>> configs, {
  double max = 40,
  double? maxDelta,
}) => {
  'session_id': id,
  'performed_at': at,
  'program_name': 'Push',
  'sets': 3,
  'volume_kg': 960.0,
  'max_weight_kg': max,
  'max_weight_delta_kg': maxDelta,
  'estimated_1rm_kg': 50.5,
  'estimated_1rm_delta_kg': 1.5,
  'configurations': configs,
};

Map<String, dynamic> progressBody() => {
  'data': {
    'exercise_id': 12,
    'sessions': [
      _session('1'.length, '2026-10-01T10:00:00+00:00', [
        _config(40, 8),
      ], maxDelta: null),
      _session(
        2,
        '2026-10-08T10:00:00+00:00',
        [_config(40, 9, delta: 1), _config(45, 5)],
        max: 45,
        maxDelta: 5,
      ),
    ],
    'personal_records': [
      {
        'record_type': 'max_weight',
        'value': '45.00',
        'reps': 5,
        'workout_session_id': 2,
        'workout_set_id': 9,
        'achieved_at': '2026-10-08T10:00:00+00:00',
      },
    ],
  },
};

Map<String, dynamic> historyBody({String? next, String name = 'Bench Press'}) =>
    {
      'data': [
        {
          'set_id': 9,
          'session_id': 2,
          'exercise_id': 12,
          'exercise_name': name,
          'program_name': 'Push',
          'set_number': 1,
          'metric_type': 'weight_reps',
          'weight_kg': '40.00',
          'added_load_kg': null,
          'reps': 9,
          'duration_seconds': null,
          'distance_km': null,
          'performed_at': '2026-10-08T10:00:00+00:00',
          'notes': 'felt strong',
          'revision_count': 1,
        },
      ],
      'meta': {'per_page': 30, 'next_cursor': next},
    };

Map<String, dynamic> summaryBody() => {
  'data': {
    'period': 'week',
    'from': '2026-10-31T00:00:00+00:00',
    'to': '2026-11-07T00:00:00+00:00',
    'sets': 24,
    'reps': 200,
    'volume_kg': 5400.5,
    'sessions': 3,
    'active_days': 3,
    'sessions_per_week': 3.0,
    'top_exercises': [
      {
        'exercise_id': 12,
        'exercise_name': 'Bench Press',
        'sets': 9,
        'reps': 70,
        'volume_kg': 2800.0,
      },
    ],
    'personal_records': [
      {
        'exercise_id': 12,
        'exercise_name': 'Bench Press',
        'record_type': 'estimated_1rm',
        'value': '60.5',
        'reps': null,
        'achieved_at': '2026-11-03T10:00:00+00:00',
      },
    ],
  },
};

class FakePerformanceRepository implements PerformanceRepository {
  FakePerformanceRepository({
    ExercisePerformance? progress,
    PerformanceHistoryPage? history,
    PerformanceSummary? summary,
  }) : _progress = progress ?? parseExercisePerformance(progressBody()),
       _history = history ?? parsePerformanceHistory(historyBody()),
       _summary = summary ?? parsePerformanceSummary(summaryBody(), 'week');

  final ExercisePerformance _progress;
  final PerformanceHistoryPage _history;
  final PerformanceSummary _summary;
  final cursors = <String?>[];
  final periods = <String>[];
  PerformanceHistoryPage? secondPage;

  @override
  Future<PerformanceHistoryPage> history(
    Object exerciseId, {
    String? cursor,
    int perPage = 30,
  }) async {
    cursors.add(cursor);
    return cursor == null ? _history : (secondPage ?? _history);
  }

  @override
  Future<ExercisePerformance> progress(
    Object exerciseId, {
    int sessions = 10,
  }) async => _progress;

  @override
  Future<PerformanceSummary> summary({String period = 'week'}) async {
    periods.add(period);
    return _summary;
  }
}

Widget _harness(Widget home, {bool arabic = false}) {
  final controller = AppController(
    initialLanguageCode: 'en',
    tokenStore: MemoryTokenStore(),
    auth: FakeAuthRepository(),
  );
  if (arabic) controller.setLocale(const Locale('ar'));
  final strings = arabic ? AppStrings.arabic : AppStrings.english;
  return AppScope(
    controller: controller,
    child: MaterialApp(
      theme: buildAppTheme(),
      builder: (context, child) => Directionality(
        textDirection: arabic ? TextDirection.rtl : TextDirection.ltr,
        child: child!,
      ),
      home: AppStringsScope(strings: strings, child: home),
    ),
  );
}

Future<void> _size(WidgetTester tester, Size size, [double scale = 1.0]) async {
  tester.view.physicalSize = size;
  tester.view.devicePixelRatio = 1.0;
  tester.platformDispatcher.textScaleFactorTestValue = scale;
  addTearDown(tester.view.resetPhysicalSize);
  addTearDown(tester.view.resetDevicePixelRatio);
  addTearDown(tester.platformDispatcher.clearTextScaleFactorTestValue);
}

void main() {
  setUpAll(() async {
    await initializeDateFormatting('en');
    await initializeDateFormatting('ar');
  });

  final en = AppStrings.english;
  final ar = AppStrings.arabic;

  group('parsing', () {
    test('progress: sessions, configurations, deltas and records', () {
      final p = parseExercisePerformance(progressBody());
      expect(p.sessions, hasLength(2));
      final second = p.sessions.last;
      expect(second.maxWeightKg, 45);
      expect(second.maxWeightDeltaKg, 5);
      expect(second.estimatedOneRmDeltaKg, 1.5);
      expect(second.configurations.first.repsDelta, 1);
      expect(second.configurations.last.repsDelta, isNull);
      expect(p.sessions.first.maxWeightDeltaKg, isNull);
      expect(p.records.single.recordType, 'max_weight');
      expect(p.records.single.value, 45.0);
      expect(p.records.single.reps, 5);
    });

    test('history keeps the name snapshot and the keyset cursor', () {
      final page = parsePerformanceHistory(
        historyBody(next: 'abc', name: 'Old Bench'),
      );
      expect(page.nextCursor, 'abc');
      expect(page.entries.single.exerciseName, 'Old Bench');
      expect(page.entries.single.weightKg, 40.0);
      expect(page.entries.single.wasCorrected, isTrue);
      expect(parsePerformanceHistory(historyBody()).nextCursor, isNull);
    });

    test('summary parses totals, frequency and records', () {
      final s = parsePerformanceSummary(summaryBody(), 'week');
      expect(s.sets, 24);
      expect(s.volumeKg, 5400.5);
      expect(s.activeDays, 3);
      expect(s.sessionsPerWeek, 3.0);
      expect(s.topExercises.single.exerciseName, 'Bench Press');
      expect(s.records.single.value, 60.5);
      expect(s.isEmpty, isFalse);
    });

    test('malformed or empty bodies never throw or invent values', () {
      expect(parseExercisePerformance(null).isEmpty, isTrue);
      expect(parsePerformanceHistory({'data': 'x'}).entries, isEmpty);
      expect(parsePerformanceSummary({}, 'month').isEmpty, isTrue);
    });

    test('repository sends keyset, sessions and period query params', () async {
      final seen = <Uri>[];
      final client = MockClient((request) async {
        seen.add(request.url);
        final path = request.url.path;
        final body = path.endsWith('/history')
            ? historyBody(next: 'n1')
            : path.endsWith('/progress')
            ? progressBody()
            : summaryBody();
        return http.Response(
          jsonEncode(body),
          200,
          headers: {'content-type': 'application/json'},
        );
      });
      final api = ApiClient(client: client, baseUrl: 'http://x/api/v1')
        ..authToken = 't';
      final repo = ApiPerformanceRepository(api);
      final page = await repo.history(12, cursor: 'c1');
      await repo.progress(12, sessions: 10);
      await repo.summary(period: '90d');
      expect(page.nextCursor, 'n1');
      expect(seen[0].path, '/api/v1/trainee/performance/exercises/12/history');
      expect(seen[0].queryParameters['cursor'], 'c1');
      expect(seen[1].queryParameters['sessions'], '10');
      expect(seen[2].queryParameters['period'], '90d');
    });
  });

  group('labels and series', () {
    test('delta label: +1 rep at 40 kg (EN), words in AR', () {
      expect(en.perfRepsDelta(1, '40 kg'), '+1 rep at 40 kg');
      expect(en.perfRepsDelta(2, '40 kg'), '+2 reps at 40 kg');
      expect(en.perfRepsDelta(-1, '40 kg'), '−1 rep at 40 kg');
      expect(en.perfRepsDelta(0, '40 kg'), 'Same reps at 40 kg');
      expect(ar.perfRepsDelta(1, '40 كغ'), contains('زيادة'));
      expect(ar.perfRepsDelta(-2, '40 كغ'), contains('انخفاض'));
      expect(en.perfWeightDelta(2.5, unit: 'kg'), '+2.5 kg');
    });

    test('reps are only compared at the same weight', () {
      final series = buildConfigSeries(
        parseExercisePerformance(progressBody()),
      );
      expect(series, hasLength(2));
      final at40 = series.firstWhere((s) => s.loadKg == 40);
      final at45 = series.firstWhere((s) => s.loadKg == 45);
      expect(at40.points.map((p) => p.value), [8, 9]);
      expect(at40.deltaLabel(en), '+1 rep at 40 kg');
      expect(at40.title(en), 'Reps at 40 kg');
      expect(at45.points, hasLength(1));
      expect(at45.deltaLabel(en), en.perfFirstAtWeight);
    });
  });

  group('exercise performance screen', () {
    testWidgets('shows charts, deltas, records and snapshot history', (
      tester,
    ) async {
      await _size(tester, const Size(390, 2400));
      await tester.pumpWidget(
        _harness(
          ExercisePerformanceScreen(
            exerciseId: 12,
            exerciseName: 'Bench Press',
            repository: FakePerformanceRepository(),
          ),
        ),
      );
      await tester.pumpAndSettle();

      expect(find.text('Reps at 40 kg'), findsOneWidget);
      expect(find.text('+1 rep at 40 kg'), findsOneWidget);
      expect(find.text(en.perfFirstAtWeight), findsOneWidget);
      expect(find.byType(AnimatedLineChart), findsWidgets);
      expect(find.byKey(const ValueKey('volume-chart')), findsOneWidget);
      expect(find.text(en.perfRecordsTitle), findsOneWidget);
      expect(find.text('40 kg × 9'), findsOneWidget);
      expect(find.text(en.perfCorrected), findsOneWidget);
      expect(find.text('felt strong'), findsOneWidget);
      expect(find.text('+5 kg'), findsOneWidget);
      expect(tester.takeException(), isNull);
    });

    testWidgets('empty data shows an empty state, no fabricated numbers', (
      tester,
    ) async {
      await tester.pumpWidget(
        _harness(
          ExercisePerformanceScreen(
            exerciseId: 12,
            repository: FakePerformanceRepository(
              progress: const ExercisePerformance(),
              history: const PerformanceHistoryPage(entries: []),
            ),
          ),
        ),
      );
      await tester.pumpAndSettle();
      expect(find.text(en.perfNoDataTitle), findsOneWidget);
      expect(find.byType(AnimatedLineChart), findsNothing);
    });

    testWidgets('keyset pagination: load more sends the cursor', (
      tester,
    ) async {
      await _size(tester, const Size(390, 2400));
      final repo = FakePerformanceRepository(
        history: parsePerformanceHistory(historyBody(next: 'page2')),
      )..secondPage = parsePerformanceHistory(historyBody(name: 'Bench v2'));
      await tester.pumpWidget(
        _harness(ExercisePerformanceScreen(exerciseId: 12, repository: repo)),
      );
      await tester.pumpAndSettle();
      await tester.ensureVisible(find.text(en.perfLoadMore));
      await tester.tap(find.text(en.perfLoadMore));
      await tester.pumpAndSettle();
      expect(repo.cursors, [null, 'page2']);
      expect(find.text('Bench v2'), findsOneWidget);
      expect(find.text(en.perfLoadMore), findsNothing);
    });

    for (final arabic in [false, true]) {
      testWidgets('layout at 320dp x1.3 (${arabic ? 'AR' : 'EN'})', (
        tester,
      ) async {
        await _size(tester, const Size(320, 640), 1.3);
        await tester.pumpWidget(
          _harness(
            ExercisePerformanceScreen(
              exerciseId: 12,
              exerciseName: 'Bench Press',
              repository: FakePerformanceRepository(),
            ),
            arabic: arabic,
          ),
        );
        await tester.pumpAndSettle();
        expect(tester.takeException(), isNull);
        expect(
          Directionality.of(
            tester.element(find.byType(ExercisePerformanceScreen)),
          ),
          arabic ? TextDirection.rtl : TextDirection.ltr,
        );
      });
    }
  });

  group('summary screen', () {
    testWidgets('totals, consistency, top exercises, records and periods', (
      tester,
    ) async {
      await _size(tester, const Size(390, 1400));
      final repo = FakePerformanceRepository();
      await tester.pumpWidget(
        _harness(PerformanceSummaryScreen(repository: repo)),
      );
      await tester.pumpAndSettle();
      expect(find.text('24'), findsOneWidget);
      expect(find.text(en.perfConsistency), findsOneWidget);
      expect(find.text('Bench Press'), findsOneWidget);
      expect(find.text(en.perfRecordsTitle), findsOneWidget);

      await tester.tap(find.text(en.perfPeriod90d));
      await tester.pumpAndSettle();
      expect(repo.periods, ['week', '90d']);
    });

    testWidgets('empty period shows the empty state', (tester) async {
      await tester.pumpWidget(
        _harness(
          PerformanceSummaryScreen(
            repository: FakePerformanceRepository(
              summary: const PerformanceSummary(period: 'week'),
            ),
          ),
        ),
      );
      await tester.pumpAndSettle();
      expect(find.text(en.perfNoDataTitle), findsOneWidget);
    });

    for (final arabic in [false, true]) {
      testWidgets('layout at 320dp x1.3 (${arabic ? 'AR' : 'EN'})', (
        tester,
      ) async {
        await _size(tester, const Size(320, 640), 1.3);
        await tester.pumpWidget(
          _harness(
            PerformanceSummaryScreen(repository: FakePerformanceRepository()),
            arabic: arabic,
          ),
        );
        await tester.pumpAndSettle();
        expect(tester.takeException(), isNull);
      });
    }
  });

  group('chart rendering', () {
    testWidgets(
      'line and bar charts render values, empty data renders a hint',
      (tester) async {
        await tester.pumpWidget(
          MaterialApp(
            theme: buildAppTheme(),
            home: AppStringsScope(
              strings: en,
              child: const Column(
                children: [
                  AnimatedLineChart(
                    data: ChartData(labels: ['a', 'b'], values: [8, 9]),
                  ),
                  AnimatedBarChart(
                    data: ChartData(labels: ['a', 'b'], values: [960, 1100]),
                  ),
                  AnimatedLineChart(
                    data: ChartData(labels: [], values: []),
                  ),
                ],
              ),
            ),
          ),
        );
        await tester.pumpAndSettle();
        expect(tester.takeException(), isNull);
        expect(find.byType(CustomPaint), findsWidgets);
      },
    );
  });
}
