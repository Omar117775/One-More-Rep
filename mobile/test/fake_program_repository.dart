import 'package:mobile/data/models/assignment.dart';
import 'package:mobile/features/programs/custom_exercise_repository.dart';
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
  bool retired = false,
  bool custom = false,
  String notes = '',
}) => ProgramExercise(
  id: id,
  exerciseId: id,
  targetSets: sets,
  targetRepsMin: repsMin,
  targetRepsMax: repsMax,
  targetWeightKg: weight,
  targetDurationSeconds: duration,
  targetDistanceKm: distance,
  notes: notes,
  exercise: ExerciseInfo(
    id: id,
    name: name,
    metricType: metric,
    isCustom: custom,
    isRetired: retired,
  ),
);

WorkoutProgram fakeProgram({
  Object? id = 10,
  String name = 'My Plan',
  String ownerType = 'trainee',
  Object? coachId,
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
    coachId: coachId,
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

/// In-memory [CustomExerciseRepository]. [outcomes] maps an exercise id to the
/// outcome DELETE reports (default: deleted).
class FakeCustomExerciseRepository implements CustomExerciseRepository {
  FakeCustomExerciseRepository(this.items);

  List<CustomExercise> items;
  final Map<Object?, CustomExerciseOutcome> outcomes = {};
  Object? writeError;
  Map<String, Object?>? lastBody;
  int _next = 100;

  @override
  Future<List<CustomExercise>> list() async => items;

  @override
  Future<CustomExercise> create({
    required String name,
    String? metricType,
    String? equipment,
    String? notes,
  }) async {
    if (writeError != null) throw writeError!;
    lastBody = {
      'name': name,
      'metric_type': metricType,
      'equipment': equipment,
      'notes': notes,
    };
    return CustomExercise(
      id: _next++,
      name: name,
      metricType: metricType ?? 'weight_reps',
      equipment: equipment ?? '',
      notes: notes ?? '',
    );
  }

  @override
  Future<CustomExercise> update(
    Object? id, {
    required String name,
    String? metricType,
    String? equipment,
    String? notes,
  }) async {
    if (writeError != null) throw writeError!;
    lastBody = {
      'name': name,
      'metric_type': metricType,
      'equipment': equipment,
      'notes': notes,
    };
    return CustomExercise(
      id: id,
      name: name,
      metricType: metricType ?? 'weight_reps',
      equipment: equipment ?? '',
      notes: notes ?? '',
    );
  }

  @override
  Future<CustomExerciseOutcome> delete(Object? id) async {
    if (writeError != null) throw writeError!;
    return outcomes[id] ?? CustomExerciseOutcome.deleted;
  }
}
