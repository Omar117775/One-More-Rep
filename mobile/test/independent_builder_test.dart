import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:mobile/core/api_exception.dart';
import 'package:mobile/core/app_controller.dart';
import 'package:mobile/core/app_scope.dart';
import 'package:mobile/core/token_store.dart';
import 'package:mobile/design/app_theme.dart';
import 'package:mobile/features/library/exercise.dart';
import 'package:mobile/features/library/exercise_repository.dart';
import 'package:mobile/features/programs/add_exercise_sheet.dart';
import 'package:mobile/features/programs/custom_exercise_repository.dart';
import 'package:mobile/features/programs/my_exercises_screen.dart';
import 'package:mobile/features/programs/program_builder_screen.dart';
import 'package:mobile/features/programs/program_builder_view_model.dart';
import 'package:mobile/features/programs/program_detail_screen.dart';
import 'package:mobile/features/programs/program_draft.dart';
import 'package:mobile/localization/app_strings.dart';

import 'fake_auth_repository.dart';
import 'fake_program_repository.dart';
import 'fakes.dart';

class _Catalog implements ExerciseRepository, CustomExerciseListing {
  int customCalls = 0;

  static const _items = [
    Exercise(
      id: '5',
      name: 'Bench Press',
      group: ExerciseGroup.chest,
      equipment: 'Barbell',
      isCardio: false,
      instructions: '',
    ),
    Exercise(
      id: '900',
      name: 'My Cable Fly',
      group: ExerciseGroup.chest,
      equipment: '',
      isCardio: false,
      instructions: '',
      isCustom: true,
    ),
    Exercise(
      id: '901',
      name: 'Old Retired Move',
      group: ExerciseGroup.chest,
      equipment: '',
      isCardio: false,
      instructions: '',
      isCustom: true,
      isRetired: true,
    ),
  ];

  @override
  Future<List<Exercise>> exercises({
    String? category,
    ExerciseDifficulty? difficulty,
    String? query,
  }) async => [_items.first];

  @override
  Future<List<Exercise>> exercisesWithCustom({
    String? category,
    ExerciseDifficulty? difficulty,
    String? query,
  }) async {
    customCalls++;
    return _items;
  }

  @override
  Future<Exercise> exercise(String id) async => _items.first;

  @override
  Future<List<ExerciseCategory>> categories() async => const [];
}

AppController _controller(
  FakeProgramRepository programs, {
  CustomExerciseRepository? custom,
}) {
  final controller = AppController(
    initialLanguageCode: 'en',
    tokenStore: MemoryTokenStore(),
    auth: FakeAuthRepository(),
    programs: programs,
    customExercises: custom,
  );
  controller.api.authToken = 'test-token';
  controller.user = testUser();
  return controller;
}

Widget _host(AppController controller, Widget home, {bool arabic = false}) =>
    AppScope(
      controller: controller,
      child: MaterialApp(
        theme: buildAppTheme(),
        home: Directionality(
          textDirection: arabic ? TextDirection.rtl : TextDirection.ltr,
          child: AppStringsScope(
            strings: arabic ? AppStrings.arabic : AppStrings.english,
            child: home,
          ),
        ),
      ),
    );

Future<void> _settle(WidgetTester tester) async {
  await tester.pump();
  await tester.pump(const Duration(milliseconds: 100));
  await tester.pump(const Duration(milliseconds: 400));
}

void _bigView(WidgetTester tester) {
  tester.view.physicalSize = const Size(800, 4000);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
}

Future<void> _type(WidgetTester tester, Key key, String text) async {
  await tester.enterText(
    find.descendant(of: find.byKey(key), matching: find.byType(TextFormField)),
    text,
  );
  await tester.pump();
}

Future<void> _tapKey(WidgetTester tester, Key key) async {
  await tester.ensureVisible(find.byKey(key));
  await tester.tap(find.byKey(key));
  await _settle(tester);
}

