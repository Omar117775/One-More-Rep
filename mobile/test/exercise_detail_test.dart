import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:mobile/core/api_client.dart';
import 'package:mobile/core/app_controller.dart';
import 'package:mobile/core/app_scope.dart';
import 'package:mobile/core/token_store.dart';
import 'package:mobile/features/library/api_exercise_repository.dart';
import 'package:mobile/features/library/exercise.dart';
import 'package:mobile/features/library/exercise_detail_screen.dart';
import 'package:mobile/features/library/exercise_repository.dart';
import 'package:mobile/features/library/library_screen.dart';
import 'package:mobile/localization/app_strings.dart';

import 'fake_auth_repository.dart';
import 'fakes.dart';

const _fullJson = <String, dynamic>{
  'id': 7,
  'name': 'Barbell Row',
  'muscle_group': 'back',
  'equipment': 'barbell',
  'metric_type': 'weight_reps',
  'description': 'A horizontal pull.',
  'primary_muscles': ['lats', 'upper_back'],
  'secondary_muscles': ['biceps'],
  'difficulty': 'intermediate',
  'instructions': '1. Hinge at the hips.\n2. Row to the navel.',
  'common_mistakes': ['Rounding the back'],
  'safety_notes': ['Keep a neutral spine'],
  'image_url': null,
  'image_credit': 'CC-BY Studio',
  'video_url': 'https://example.com/row',
  'content_status': 'reviewed',
  'categories': [
    {'slug': 'back', 'name': 'Back'},
  ],
};

class _RecordingRepository implements ExerciseRepository {
  final calls =
      <({String? category, ExerciseDifficulty? difficulty, String? q})>[];

  @override
  Future<List<Exercise>> exercises({
    String? category,
    ExerciseDifficulty? difficulty,
    String? query,
  }) async {
    calls.add((category: category, difficulty: difficulty, q: query));
    return [parseExercise(_fullJson)];
  }

  @override
  Future<Exercise> exercise(String id) async => parseExercise(_fullJson);

  @override
  Future<List<ExerciseCategory>> categories() async => const [];
}

Future<void> _pump(
  WidgetTester tester,
  Widget child, {
  bool arabic = false,
}) async {
  tester.view.physicalSize = const Size(600, 1600);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
  await tester.pumpWidget(
    AppScope(
      controller: AppController(
        initialLanguageCode: 'en',
        tokenStore: MemoryTokenStore(),
        auth: FakeAuthRepository(),
        train: FakeTrainRepository(),
      ),
      child: AppStringsScope(
        strings: arabic ? AppStrings.arabic : AppStrings.fallback,
        child: MaterialApp(
          locale: Locale(arabic ? 'ar' : 'en'),
          localizationsDelegates: const [
            GlobalMaterialLocalizations.delegate,
            GlobalWidgetsLocalizations.delegate,
            GlobalCupertinoLocalizations.delegate,
          ],
          supportedLocales: const [Locale('en'), Locale('ar')],
          home: child,
        ),
      ),
    ),
  );
  await tester.pump();
  await tester.pump(const Duration(milliseconds: 50));
}

