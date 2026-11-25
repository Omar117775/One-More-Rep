import 'package:flutter/material.dart';
import 'package:mobile/core/app_controller.dart';
import 'package:mobile/core/app_scope.dart';
import 'package:mobile/core/token_store.dart';
import 'package:mobile/data/models/assignment.dart';
import 'package:mobile/data/models/workout_session.dart';
import 'package:mobile/design/app_theme.dart';
import 'package:mobile/features/coach/coach_models.dart';
import 'package:mobile/features/coach/coach_repository.dart';
import 'package:mobile/features/programs/workout_program.dart';
import 'package:mobile/features/records/personal_record.dart';
import 'package:mobile/features/train/workout_path.dart';
import 'package:mobile/localization/app_strings.dart';

import 'fake_auth_repository.dart';
import 'fake_program_repository.dart';
import 'fakes.dart';

/// Coach directory for Workout tab tests.
class FakeWorkoutCoaches implements CoachRepository {
  FakeWorkoutCoaches([this.items = const []]);

  final List<CoachRelationship> items;

  @override
  Future<List<CoachRelationship>> relationships() async => items;

  @override
  Future<CoachInfo> coach(Object? id) async => CoachInfo(id: id);

  @override
  Future<CoachWorkspace> workspace(Object? coachId) async =>
      throw UnimplementedError();
}

CoachRelationship activeCoach({Object? id = 5, String name = 'Coach Sam'}) =>
    CoachRelationship(
      id: 1,
      coachId: id,
      status: RelationshipStatus.active,
      coachDisplayName: name,
    );

WorkoutProgram coachPlan({
  Object? id = 20,
  String name = 'Coach Push Plan',
  Object? coachId = 5,
  Object? assignmentId = 201,
}) => fakeProgram(
  id: id,
  name: name,
  ownerType: 'coach',
  coachId: coachId,
  assignmentId: assignmentId,
);

WorkoutProgram personalPlan({
  Object? id = 10,
  String name = 'My Home Plan',
  Object? assignmentId = 77,
}) => fakeProgram(id: id, name: name, assignmentId: assignmentId);

WorkoutSessionModel sessionFor(
  Object? assignmentId, {
  Object? id,
  String startedAt = '2026-05-20T18:30:00Z',
}) => WorkoutSessionModel(
  id: id ?? 'session-$assignmentId',
  workoutAssignmentId: assignmentId,
  startedAt: DateTime.parse(startedAt),
  completedAt: DateTime.parse(startedAt).add(const Duration(hours: 1)),
  sets: const [],
);

class WorkoutHarness {
  WorkoutHarness(this.controller, this.train, this.programs);

  final AppController controller;
  final FakeTrainRepository train;
  final FakeProgramRepository programs;
}

/// Controller wired with fakes. Assignments handed to the train repository
/// mirror what the backend returns: coach assignments plus the self
/// assignment of each own program.
WorkoutHarness workoutHarness({
  List<WorkoutProgram> coach = const [],
  List<WorkoutProgram> own = const [],
  List<WorkoutSessionModel> sessions = const [],
  List<CoachRelationship> relationships = const [],
  List<PersonalRecord> records = const [],
  WorkoutPath? storedPath,
  bool arabic = false,
}) {
  final train = FakeTrainRepository(
    assignmentsToReturn: <Assignment>[
      for (final p in [...coach, ...own])
        if (p.assignment != null) p.assignment!,
    ],
    sessionsToReturn: sessions,
  );
  final programs = FakeProgramRepository(coach: coach, own: own);
  final controller = AppController(
    initialLanguageCode: 'en',
    tokenStore: MemoryTokenStore(),
    auth: FakeAuthRepository(),
    train: train,
    analytics: FakeAnalyticsRepository(),
    cardio: FakeCardioRepository(),
    progress: FakeProgressRepository(),
    programs: programs,
    coaches: FakeWorkoutCoaches(relationships),
    schedule: FakeScheduleRepository(),
    personalRecords: FakePersonalRecordsRepository(records),
    workoutPathStore: MemoryWorkoutPathStore(storedPath),
  );
  controller.api.authToken = 'test-token';
  controller.user = testUser();
  if (arabic) controller.setLocale(const Locale('ar'));
  return WorkoutHarness(controller, train, programs);
}

Widget workoutHost(AppController controller, Widget child) => AppScope(
  controller: controller,
  child: ListenableBuilder(
    listenable: controller,
    builder: (context, _) => MaterialApp(
      theme: buildAppTheme(),
      locale: controller.locale,
      home: Directionality(
        textDirection: controller.isArabic
            ? TextDirection.rtl
            : TextDirection.ltr,
        child: AppStringsScope(strings: controller.strings, child: child),
      ),
    ),
  ),
);