/// Opens the "+" sheet for day 0 and creates a manual exercise.
Future<void> _addManual(
  WidgetTester tester, {
  required String name,
  int extraSets = 0,
  int restSteps = 0,
  String reps = '10',
  String notes = '',
}) async {
  await _tapKey(tester, const ValueKey('add-exercise-0'));
  await _tapKey(tester, const ValueKey('add-manual'));
  await _type(tester, const ValueKey('manual-name'), name);
  for (var i = 0; i < extraSets; i++) {
    await _tapKey(tester, const ValueKey('manual-sets-inc'));
  }
  for (var i = 0; i < restSteps; i++) {
    await _tapKey(tester, const ValueKey('manual-rest-inc'));
  }
  await _type(tester, const ValueKey('manual-target_reps'), reps);
  if (notes.isNotEmpty) {
    await _type(tester, const ValueKey('manual-notes'), notes);
  }
  await _tapKey(tester, const ValueKey('manual-submit'));
}

void main() {
  setUpAll(() async {
    await initializeDateFormatting('en');
    await initializeDateFormatting('ar');
  });

  group('payload', () {
    test('manual exercises are sent as custom_exercise with exact fields', () {
      final draft = ProgramDraft(
        name: 'Home plan',
        description: '',
        days: [
          DraftDay(
            dayNumber: 1,
            name: 'Push',
            exercises: [
              DraftExercise.manual(name: 'Cable Fly', notes: 'Slow tempo'),
              DraftExercise.manual(
                name: 'Dips',
                metricType: 'bodyweight_reps',
                sets: '4',
                reps: '12',
                restSeconds: '60',
              ),
              DraftExercise.manual(
                name: 'Plank',
                metricType: 'duration',
                durationSeconds: '45',
                restSeconds: '30',
              ),
            ],
          ),
        ],
      );
      expect(draft.validate(), isEmpty);
      expect(draft.toJson(), {
        'name': 'Home plan',
        'description': null,
        'days': [
          {
            'day_number': 1,
            'name': 'Push',
            'exercises': [
              {
                'custom_exercise': {
                  'name': 'Cable Fly',
                  'metric_type': 'weight_reps',
                },
                'sort_order': 0,
                'target_sets': 3,
                'target_reps': 10,
                'notes': 'Slow tempo',
                'rest_seconds': 90,
              },
              {
                'custom_exercise': {
                  'name': 'Dips',
                  'metric_type': 'bodyweight_reps',
                },
                'sort_order': 1,
                'target_sets': 4,
                'target_reps': 12,
                'rest_seconds': 60,
              },
              {
                'custom_exercise': {'name': 'Plank', 'metric_type': 'duration'},
                'sort_order': 2,
                'target_sets': 3,
                'target_duration_seconds': 45,
                'rest_seconds': 30,
              },
            ],
            'cardio_items': <Object>[],
          },
        ],
      });
    });

    test('range mode sends min/max and catalog rows send exercise_id', () {
      final draft = ProgramDraft(
        name: 'Plan',
        days: [
          DraftDay(
            dayNumber: 2,
            name: 'Legs',
            exercises: [
              DraftExercise(
                exerciseId: 5,
                name: 'Squat',
                repsMin: '6',
                repsMax: '8',
                weightKg: '100',
              ),
            ],
          ),
        ],
      );
      final row =
          ((draft.toJson()['days'] as List).single as Map)['exercises'] as List;
      expect(row.single, {
        'exercise_id': 5,
        'sort_order': 0,
        'target_sets': 3,
        'target_reps_min': 6,
        'target_reps_max': 8,
        'target_weight_kg': 100.0,
      });
    });

    test('reorder moves the row and sort_order follows the new order', () {
      final vm = ProgramBuilderViewModel(
        repository: FakeProgramRepository(),
        draft: ProgramDraft(
          name: 'Plan',
          days: [
            DraftDay(
              dayNumber: 1,
              name: 'Day',
              exercises: [
                for (final n in ['A', 'B', 'C'])
                  DraftExercise.manual(name: 'Move $n'),
              ],
            ),
          ],
        ),
      );
      vm.reorderExercise(0, 0, 2);
      final rows =
          ((vm.draft.toJson()['days'] as List).single as Map)['exercises']
              as List;
      expect(
        [for (final r in rows) (r as Map)['custom_exercise']['name']],
        ['Move B', 'Move C', 'Move A'],
      );
      expect([for (final r in rows) (r as Map)['sort_order']], [0, 1, 2]);
    });
  });

  group('exercise validation (mirrors the backend)', () {
    Map<String, DraftIssue> check(DraftExercise e) =>
        ProgramDraft.validateExercise(e);

    test('manual exercise rules', () {
      expect(check(DraftExercise.manual(name: '')), {
        'custom_exercise.name': DraftIssue.required,
      });
      expect(check(DraftExercise.manual(name: 'A')), {
        'custom_exercise.name': DraftIssue.exerciseNameLength,
      });
      expect(
        check(DraftExercise.manual(name: 'x' * 81)),
        containsPair('custom_exercise.name', DraftIssue.exerciseNameLength),
      );
      expect(check(DraftExercise.manual(name: 'Valid')), isEmpty);
      expect(
        check(DraftExercise.manual(name: 'Valid', sets: '0')),
        containsPair('target_sets', DraftIssue.setsRange),
      );
      expect(
        check(DraftExercise.manual(name: 'Valid', reps: '101')),
        containsPair('target_reps', DraftIssue.repsRange),
      );
      expect(
        check(DraftExercise.manual(name: 'Valid', restSeconds: '3601')),
        containsPair('rest_seconds', DraftIssue.restRange),
      );
      expect(
        check(DraftExercise.manual(name: 'Valid', notes: 'n' * 501)),
        containsPair('notes', DraftIssue.notesLength),
      );
      expect(
        check(DraftExercise.manual(name: 'Valid', metricType: 'duration')),
        containsPair('target_duration_seconds', DraftIssue.durationRange),
      );
    });
  });

  group('builder screen', () {
    testWidgets('creates a plan with three manual exercises', (tester) async {
      _bigView(tester);
      final repo = FakeProgramRepository();
      await tester.pumpWidget(
        _host(_controller(repo), ProgramBuilderScreen(repository: repo)),
      );
      await _settle(tester);

      await _type(tester, const ValueKey('program-name'), 'Home plan');
      await tester.pump();
      final dayName = find.byWidgetPredicate(
        (w) => w.key.toString().contains('day-name-'),
      );
      await tester.enterText(
        find.descendant(of: dayName, matching: find.byType(TextFormField)),
        'Push',
      );

      await _addManual(
        tester,
        name: 'Cable Fly',
        extraSets: 1,
        restSteps: 1,
        reps: '12',
        notes: 'Slow tempo',
      );
      await _addManual(tester, name: 'Dips', reps: '8');
      await _addManual(tester, name: 'Push Ups', extraSets: 2, reps: '20');
      expect(find.text('Cable Fly'), findsOneWidget);
      expect(find.text('Push Ups'), findsOneWidget);

      await tester.tap(find.text('Save program'));
      await _settle(tester);

      expect(repo.createCalls, 1);
      final days = repo.lastDraft!.toJson()['days'] as List;
      expect((days.single as Map)['exercises'], [
        {
          'custom_exercise': {
            'name': 'Cable Fly',
            'metric_type': 'weight_reps',
          },
          'sort_order': 0,
          'target_sets': 4,
          'target_reps': 12,
          'notes': 'Slow tempo',
          'rest_seconds': 105,
        },
        {
          'custom_exercise': {'name': 'Dips', 'metric_type': 'weight_reps'},
          'sort_order': 1,
          'target_sets': 3,
          'target_reps': 8,
          'rest_seconds': 90,
        },
        {
          'custom_exercise': {'name': 'Push Ups', 'metric_type': 'weight_reps'},
          'sort_order': 2,
          'target_sets': 5,
          'target_reps': 20,
          'rest_seconds': 90,
        },
      ]);
    });

    testWidgets('adds a catalog exercise from the library incl. custom', (
      tester,
    ) async {
      _bigView(tester);
      final repo = FakeProgramRepository();
      final catalog = _Catalog();
      await tester.pumpWidget(
        _host(
          _controller(repo),
          ProgramBuilderScreen(repository: repo, exercises: catalog),
        ),
      );
      await _settle(tester);

      await _tapKey(tester, const ValueKey('add-exercise-0'));
      expect(find.text('Add from library'), findsOneWidget);
      expect(find.text('Create manual exercise'), findsOneWidget);
      await _tapKey(tester, const ValueKey('add-from-library'));

      expect(catalog.customCalls, greaterThan(0));
      expect(find.text('My Cable Fly'), findsOneWidget);
      expect(find.text('Custom'), findsOneWidget);
      // Retired exercises cannot be picked again.
      expect(find.text('Old Retired Move'), findsNothing);

      await _tapKey(tester, const ValueKey('pick-5'));
      expect(find.text('Bench Press'), findsOneWidget);

      final day = repo.lastDraft;
      expect(day, isNull);
      await _type(tester, const ValueKey('program-name'), 'Plan');
      final dayName = find.byWidgetPredicate(
        (w) => w.key.toString().contains('day-name-'),
      );
      await tester.enterText(
        find.descendant(of: dayName, matching: find.byType(TextFormField)),
        'Push',
      );
      await tester.tap(find.text('Save program'));
      await _settle(tester);
      final rows =
          ((repo.lastDraft!.toJson()['days'] as List).single
                  as Map)['exercises']
              as List;
      expect(rows.single, containsPair('exercise_id', 5));
      expect(rows.single, isNot(contains('custom_exercise')));
    });

    testWidgets('dragging the handle reorders the rows', (tester) async {
      _bigView(tester);
      final repo = FakeProgramRepository();
      final program = fakeProgram(
        exercises: [
          fakeProgramExercise(id: 1, name: 'First Move'),
          fakeProgramExercise(id: 2, name: 'Second Move'),
          fakeProgramExercise(id: 3, name: 'Third Move'),
        ],
      );
      await tester.pumpWidget(
        _host(
          _controller(repo),
          ProgramBuilderScreen(repository: repo, existing: program),
        ),
      );
      await _settle(tester);

      final handle = find
          .byWidgetPredicate((w) => w.key.toString().contains('drag-'))
          .first;
      await tester.timedDrag(
        handle,
        const Offset(0, 190),
        const Duration(milliseconds: 600),
      );
      await _settle(tester);

      await tester.tap(find.text('Save program'));
      await _settle(tester);
      final rows =
          ((repo.lastDraft!.toJson()['days'] as List).single
                  as Map)['exercises']
              as List;
      expect([for (final r in rows) (r as Map)['exercise_id']], [2, 3, 1]);
      expect([for (final r in rows) (r as Map)['sort_order']], [0, 1, 2]);
    });

    testWidgets('edit in place and delete with undo', (tester) async {
      _bigView(tester);
      final repo = FakeProgramRepository();
      final program = fakeProgram(
        exercises: [
          fakeProgramExercise(id: 1, name: 'Bench Press'),
          fakeProgramExercise(id: 2, name: 'Row'),
        ],
      );
      await tester.pumpWidget(
        _host(
          _controller(repo),
          ProgramBuilderScreen(repository: repo, existing: program),
        ),
      );
      await _settle(tester);

      // Expand the first card and bump the sets.
      await tester.tap(find.text('Bench Press'));
      await _settle(tester);
      final setsInc = find.byWidgetPredicate(
        (w) =>
            w.key.toString().contains('sets-') &&
            w.key.toString().contains('-inc'),
      );
      await tester.tap(setsInc);
      await _settle(tester);
      expect(find.textContaining('4 × 8-12'), findsOneWidget);

      // Delete it: gone, snackbar offers undo.
      final remove = find
          .byWidgetPredicate((w) => w.key.toString().contains('remove-'))
          .first;
      await tester.tap(remove);
      await _settle(tester);
      expect(find.text('Bench Press'), findsNothing);
      expect(find.text('Exercise removed'), findsOneWidget);

      await tester.tap(find.text('Undo'));
      await _settle(tester);
      expect(find.text('Bench Press'), findsOneWidget);
      expect(find.text('Row'), findsOneWidget);
      // Order is restored: Bench Press is first again.
      expect(
        tester.getTopLeft(find.text('Bench Press')).dy,
        lessThan(tester.getTopLeft(find.text('Row')).dy),
      );
    });

    testWidgets('maps 422 errors onto each field of the row', (tester) async {
      _bigView(tester);
      final repo = FakeProgramRepository()
        ..writeError = const ApiException.server(
          message: 'invalid',
          statusCode: 422,
          fieldErrors: {
            'days.0.exercises.0.target_sets': ['Sets are wrong.'],
            'days.0.exercises.0.rest_seconds': ['Rest is wrong.'],
            'days.0.exercises.0.target_reps_min': ['Reps are wrong.'],
            'days.0.exercises.0.notes': ['Notes are wrong.'],
            'days.0.name': ['Day name is wrong.'],
          },
        );
      await tester.pumpWidget(
        _host(
          _controller(repo),
          ProgramBuilderScreen(repository: repo, existing: fakeProgram()),
        ),
      );
      await _settle(tester);
      await tester.tap(find.text('Save program'));
      await _settle(tester);
      for (final message in [
        'Sets are wrong.',
        'Rest is wrong.',
        'Reps are wrong.',
        'Notes are wrong.',
        'Day name is wrong.',
      ]) {
        expect(find.text(message), findsOneWidget, reason: message);
      }
    });

    testWidgets('manual row custom_exercise.name error maps to its field', (
      tester,
    ) async {
      _bigView(tester);
      final repo = FakeProgramRepository();
      final vm = ProgramBuilderViewModel(
        repository: repo,
        draft: ProgramDraft(
          name: 'Plan',
          days: [
            DraftDay(
              dayNumber: 1,
              name: 'Day',
              exercises: [DraftExercise.manual(name: 'Valid name')],
            ),
          ],
        ),
      );
      repo.writeError = const ApiException.server(
        message: 'invalid',
        statusCode: 422,
        fieldErrors: {
          'days.0.exercises.0.custom_exercise.name': ['Name taken.'],
        },
      );
      await vm.save();
      expect(
        vm.serverError('days.0.exercises.0.custom_exercise.name'),
        'Name taken.',
      );
      expect(vm.unattachedServerErrors, isEmpty);
      expect(vm.draft.days.first.exercises.first.expanded, isTrue);
    });

    testWidgets('retired exercises keep a retired badge', (tester) async {
      _bigView(tester);
      final repo = FakeProgramRepository();
      final program = fakeProgram(
        exercises: [
          fakeProgramExercise(name: 'Gone Move', retired: true, custom: true),
        ],
      );
      await tester.pumpWidget(
        _host(
          _controller(repo),
          ProgramBuilderScreen(repository: repo, existing: program),
        ),
      );
      await _settle(tester);
      expect(find.text('Retired'), findsOneWidget);
      expect(find.text('Custom'), findsOneWidget);
    });

    testWidgets('coach plans never open the builder', (tester) async {
      final repo = FakeProgramRepository();
      final coach = fakeProgram(ownerType: 'coach', coachId: 5);
      Future<bool?>? result;
      await tester.pumpWidget(
        _host(
          _controller(repo),
          Builder(
            builder: (context) => TextButton(
              onPressed: () => result = ProgramBuilderScreen.push(
                context,
                repository: repo,
                existing: coach,
              ),
              child: const Text('open'),
            ),
          ),
        ),
      );
      await tester.tap(find.text('open'));
      await _settle(tester);
      expect(find.byType(ProgramBuilderScreen), findsNothing);
      expect(await result, isNull);

      // The detail screen of a coach plan offers no edit action either.
      await tester.pumpWidget(
        _host(
          _controller(repo),
          ProgramDetailScreen(program: coach, repository: repo),
        ),
      );
      await _settle(tester);
      expect(find.byKey(const ValueKey('open-my-exercises')), findsNothing);
      expect(find.text('Edit program'), findsNothing);
    });
  });

  group('manual exercise form', () {
    Future<void> pumpForm(WidgetTester tester) async {
      _bigView(tester);
      final repo = FakeProgramRepository();
      DraftExercise? result;
      await tester.pumpWidget(
        _host(
          _controller(repo),
          Scaffold(
            body: Builder(
              builder: (context) => TextButton(
                onPressed: () async =>
                    result = await showAddExerciseFlow(context),
                child: const Text('go'),
              ),
            ),
          ),
        ),
      );
      await tester.tap(find.text('go'));
      await _settle(tester);
      await _tapKey(tester, const ValueKey('add-manual'));
      addTearDown(() => expect(result, anyOf(isNull, isA<DraftExercise>())));
    }

    testWidgets('validates name, reps and notes before adding', (tester) async {
      await pumpForm(tester);
      await _tapKey(tester, const ValueKey('manual-submit'));
      expect(find.text('Required'), findsOneWidget);

      await _type(tester, const ValueKey('manual-name'), 'A');
      expect(find.text('Name must be 2 to 80 characters.'), findsOneWidget);

      await _type(tester, const ValueKey('manual-name'), 'Cable Row');
      await _type(tester, const ValueKey('manual-target_reps'), '0');
      await _tapKey(tester, const ValueKey('manual-submit'));
      expect(find.text('Reps must be 1 to 100'), findsOneWidget);
      // The sheet stays open while invalid.
      expect(find.byKey(const ValueKey('manual-submit')), findsOneWidget);

      await _type(tester, const ValueKey('manual-target_reps'), '10');
      await _tapKey(tester, const ValueKey('manual-submit'));
      expect(find.byKey(const ValueKey('manual-submit')), findsNothing);
    });
  });

  group('my exercises', () {
    testWidgets('lists, creates, edits and deletes with the outcome', (
      tester,
    ) async {
      _bigView(tester);
      final custom = FakeCustomExerciseRepository(const [
        CustomExercise(id: 1, name: 'Sled Push'),
        CustomExercise(id: 2, name: 'Used Move'),
      ])..outcomes[2] = CustomExerciseOutcome.retired;
      final repo = FakeProgramRepository();
      await tester.pumpWidget(
        _host(_controller(repo, custom: custom), const MyExercisesScreen()),
      );
      await _settle(tester);
      expect(find.text('Sled Push'), findsOneWidget);
      expect(find.text('Used Move'), findsOneWidget);

      // Create.
      await _tapKey(tester, const ValueKey('create-custom-exercise'));
      await _type(tester, const ValueKey('custom-name'), 'Farmer Walk');
      await _tapKey(tester, const ValueKey('custom-save'));
      expect(find.text('Farmer Walk'), findsOneWidget);
      expect(custom.lastBody!['name'], 'Farmer Walk');
      expect(custom.lastBody!['metric_type'], 'weight_reps');

      // Edit.
      await _tapKey(tester, const ValueKey('edit-1'));
      await _type(tester, const ValueKey('custom-name'), 'Sled Drag');
      await _tapKey(tester, const ValueKey('custom-save'));
      expect(find.text('Sled Drag'), findsOneWidget);
      expect(find.text('Sled Push'), findsNothing);

      // Delete: backend says deleted -> row disappears.
      await _tapKey(tester, const ValueKey('delete-1'));
      await tester.tap(find.text('Delete').last);
      await _settle(tester);
      expect(find.text('Sled Drag'), findsNothing);
      expect(find.text('Exercise deleted'), findsOneWidget);

      // Delete: backend says retired -> row stays with the badge, no actions.
      await _tapKey(tester, const ValueKey('delete-2'));
      await tester.tap(find.text('Delete').last);
      await _settle(tester);
      expect(find.text('Used Move'), findsOneWidget);
      expect(find.text('Retired'), findsOneWidget);
      expect(find.byKey(const ValueKey('delete-2')), findsNothing);
      expect(
        find.text('Exercise retired. It stays in your history.'),
        findsOneWidget,
      );
    });

    testWidgets('maps 422 to the field and shows the 429 rate limit', (
      tester,
    ) async {
      _bigView(tester);
      final custom = FakeCustomExerciseRepository(const [])
        ..writeError = const ApiException.server(
          message: 'invalid',
          statusCode: 422,
          fieldErrors: {
            'name': ['That name is taken.'],
          },
        );
      await tester.pumpWidget(
        _host(
          _controller(FakeProgramRepository(), custom: custom),
          const MyExercisesScreen(),
        ),
      );
      await _settle(tester);
      expect(find.text('No custom exercises yet'), findsOneWidget);

      await _tapKey(tester, const ValueKey('create-custom-exercise'));
      await _type(tester, const ValueKey('custom-name'), 'Taken');
      await _tapKey(tester, const ValueKey('custom-save'));
      expect(find.text('That name is taken.'), findsOneWidget);

      custom.writeError = const ApiException.server(
        message: 'Too Many Attempts.',
        statusCode: 429,
      );
      await _tapKey(tester, const ValueKey('custom-save'));
      expect(
        find.text('Too many requests. Please try again in a moment.'),
        findsWidgets,
      );
    });

    testWidgets('D20: equipment is picked from the server codes, not typed', (
      tester,
    ) async {
      _bigView(tester);
      final custom = FakeCustomExerciseRepository(const [
        CustomExercise(id: 1, name: 'Sled Push', equipment: 'resistance_band'),
      ]);
      await tester.pumpWidget(
        _host(
          _controller(FakeProgramRepository(), custom: custom),
          const MyExercisesScreen(),
        ),
      );
      await _settle(tester);
      // The list shows a label, never the raw code.
      expect(find.text('Resistance band'), findsOneWidget);
      expect(find.text('resistance_band'), findsNothing);

      await _tapKey(tester, const ValueKey('create-custom-exercise'));
      await _type(tester, const ValueKey('custom-name'), 'Landmine Press');
      await tester.tap(find.byKey(const ValueKey('custom-equipment')));
      await _settle(tester);
      await tester.tap(find.text('Barbell').last);
      await _settle(tester);
      await _tapKey(tester, const ValueKey('custom-save'));
      expect(custom.lastBody!['equipment'], 'barbell');

      // "None" sends an empty value (null on the server).
      await _tapKey(tester, const ValueKey('create-custom-exercise'));
      await _type(tester, const ValueKey('custom-name'), 'Plank Walk');
      await _tapKey(tester, const ValueKey('custom-save'));
      expect(custom.lastBody!['equipment'], anyOf(isNull, ''));
    });

    testWidgets('renders in Arabic (RTL)', (tester) async {
      _bigView(tester);
      final custom = FakeCustomExerciseRepository(const [
        CustomExercise(id: 1, name: 'Sled Push'),
      ]);
      await tester.pumpWidget(
        _host(
          _controller(FakeProgramRepository(), custom: custom),
          const MyExercisesScreen(),
          arabic: true,
        ),
      );
      await _settle(tester);
      expect(find.text('تماريني'), findsOneWidget);
      expect(find.text('Sled Push'), findsOneWidget);
    });
  });
}
