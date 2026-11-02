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

  bool get isEmpty => coachPrograms.isEmpty && ownPrograms.isEmpty;

  List<WorkoutProgram> get all => [...coachPrograms, ...ownPrograms];
}
