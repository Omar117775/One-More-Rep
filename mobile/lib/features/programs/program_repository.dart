import 'program_draft.dart';
import 'workout_program.dart';

/// Source of truth for workout programs. [ApiProgramRepository] is the only
/// production implementation; tests supply fakes.
abstract class ProgramRepository {
  /// Coach-assigned and own programs.
  Future<ProgramCatalog> programs();

  /// POST /trainee/programs. The backend decides whether the trainee may
  /// create one (no active coach, active-program cap, subscription).
  Future<WorkoutProgram> create(ProgramDraft draft);

  /// PATCH /trainee/programs/{id}.
  Future<WorkoutProgram> update(Object? id, ProgramDraft draft);

  /// PATCH /trainee/programs/{id} with only `is_active` (re-activation).
  Future<WorkoutProgram> setActive(Object? id, {required bool active});

  /// DELETE /trainee/programs/{id}. The backend deactivates (history kept).
  Future<WorkoutProgram> deactivate(Object? id);
}
