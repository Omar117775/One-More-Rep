/// Workout program domain types backed by the real API:
/// `GET /trainee/programs` (own programs) joined with `GET /trainee/assignments`
/// (coach-assigned programs and the self-assignment of each own program).
library;

import '../../data/models/assignment.dart';

/// A program the trainee can see, with the assignment used to start sessions.
class WorkoutProgram {
  const WorkoutProgram({required this.summary, this.assignment});

  final ProgramSummary summary;

  /// Assignment tying the program to this trainee. Own programs get a self
  /// assignment from the backend; null when none could be resolved (the UI
  /// then simply does not offer "start session").
  final Assignment? assignment;

  Object? get id => summary.id;
  String get name => summary.name;
  String get description => summary.description;
  bool get isActive => summary.isActive;
  bool get isOwn => summary.isOwn;
  bool get isAi => summary.isAi;
  List<ProgramDay> get days => summary.days;
  int get totalExercises => summary.totalExercises;

  bool get canStartSession => assignment?.isActive == true && isActive;
}

/// Programs split by owner for the programs screen.
class ProgramCatalog {
  const ProgramCatalog({
    this.coachPrograms = const [],
    this.ownPrograms = const [],
  });

  final List<WorkoutProgram> coachPrograms;
  final List<WorkoutProgram> ownPrograms;

  /// Coach-assigned programs grouped by owning coach, in first-seen order.
  /// Programs without a coach id share one group (null id).
  List<CoachProgramGroup> get coachGroups {
    final groups = <String, List<WorkoutProgram>>{};
    final ids = <String, Object?>{};
    for (final program in coachPrograms) {
      final id = program.summary.coachId;
      final key = '$id';
      ids[key] = id;
      (groups[key] ??= []).add(program);
    }
    return [
      for (final entry in groups.entries)
        CoachProgramGroup(coachId: ids[entry.key], programs: entry.value),
    ];
  }

  bool get isEmpty => coachPrograms.isEmpty && ownPrograms.isEmpty;

  List<WorkoutProgram> get all => [...coachPrograms, ...ownPrograms];
}

/// Programs assigned by one coach.
class CoachProgramGroup {
  const CoachProgramGroup({required this.coachId, required this.programs});

  final Object? coachId;
  final List<WorkoutProgram> programs;
}
