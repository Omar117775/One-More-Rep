import 'dart:convert';
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:mobile/core/formatters.dart';
import 'package:mobile/components/subscription_required.dart';
import 'package:mobile/core/api_client.dart';
import 'package:mobile/core/api_exception.dart';
import 'package:mobile/core/app_controller.dart';
import 'package:mobile/core/app_scope.dart';
import 'package:mobile/core/token_store.dart';
import 'package:mobile/data/models/workout_session.dart';
import 'package:mobile/design/app_theme.dart';
import 'package:mobile/features/library/api_exercise_repository.dart';
import 'package:mobile/features/programs/api_program_repository.dart';
import 'package:mobile/features/programs/program_builder_screen.dart';
import 'package:mobile/features/programs/program_builder_view_model.dart';
import 'package:mobile/features/programs/program_draft.dart';
import 'package:mobile/features/programs/program_detail_screen.dart';
import 'package:mobile/features/programs/programs_screen.dart';
import 'package:mobile/features/records/personal_record.dart';
import 'package:mobile/features/records/personal_records_repository.dart';
import 'package:mobile/features/records/personal_records_screen.dart';
import 'package:mobile/features/schedule/schedule_entry.dart';
import 'package:mobile/features/schedule/schedule_repository.dart';
import 'package:mobile/features/schedule/schedule_screen.dart';
import 'package:mobile/features/train/session_log_screen.dart';
import 'package:mobile/localization/app_strings.dart';

import 'fake_auth_repository.dart';
import 'fake_program_repository.dart';
import 'fakes.dart';

import 'package:mobile/design/app_icons.dart';

http.Response _json(int status, Object body) => http.Response(
  jsonEncode(body),
  status,
  headers: {'content-type': 'application/json'},
);

ApiClient _client(Future<http.Response> Function(http.Request) handler) =>
    ApiClient(baseUrl: 'https://x.test/api/v1', client: MockClient(handler));

AppController _controller({
  FakeProgramRepository? programs,
  FakeScheduleRepository? schedule,
  FakePersonalRecordsRepository? records,
  FakeTrainRepository? train,
}) {
  final controller = AppController(
    initialLanguageCode: 'en',
    tokenStore: MemoryTokenStore(),
    auth: FakeAuthRepository(),
    train: train ?? FakeTrainRepository(),
    programs: programs ?? FakeProgramRepository(),
    schedule: schedule ?? FakeScheduleRepository(),
    personalRecords: records ?? FakePersonalRecordsRepository(const []),
  );
  controller.api.authToken = 'test-token';
  controller.user = testUser();
  return controller;
}

Widget _harness(
  AppController controller,
  Widget home, {
  AppStrings strings = AppStrings.english,
  TextDirection direction = TextDirection.ltr,
}) {
  return AppScope(
    controller: controller,
    child: MaterialApp(
      theme: buildAppTheme(),
      home: Directionality(
        textDirection: direction,
        child: AppStringsScope(strings: strings, child: home),
      ),
    ),
  );
}

Future<void> _settle(WidgetTester tester) async {
  await tester.pump();
  await tester.pump(const Duration(milliseconds: 100));
  await tester.pump(const Duration(milliseconds: 100));
}

final _programJson = {
  'id': 10,
  'owner_type': 'trainee',
  'name': 'My Plan',
  'description': null,
  'is_active': true,
  'days': [
    {
      'id': 100,
      'day_number': 1,
      'name': 'Push',
      'exercises': [
        {
          'id': 1000,
          'exercise_id': 5,
          'sort_order': 0,
          'target_sets': 3,
          'target_reps_min': 8,
          'target_reps_max': 12,
          'target_weight_kg': '60.00',
          'target_duration_seconds': null,
          'target_distance_km': null,
          'rest_seconds': 90,
          'exercise': {'id': 5, 'name': 'Bench', 'metric_type': 'weight_reps'},
        },
        {
          'id': 1001,
          'exercise_id': 6,
          'sort_order': 1,
          'target_sets': 2,
          'target_reps_min': null,
          'target_reps_max': null,
          'target_weight_kg': null,
          'target_duration_seconds': 45,
          'target_distance_km': null,
          'rest_seconds': null,
          'exercise': {'id': 6, 'name': 'Plank', 'metric_type': 'duration'},
        },
      ],
      'cardio_items': [
        {
          'id': 1,
          'sort_order': 0,
          'activity_type': 'running',
          'target_duration_seconds': 1200,
          'target_distance_km': '3.50',
          'notes': 'easy',
        },
      ],
    },
  ],
};