void main() {
  group('parsing', () {
    test('parses every new field', () {
      final e = parseExercise(_fullJson);
      expect(e.description, 'A horizontal pull.');
      expect(e.primaryMuscles, ['lats', 'upper_back']);
      expect(e.secondaryMuscles, ['biceps']);
      expect(e.difficulty, ExerciseDifficulty.intermediate);
      expect(e.commonMistakes, ['Rounding the back']);
      expect(e.safetyNotes, ['Keep a neutral spine']);
      expect(e.imageUrl, isNull);
      expect(e.imageCredit, 'CC-BY Studio');
      expect(e.videoUrl, 'https://example.com/row');
      expect(e.isReviewed, isTrue);
      expect(e.categoryNames, ['Back']);
    });

    test('minimal payload falls back safely', () {
      final e = parseExercise({
        'id': 1,
        'name': 'Run',
        'muscle_group': 'cardio',
        'video_url': 'http://insecure.test/x',
        'difficulty': 'bogus',
      });
      expect(e.primaryMuscles, isEmpty);
      expect(e.difficulty, isNull);
      expect(e.videoUrl, isNull);
      expect(e.contentStatus, 'draft');
      expect(e.hasGuidance, isFalse);
    });

    test('every backend muscle has EN and AR labels', () {
      const keys = [
        'chest',
        'upper_back',
        'lats',
        'traps',
        'front_delts',
        'side_delts',
        'rear_delts',
        'biceps',
        'triceps',
        'forearms',
        'abs',
        'obliques',
        'lower_back',
        'glutes',
        'quads',
        'hamstrings',
        'adductors',
        'abductors',
        'calves',
        'hip_flexors',
        'full_body',
        'cardiovascular',
      ];
      for (final key in keys) {
        expect(AppStrings.fallback.muscleLabels, contains(key));
        expect(AppStrings.arabic.muscleLabels, contains(key));
      }
    });

    test('instructionSteps strips numbering', () {
      expect(instructionSteps('1. A\n\n2) B'), ['A', 'B']);
    });
  });

  group('query building', () {
    test('exerciseQuery uses q, category and difficulty', () {
      expect(
        exerciseQuery(
          category: 'back',
          difficulty: ExerciseDifficulty.advanced,
          query: ' row ',
        ),
        {'q': 'row', 'category': 'back', 'difficulty': 'advanced'},
      );
      expect(exerciseQuery(), isEmpty);
    });

    test('repository sends the query to /exercises', () async {
      Map<String, String>? seen;
      final repo = ApiExerciseRepository(
        ApiClient(
          baseUrl: 'https://x.test/api/v1',
          client: MockClient((request) async {
            seen = request.url.queryParameters;
            return http.Response(
              jsonEncode({
                'data': [_fullJson],
              }),
              200,
              headers: {'content-type': 'application/json'},
            );
          }),
        ),
      );
      final list = await repo.exercises(
        query: 'row',
        difficulty: ExerciseDifficulty.beginner,
      );
      expect(seen!['q'], 'row');
      expect(seen!['difficulty'], 'beginner');
      expect(list.single.name, 'Barbell Row');
    });
  });

  group('library filters', () {
    testWidgets('search (debounced) and difficulty chip hit the repository', (
      tester,
    ) async {
      final repo = _RecordingRepository();
      await _pump(tester, LibraryScreen(repository: repo));
      expect(repo.calls.last.q, '');

      await tester.enterText(find.byType(TextField), 'row');
      await tester.pump(const Duration(milliseconds: 500));
      expect(repo.calls.last.q, 'row');

      await tester.ensureVisible(find.text('Advanced').first);
      await tester.pump();
      await tester.tap(find.text('Advanced').first);
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 50));
      expect(repo.calls.last.difficulty, ExerciseDifficulty.advanced);
      expect(repo.calls.last.q, 'row');
    });
  });

  group('detail screen', () {
    testWidgets('full data renders every section', (tester) async {
      await _pump(
        tester,
        ExerciseDetailScreen(exercise: parseExercise(_fullJson)),
      );
      expect(find.text('Barbell Row'), findsOneWidget);
      expect(find.text('Intermediate'), findsOneWidget);
      expect(find.text('Back'), findsWidgets);
      expect(find.text('A horizontal pull.'), findsOneWidget);
      expect(find.text('Lats'), findsOneWidget);
      expect(find.text('Upper back'), findsOneWidget);
      expect(find.text('Biceps'), findsOneWidget);
      expect(find.text('Hinge at the hips.'), findsOneWidget);
      expect(find.text('Row to the navel.'), findsOneWidget);
      expect(find.text('Rounding the back'), findsOneWidget);
      expect(find.text('Keep a neutral spine'), findsOneWidget);
      expect(find.text('https://example.com/row'), findsOneWidget);
      expect(find.text('Copy link'), findsOneWidget);
      // Reviewed: no draft note; no image: icon fallback, no credit line.
      expect(find.text('Guidance pending coach review'), findsNothing);
      expect(
        find.byKey(const ValueKey('exercise-image-fallback')),
        findsOneWidget,
      );
      expect(find.textContaining('CC-BY'), findsNothing);
    });

    testWidgets('video link is copy-only (no external launch)', (tester) async {
      final copied = <String?>[];
      tester.binding.defaultBinaryMessenger.setMockMethodCallHandler(
        SystemChannels.platform,
        (call) async {
          if (call.method == 'Clipboard.setData') {
            copied.add((call.arguments as Map)['text'] as String?);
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
      await _pump(
        tester,
        ExerciseDetailScreen(exercise: parseExercise(_fullJson)),
      );
      expect(find.byType(SelectableText), findsWidgets);
      await tester.ensureVisible(find.text('Copy link'));
      await tester.tap(find.text('Copy link'));
      await tester.pump();
      expect(copied, ['https://example.com/row']);
    });

    testWidgets('minimal data: fallback tile, no video, draft note, empty', (
      tester,
    ) async {
      await _pump(
        tester,
        ExerciseDetailScreen(
          exercise: parseExercise({
            'id': 2,
            'name': 'Mystery Move',
            'muscle_group': 'core',
          }),
        ),
      );
      expect(find.text('Mystery Move'), findsOneWidget);
      expect(
        find.byKey(const ValueKey('exercise-image-fallback')),
        findsOneWidget,
      );
      expect(find.text('Copy link'), findsNothing);
      expect(find.text('VIDEO'), findsNothing);
      expect(find.text('Guidance pending coach review'), findsOneWidget);
      expect(find.text('No guidance yet'), findsOneWidget);
    });

    testWidgets('loads by id and shows the result', (tester) async {
      await _pump(
        tester,
        ExerciseDetailScreen(
          exerciseId: '7',
          repository: _RecordingRepository(),
        ),
      );
      await tester.pump();
      expect(find.text('Barbell Row'), findsOneWidget);
    });

    testWidgets('renders in Arabic RTL with Arabic labels', (tester) async {
      await _pump(
        tester,
        ExerciseDetailScreen(exercise: parseExercise(_fullJson)),
        arabic: true,
      );
      expect(
        Directionality.of(tester.element(find.text('Barbell Row'))),
        TextDirection.rtl,
      );
      expect(find.text('العضلات الأساسية'), findsOneWidget);
      expect(find.text('الصدر'), findsNothing);
      expect(find.text('أعلى الظهر'), findsOneWidget);
      expect(find.text('ملاحظات السلامة'), findsOneWidget);
      expect(tester.takeException(), isNull);
    });
  });
}
