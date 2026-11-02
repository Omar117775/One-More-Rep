import 'package:mobile/data/models/assignment.dart';
import 'package:mobile/features/programs/program_draft.dart';
import 'package:mobile/features/programs/program_repository.dart';
import 'package:mobile/features/programs/workout_program.dart';
import 'package:mobile/features/records/personal_record.dart';
import 'package:mobile/features/records/personal_records_repository.dart';
import 'package:mobile/features/schedule/schedule_entry.dart';
import 'package:mobile/features/schedule/schedule_repository.dart';

ProgramExercise fakeProgramExercise({
  Object? id = 1,
  String name = 'Bench Press',
  String metric = 'weight_reps',
  int sets = 3,
  int? repsMin = 8,
  int? repsMax = 12,
  double? weight,
  int? duration,
  double? distance,
}) => ProgramExercise(
  id: id,
  exerciseId: id,
  targetSets: sets,
  targetRepsMin: repsMin,
  targetRepsMax: repsMax,
  targetWeightKg: weight,
  targetDurationSeconds: duration,
  targetDistanceKm: distance,
  exercise: ExerciseInfo(id: id, name: name, metricType: metric),
);

WorkoutProgram fakeProgram({
  Object? id = 10,
  String name = 'My Plan',
  String ownerType = 'trainee',
  bool active = true,
  Object? assignmentId = 77,
  List<ProgramExercise>? exercises,
}) {
  final summary = ProgramSummary(
    id: id,
    name: name,
    description: 'desc',
    isActive: active,
    ownerType: ownerType,
    days: [
      ProgramDay(
        id: 1,
        dayNumber: 1,
        name: 'Push',
        exercises: exercises ?? [fakeProgramExercise()],
      ),
    ],
  );
  return WorkoutProgram(
    summary: summary,
    assignment: assignmentId == null
        ? null
        : Assignment(
            id: assignmentId,
            workoutProgramId: id,
            status: 'active',
            program: summary,
          ),
  );
}

/// In-memory [ProgramRepository] for widget/view-model tests.
class FakeProgramRepository implements ProgramRepository {
  FakeProgramRepository({
    List<WorkoutProgram> coach = const [],
    List<WorkoutProgram> own = const [],
  }) : catalog = ProgramCatalog(coachPrograms: coach, ownPrograms: own);

  ProgramCatalog catalog;
  Object? writeError;
  int createCalls = 0;
  ProgramDraft? lastDraft;

  @override
  Future<ProgramCatalog> programs() async => catalog;

  @override
  Future<WorkoutProgram> create(ProgramDraft draft) async {
    createCalls++;
    lastDraft = draft;
    if (writeError != null) throw writeError!;
    return fakeProgram(name: draft.name);
  }

  @override
  Future<WorkoutProgram> update(Object? id, ProgramDraft draft) async {
    lastDraft = draft;
    if (writeError != null) throw writeError!;
    return fakeProgram(id: id, name: draft.name);
  }

  @override
  Future<WorkoutProgram> setActive(Object? id, {required bool active}) async {
    if (writeError != null) throw writeError!;
    return fakeProgram(id: id, active: active);
  }

  @override
  Future<WorkoutProgram> deactivate(Object? id) async {
    if (writeError != null) throw writeError!;
    return fakeProgram(id: id, active: false);
  }
}

class FakeScheduleRepository implements ScheduleRepository {
  FakeScheduleRepository({this.entries = const []});

  List<ScheduleEntry> entries;
  Object? writeError;
  Object? canceledId;
  int generateCalls = 0;

  @override
  Future<List<ScheduleEntry>> range({
    required DateTime from,
    required DateTime to,
  }) async => entries;

  @override
  Future<ScheduleGenerateResult> generate({
    required Object? assignmentId,
    required DateTime from,
    required DateTime to,
  }) async {
    generateCalls++;
    if (writeError != null) throw writeError!;
    return const ScheduleGenerateResult(created: 3);
  }

  @override
  Future<ScheduleEntry> cancel(Object? entryId) async {
    if (writeError != null) throw writeError!;
    canceledId = entryId;
    return entries.firstWhere((e) => e.id == entryId);
  }
}

class FakePersonalRecordsRepository implements PersonalRecordsRepository {
  FakePersonalRecordsRepository(this.items);

  List<PersonalRecord> items;

  @override
  Future<List<PersonalRecord>> records() async => items;
}