void main() {
  setUpAll(() async {
    await initializeDateFormatting('en');
    await initializeDateFormatting('ar');
  });

  group('release wiring', () {
    test('the mock program repository is gone and the API one is default', () {
      expect(
        File('lib/features/programs/mock_program_repository.dart').existsSync(),
        isFalse,
      );
      final controller = AppController(
        initialLanguageCode: 'en',
        tokenStore: MemoryTokenStore(),
        auth: FakeAuthRepository(),
        train: FakeTrainRepository(),
      );
      expect(controller.programs, isA<ApiProgramRepository>());
      expect(controller.schedule, isA<ApiScheduleRepository>());
      expect(controller.personalRecords, isA<ApiPersonalRecordsRepository>());
    });
  });

  group('repository parsing', () {
    test(
      'programs: own programs join their self assignment, coach separate',
      () {
        final coachProgram = {
          ..._programJson,
          'id': 20,
          'owner_type': 'coach',
          'name': 'Coach Plan',
        };
        final catalog = buildProgramCatalog(
          ownRaw: [_programJson],
          assignmentsRaw: [
            {
              'id': 77,
              'workout_program_id': 10,
              'status': 'active',
              'program': _programJson,
            },
            {
              'id': 88,
              'workout_program_id': 20,
              'status': 'active',
              'program': coachProgram,
            },
          ],
        );
        expect(catalog.ownPrograms, hasLength(1));
        expect(catalog.coachPrograms, hasLength(1));
        final own = catalog.ownPrograms.single;
        expect(own.isOwn, isTrue);
        expect(own.assignment?.id, 77);
        expect(own.canStartSession, isTrue);
        expect(catalog.coachPrograms.single.name, 'Coach Plan');
        expect(catalog.coachPrograms.single.isOwn, isFalse);

        final bench = own.days.single.exercises.first;
        expect(bench.targetWeightKg, 60);
        expect(bench.exercise.metricType, 'weight_reps');
        final plank = own.days.single.exercises.last;
        expect(plank.targetDurationSeconds, 45);
        expect(own.days.single.cardioItems.single.targetDistanceKm, 3.5);
      },
    );

    test(
      'ApiProgramRepository sends metric-correct JSON and maps 422',
      () async {
        http.Request? seen;
        final repo = ApiProgramRepository(
          _client((request) async {
            seen = request;
            if (request.method == 'POST') {
              return _json(422, {
                'message': 'invalid',
                'errors': {
                  'days.0.exercises.0.target_sets': ['Too many sets.'],
                },
              });
            }
            return _json(200, {'data': _programJson});
          }),
        );
        final draft = ProgramDraft(
          name: ' Plan ',
          days: [
            DraftDay(
              dayNumber: 3,
              name: 'Legs',
              exercises: [
                DraftExercise(
                  exerciseId: 5,
                  name: 'Squat',
                  repsMin: '5',
                  repsMax: '8',
                  weightKg: '100',
                  durationSeconds: '30',
                  restSeconds: '120',
                ),
              ],
            ),
          ],
        );
        try {
          await repo.create(draft);
          fail('expected 422');
        } on ApiException catch (e) {
          expect(e.isValidation, isTrue);
          expect(e.fieldErrors['days.0.exercises.0.target_sets'], isNotEmpty);
        }
        expect(seen!.url.path, '/api/v1/trainee/programs');
        final body = jsonDecode(seen!.body) as Map<String, dynamic>;
        expect(body['name'], 'Plan');
        final day = (body['days'] as List).single as Map<String, dynamic>;
        expect(day['day_number'], 3);
        final exercise =
            (day['exercises'] as List).single as Map<String, dynamic>;
        expect(exercise['target_weight_kg'], 100);
        expect(exercise['target_reps_min'], 5);
        // weight_reps never carries a duration target.
        expect(exercise.containsKey('target_duration_seconds'), isFalse);
        expect(exercise['rest_seconds'], 120);

        final updated = await repo.deactivate(10);
        expect(updated.name, 'My Plan');
        expect(seen!.method, 'DELETE');
      },
    );

    test('schedule entries parse every status and the range query', () async {
      http.Request? seen;
      final repo = ApiScheduleRepository(
        _client((request) async {
          seen = request;
          return _json(200, {
            'data': [
              for (final (i, s) in [
                'scheduled',
                'completed',
                'rest_day',
                'missed',
                'canceled',
              ].indexed)
                {
                  'id': i + 1,
                  'workout_assignment_id': 77,
                  'workout_program_day_id': i == 2 ? null : 100,
                  'scheduled_date': '2026-11-0${i + 1}',
                  'status': s,
                  'workout_session_id': s == 'completed' ? 9 : null,
                  'day': i == 2
                      ? null
                      : {
                          'id': 100,
                          'day_number': 1,
                          'name': 'Push',
                          'cardio_items': <Object>[],
                        },
                },
            ],
          });
        }),
      );
      final entries = await repo.range(
        from: DateTime(2026, 11, 1),
        to: DateTime(2026, 11, 30),
      );
      expect(seen!.url.queryParameters, {
        'from': '2026-11-01',
        'to': '2026-11-30',
      });
      expect(entries.map((e) => e.status), [
        ScheduleStatus.scheduled,
        ScheduleStatus.completed,
        ScheduleStatus.restDay,
        ScheduleStatus.missed,
        ScheduleStatus.canceled,
      ]);
      expect(entries.first.dateKey, '2026-11-01');
      expect(entries[1].sessionId, 9);
      expect(ScheduleStatus.scheduled.cancelable, isTrue);
      expect(ScheduleStatus.restDay.cancelable, isTrue);
      expect(ScheduleStatus.completed.cancelable, isFalse);

      final result =
          await ApiScheduleRepository(
            _client((request) async {
              seen = request;
              return _json(201, {
                'data': {'created': 4, 'rest_days': 3, 'skipped': 1},
              });
            }),
          ).generate(
            assignmentId: 77,
            from: DateTime(2026, 11, 2),
            to: DateTime(2026, 11, 30),
          );
      expect(result.created, 4);
      expect(result.restDays, 3);
      expect(jsonDecode(seen!.body), {
        'assignment_id': 77,
        'from': '2026-11-02',
        'to': '2026-11-30',
      });
    });

    test('personal records parse and group per exercise', () async {
      final repo = ApiPersonalRecordsRepository(
        _client(
          (_) async => _json(200, {
            'data': [
              {
                'id': 1,
                'exercise_id': 5,
                'exercise_name': 'Squat',
                'record_type': 'max_weight',
                'value': '140.00',
                'reps': 3,
                'workout_session_id': 12,
                'achieved_at': '2026-10-01T10:00:00+00:00',
              },
              {
                'id': 2,
                'exercise_id': 5,
                'exercise_name': 'Squat',
                'record_type': 'estimated_1rm',
                'value': '150.5',
                'reps': 3,
                'workout_session_id': 12,
                'achieved_at': '2026-10-01T10:00:00+00:00',
              },
              {
                'id': 3,
                'exercise_id': 2,
                'exercise_name': 'Pull-up',
                'record_type': 'max_bodyweight_reps',
                'value': 15,
                'reps': 15,
                'workout_session_id': 3,
                'achieved_at': '2026-09-01T10:00:00+00:00',
              },
            ],
          }),
        ),
      );
      final records = await repo.records();
      expect(records, hasLength(3));
      expect(records[1].type.isEstimate, isTrue);
      expect(records[1].value, 150.5);
      final groups = groupRecordsByExercise(records);
      expect(groups.map((g) => g.exerciseName), ['Pull-up', 'Squat']);
      expect(groups.last.records, hasLength(2));
    });

    test('exercises: categories and the category filter query', () async {
      final queries = <Map<String, String>>[];
      final repo = ApiExerciseRepository(
        _client((request) async {
          queries.add(request.url.queryParameters);
          if (request.url.path.endsWith('/exercise-categories')) {
            return _json(200, {
              'data': [
                {
                  'id': 1,
                  'slug': 'chest',
                  'name': 'Chest',
                  'exercises_count': 4,
                },
              ],
            });
          }
          return _json(200, {
            'data': [
              {
                'id': 5,
                'name': 'Bench',
                'muscle_group': 'chest',
                'equipment': 'barbell',
                'metric_type': 'weight_reps',
                'categories': [
                  {'slug': 'chest', 'name': 'Chest'},
                ],
              },
            ],
          });
        }),
      );
      final categories = await repo.categories();
      expect(categories.single.slug, 'chest');
      expect(categories.single.exercisesCount, 4);
      final exercises = await repo.exercises(category: 'chest');
      expect(queries.last['category'], 'chest');
      expect(exercises.single.metricType, 'weight_reps');
      expect(exercises.single.categorySlugs, ['chest']);
    });
  });

  group('builder validation', () {
    test('empty draft reports required name, day name and exercises', () {
      final issues = ProgramDraft().validate();
      expect(issues['name'], DraftIssue.required);
      expect(issues['days.0.name'], DraftIssue.required);
      expect(issues['days.0.exercises'], DraftIssue.noExercises);
    });

    test('targets are validated per metric type', () {
      DraftExercise ex(String metric, {String sets = '3'}) => DraftExercise(
        exerciseId: 1,
        name: 'x',
        metricType: metric,
        sets: sets,
      );
      final draft = ProgramDraft(
        name: 'Plan',
        days: [
          DraftDay(
            dayNumber: 1,
            name: 'Day A',
            exercises: [
              ex('weight_reps')
                ..repsMin = '10'
                ..repsMax = '5',
              ex('bodyweight_reps')
                ..repsMin = '5'
                ..repsMax = '8',
              ex('duration'),
              ex('distance_duration'),
              ex('weight_reps', sets: '99')
                ..repsMin = '5'
                ..repsMax = '8',
            ],
            cardio: [DraftCardio()],
          ),
        ],
      );
      final issues = draft.validate();
      expect(
        issues['days.0.exercises.0.target_reps_max'],
        DraftIssue.repsOrder,
      );
      expect(issues.containsKey('days.0.exercises.1.target_reps_min'), isFalse);
      expect(
        issues['days.0.exercises.2.target_duration_seconds'],
        DraftIssue.durationRange,
      );
      expect(
        issues['days.0.exercises.3.target_duration_seconds'],
        DraftIssue.needsTarget,
      );
      expect(issues['days.0.exercises.4.target_sets'], DraftIssue.setsRange);
      expect(
        issues['days.0.cardio_items.0.target_duration_seconds'],
        DraftIssue.needsTarget,
      );
    });

    test('weekdays must be distinct and new days take a free weekday', () {
      final vm = ProgramBuilderViewModel(
        repository: FakeProgramRepository(),
        draft: ProgramDraft(),
      );
      vm.addDay();
      expect(vm.draft.days.map((d) => d.dayNumber), [1, 2]);
      vm.setDayNumber(vm.draft.days.first, 2);
      expect(vm.draft.days.map((d) => d.dayNumber), [2, 2]);
      expect(
        vm.draft.validate()['days.1.day_number'],
        DraftIssue.dayNumberTaken,
      );
      expect(vm.draft.nextFreeDayNumber, 1);
    });

    test(
      'a valid draft saves; coach-blocked and 422 failures are classified',
      () async {
        final repo = FakeProgramRepository();
        final draft = ProgramDraft(
          name: 'Plan',
          days: [
            DraftDay(
              dayNumber: 1,
              name: 'Day A',
              exercises: [
                DraftExercise(
                  exerciseId: 1,
                  name: 'Bench',
                  repsMin: '8',
                  repsMax: '12',
                ),
              ],
            ),
          ],
        );
        final vm = ProgramBuilderViewModel(repository: repo, draft: draft);
        expect(await vm.save(), isNotNull);
        expect(repo.createCalls, 1);

        // A generic 403 shows the server message, not a subscription panel.
        repo.writeError = const ApiException.server(
          message: 'This action is unauthorized.',
          statusCode: 403,
        );
        expect(await vm.save(), isNull);
        expect(vm.failure!.message, 'This action is unauthorized.');

        repo.writeError = const ApiException.server(
          message: 'Subscription expired',
          statusCode: 403,
          code: 'subscription_expired',
        );
        expect(await vm.save(), isNull);
        expect(vm.failure!.subscriptionRequired, isTrue);

        repo.writeError = const ApiException.server(
          message: 'invalid',
          statusCode: 422,
          fieldErrors: {
            'days.0.exercises.0.target_sets': ['Bad sets.'],
            'program': ['Cannot change.'],
          },
        );
        expect(await vm.save(), isNull);
        expect(vm.serverError('days.0.exercises.0.target_sets'), 'Bad sets.');
        expect(vm.unattachedServerErrors, ['Cannot change.']);
      },
    );

    test('invalid drafts never reach the repository', () async {
      final repo = FakeProgramRepository();
      final vm = ProgramBuilderViewModel(
        repository: repo,
        draft: ProgramDraft(),
      );
      expect(await vm.save(), isNull);
      expect(repo.createCalls, 0);
      expect(vm.issues, isNotEmpty);
    });
  });

  group('session payloads per metric type', () {
    test('weight_reps sends reps and weight only', () {
      final set = buildSetPayload(
        exerciseId: 1,
        setNumber: 1,
        metricType: 'weight_reps',
        reps: 8,
        weightKg: 60,
        addedLoadKg: 5,
        durationSeconds: 30,
        distanceKm: 1,
      );
      expect(set.keys.toSet(), {
        'exercise_id',
        'set_number',
        'reps',
        'weight_kg',
        'is_completed',
      });
    });

    test(
      'bodyweight_reps sends reps and optional added load, never weight',
      () {
        final withLoad = buildSetPayload(
          exerciseId: 1,
          setNumber: 1,
          metricType: 'bodyweight_reps',
          reps: 10,
          weightKg: 20,
          addedLoadKg: 10,
        );
        expect(withLoad['added_load_kg'], 10);
        expect(withLoad.containsKey('weight_kg'), isFalse);
        final bare = buildSetPayload(
          exerciseId: 1,
          setNumber: 2,
          metricType: 'bodyweight_reps',
          reps: 10,
        );
        expect(bare.containsKey('added_load_kg'), isFalse);
      },
    );

    test('duration and distance_duration send time/distance only', () {
      final duration = buildSetPayload(
        exerciseId: 1,
        setNumber: 1,
        metricType: 'duration',
        reps: 5,
        durationSeconds: 60,
      );
      expect(duration['duration_seconds'], 60);
      expect(duration.containsKey('reps'), isFalse);
      final run = buildSetPayload(
        exerciseId: 1,
        setNumber: 1,
        metricType: 'distance_duration',
        durationSeconds: 1800,
        distanceKm: 5.2,
        weightKg: 3,
      );
      expect(run['distance_km'], 5.2);
      expect(run['duration_seconds'], 1800);
      expect(run.containsKey('weight_kg'), isFalse);
    });

    test('required fields per metric decide whether a row is logged', () {
      expect(isSetComplete('weight_reps', {'reps': 5}), isTrue);
      expect(isSetComplete('weight_reps', {'reps': 0}), isFalse);
      expect(isSetComplete('duration', {'duration_seconds': 30}), isTrue);
      expect(isSetComplete('duration', {'reps': 5}), isFalse);
      expect(
        isSetComplete('distance_duration', {'duration_seconds': 30}),
        isFalse,
      );
      expect(
        isSetComplete('distance_duration', {
          'duration_seconds': 30,
          'distance_km': 1.5,
        }),
        isTrue,
      );
    });

    test('session payload carries the schedule entry when given', () {
      final payload = buildSessionPayload(
        assignmentId: 7,
        startedAt: DateTime.utc(2026, 11, 1),
        scheduleEntryId: 42,
        sets: const [],
      );
      expect(payload['schedule_entry_id'], 42);
      expect(
        buildSessionPayload(
          assignmentId: 7,
          startedAt: DateTime.utc(2026, 11, 1),
          sets: const [],
        ).containsKey('schedule_entry_id'),
        isFalse,
      );
    });

    testWidgets('session form logs bodyweight and duration sets correctly', (
      tester,
    ) async {
      final train = FakeTrainRepository();
      final program = fakeProgram(
        exercises: [
          fakeProgramExercise(
            id: 1,
            name: 'Pull-up',
            metric: 'bodyweight_reps',
            sets: 1,
            repsMin: 6,
            repsMax: 10,
          ),
          fakeProgramExercise(
            id: 2,
            name: 'Plank',
            metric: 'duration',
            sets: 1,
            repsMin: null,
            repsMax: null,
            duration: 45,
          ),
        ],
      );
      await tester.pumpWidget(
        _harness(
          _controller(train: train),
          SessionLogScreen(
            assignment: program.assignment!,
            day: program.days.first,
            scheduleEntryId: 5,
          ),
        ),
      );
      await _settle(tester);
      // pull-up: added load + reps; plank: seconds only.
      expect(find.byType(TextField), findsNWidgets(4)); // 3 set fields + notes
      await tester.enterText(find.byType(TextField).at(0), '10');
      await tester.tap(find.text('Finish session'));
      await _settle(tester);

      final sets = train.lastCreatedSets!;
      expect(sets, hasLength(2));
      expect(sets[0]['added_load_kg'], 10);
      expect(sets[0]['reps'], 6);
      expect(sets[0].containsKey('weight_kg'), isFalse);
      expect(sets[1]['duration_seconds'], 45);
      expect(sets[1].containsKey('reps'), isFalse);
      expect(train.lastCreateScheduleEntryId, 5);
    });

    test('logged sets parse the metric fields', () {
      final set = SessionSet.fromJson({
        'id': 1,
        'exercise_id': 2,
        'set_number': 1,
        'metric_type': 'distance_duration',
        'duration_seconds': 1500,
        'distance_km': '5.00',
        'is_completed': true,
      });
      expect(set.effectiveMetricType, 'distance_duration');
      expect(set.distanceKm, 5);
      expect(set.durationSeconds, 1500);
    });
  });

  group('screens', () {
    testWidgets('programs screen separates coach and own programs', (
      tester,
    ) async {
      final repo = FakeProgramRepository(
        coach: [fakeProgram(id: 20, name: 'Coach Plan', ownerType: 'coach')],
        own: [fakeProgram(id: 10, name: 'My Plan')],
      );
      await tester.pumpWidget(
        _harness(_controller(programs: repo), const ProgramsScreen()),
      );
      await _settle(tester);

      expect(find.text('Assigned by your coach'), findsOneWidget);
      expect(find.text('My programs'), findsOneWidget);
      expect(find.text('Coach Plan'), findsOneWidget);
      expect(find.text('My Plan'), findsOneWidget);
      expect(find.text('Read-only'), findsOneWidget);
      expect(find.text('MOCK PREVIEW'), findsNothing);
    });

    testWidgets('coach programs are read-only, own programs are editable', (
      tester,
    ) async {
      final repo = FakeProgramRepository();
      final coach = fakeProgram(ownerType: 'coach');
      await tester.pumpWidget(
        _harness(
          _controller(programs: repo),
          ProgramDetailScreen(program: coach, repository: repo),
        ),
      );
      await _settle(tester);
      expect(find.byIcon(AppIcons.edit), findsNothing);
      expect(find.text('Deactivate'), findsNothing);
      expect(find.text('Start Workout'), findsOneWidget);

      await tester.pumpWidget(const SizedBox());
      await tester.pumpWidget(
        _harness(
          _controller(programs: repo),
          ProgramDetailScreen(program: fakeProgram(), repository: repo),
        ),
      );
      await _settle(tester);
      expect(find.byIcon(AppIcons.edit), findsOneWidget);
      expect(find.text('Deactivate'), findsOneWidget);
    });

    testWidgets(
      'builder shows the subscription panel on 403 subscription_expired',
      (tester) async {
        final repo = FakeProgramRepository()
          ..writeError = const ApiException.server(
            message: 'expired',
            statusCode: 403,
            code: 'subscription_expired',
          );
        await tester.pumpWidget(
          _harness(
            _controller(programs: repo),
            ProgramBuilderScreen(repository: repo, existing: fakeProgram()),
          ),
        );
        await _settle(tester);
        await tester.tap(find.text('Save program'));
        await _settle(tester);
        expect(find.byType(SubscriptionRequiredPanel), findsOneWidget);
      },
    );

    testWidgets('builder maps server 422 errors onto the field', (
      tester,
    ) async {
      final repo = FakeProgramRepository()
        ..writeError = const ApiException.server(
          message: 'invalid',
          statusCode: 422,
          fieldErrors: {
            'days.0.exercises.0.target_sets': ['Server says no sets.'],
          },
        );
      await tester.pumpWidget(
        _harness(
          _controller(programs: repo),
          ProgramBuilderScreen(repository: repo, existing: fakeProgram()),
        ),
      );
      await _settle(tester);
      await tester.tap(find.text('Save program'));
      await _settle(tester);
      expect(find.text('Server says no sets.'), findsOneWidget);
    });

    testWidgets('schedule renders every status with a label and can cancel', (
      tester,
    ) async {
      tester.view.physicalSize = const Size(800, 3000);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);
      final now = DateTime.now();
      ScheduleEntry entry(int id, ScheduleStatus status, String name) =>
          ScheduleEntry(
            id: id,
            date: DateTime.utc(now.year, now.month, id),
            status: status,
            assignmentId: 77,
            dayId: 1,
            dayNumber: 1,
            dayName: name,
          );
      final schedule = FakeScheduleRepository(
        entries: [
          entry(1, ScheduleStatus.scheduled, 'Push'),
          entry(2, ScheduleStatus.completed, 'Pull'),
          entry(3, ScheduleStatus.restDay, ''),
          entry(4, ScheduleStatus.missed, 'Legs'),
          entry(5, ScheduleStatus.canceled, 'Core'),
        ],
      );
      final programs = FakeProgramRepository(own: [fakeProgram()]);
      await tester.pumpWidget(
        _harness(
          _controller(schedule: schedule, programs: programs),
          const ScheduleScreen(),
        ),
      );
      await _settle(tester);

      for (final label in ['Scheduled', 'Completed', 'Missed', 'Canceled']) {
        expect(find.text(label), findsOneWidget, reason: label);
      }
      expect(find.text('Rest day'), findsWidgets);
      // Status is not color-only: each carries its own icon.
      expect(find.byIcon(AppIcons.calendarAvailable), findsOneWidget);
      expect(find.byIcon(AppIcons.checkCircleActive), findsOneWidget);
      expect(find.byIcon(AppIcons.mindfulness), findsOneWidget);
      expect(find.byIcon(AppIcons.calendarBusy), findsOneWidget);
      expect(find.byIcon(AppIcons.cancelCircle), findsOneWidget);
      // Only scheduled + rest-day entries can be canceled; scheduled can start.
      // A rest day is removed, not "canceled as a workout" (QA D17).
      expect(find.text('Cancel workout'), findsOneWidget);
      expect(find.text('Remove rest day'), findsOneWidget);
      expect(find.text('Start'), findsOneWidget);

      await tester.tap(find.text('Cancel workout').first);
      await _settle(tester);
      await tester.tap(find.widgetWithText(FilledButton, 'Cancel workout'));
      await _settle(tester);
      expect(schedule.canceledId, 1);
    });

    testWidgets('schedule cancel on an expired subscription shows the panel', (
      tester,
    ) async {
      tester.view.physicalSize = const Size(800, 2000);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);
      final now = DateTime.now();
      final schedule =
          FakeScheduleRepository(
              entries: [
                ScheduleEntry(
                  id: 1,
                  date: DateTime.utc(now.year, now.month, 1),
                  status: ScheduleStatus.scheduled,
                  dayName: 'Push',
                ),
              ],
            )
            ..writeError = const ApiException.server(
              message: 'expired',
              statusCode: 403,
              code: 'subscription_expired',
            );
      await tester.pumpWidget(
        _harness(_controller(schedule: schedule), const ScheduleScreen()),
      );
      await _settle(tester);
      await tester.tap(find.text('Cancel workout'));
      await _settle(tester);
      await tester.tap(find.widgetWithText(FilledButton, 'Cancel workout'));
      await _settle(tester);
      expect(find.byType(SubscriptionRequiredPanel), findsOneWidget);
    });

    testWidgets('schedule cancel on a missing feature shows the plans panel', (
      tester,
    ) async {
      tester.view.physicalSize = const Size(800, 2000);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);
      final now = DateTime.now();
      final schedule =
          FakeScheduleRepository(
              entries: [
                ScheduleEntry(
                  id: 1,
                  date: DateTime.utc(now.year, now.month, 1),
                  status: ScheduleStatus.scheduled,
                  dayName: 'Push',
                ),
              ],
            )
            ..writeError = const ApiException.server(
              message: 'no feature',
              statusCode: 403,
              code: 'subscription_feature_required',
              feature: 'workout',
            );
      await tester.pumpWidget(
        _harness(_controller(schedule: schedule), const ScheduleScreen()),
      );
      await _settle(tester);
      await tester.tap(find.text('Cancel workout'));
      await _settle(tester);
      await tester.tap(find.widgetWithText(FilledButton, 'Cancel workout'));
      await _settle(tester);
      expect(find.byType(SubscriptionFeatureRequiredPanel), findsOneWidget);
      expect(find.byType(SubscriptionRequiredPanel), findsNothing);
      expect(find.text('View plans'), findsOneWidget);
    });

    testWidgets('schedule statuses localize in Arabic under RTL', (
      tester,
    ) async {
      tester.view.physicalSize = const Size(800, 2000);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);
      final now = DateTime.now();
      final schedule = FakeScheduleRepository(
        entries: [
          ScheduleEntry(
            id: 1,
            date: DateTime.utc(now.year, now.month, 1),
            status: ScheduleStatus.missed,
            dayName: 'Push',
          ),
        ],
      );
      final controller = _controller(schedule: schedule);
      await tester.pumpWidget(
        _harness(
          controller,
          const ScheduleScreen(),
          strings: AppStrings.arabic,
          direction: TextDirection.rtl,
        ),
      );
      await _settle(tester);
      expect(find.text('فائت'), findsOneWidget);
      expect(tester.takeException(), isNull);
    });

    testWidgets('personal records show type, value, date and session', (
      tester,
    ) async {
      final records = FakePersonalRecordsRepository([
        PersonalRecord(
          id: 1,
          exerciseId: 5,
          exerciseName: 'Squat',
          type: PersonalRecordType.maxWeight,
          value: 140,
          reps: 3,
          sessionId: 12,
          achievedAt: DateTime.utc(2026, 10, 1),
        ),
        PersonalRecord(
          id: 2,
          exerciseId: 5,
          exerciseName: 'Squat',
          type: PersonalRecordType.estimated1rm,
          value: 150.5,
          reps: 3,
          sessionId: 12,
          achievedAt: DateTime.utc(2026, 10, 1),
        ),
      ]);
      await tester.pumpWidget(
        _harness(_controller(records: records), const PersonalRecordsScreen()),
      );
      await _settle(tester);
      expect(find.text('Squat'), findsOneWidget);
      expect(find.text('Max weight'), findsOneWidget);
      expect(find.text(withUnit('140', 'kg')), findsOneWidget);
      expect(find.text('Estimated 1RM'), findsOneWidget);
      expect(find.text(withUnit('150.5', 'kg')), findsOneWidget);
      expect(
        find.text('Calculated estimate, not a measured lift'),
        findsOneWidget,
      );
      expect(find.textContaining('Session #12'), findsWidgets);
    });

    testWidgets('personal records empty state', (tester) async {
      await tester.pumpWidget(
        _harness(_controller(), const PersonalRecordsScreen()),
      );
      await _settle(tester);
      expect(find.text('No records yet'), findsOneWidget);
    });
  });
}
