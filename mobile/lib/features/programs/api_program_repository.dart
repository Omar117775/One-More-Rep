import '../../core/api_client.dart';
import '../../core/parsing.dart';
import '../../data/models/assignment.dart';
import '../../data/repositories/pagination_helper.dart';
import 'program_draft.dart';
import 'program_repository.dart';
import 'workout_program.dart';

/// Backend-backed programs (`/trainee/programs`, `/trainee/assignments`).
class ApiProgramRepository implements ProgramRepository {
  ApiProgramRepository(this._client);

  final ApiClient _client;

  @override
  Future<ProgramCatalog> programs() async {
    final results = await Future.wait<List<dynamic>>([
      fetchAllPageEntries(_client, '/trainee/programs'),
      fetchAllPageEntries(_client, '/trainee/assignments'),
    ]);
    return buildProgramCatalog(ownRaw: results[0], assignmentsRaw: results[1]);
  }

  @override
  Future<WorkoutProgram> create(ProgramDraft draft) async {
    final body = await _client.post('/trainee/programs', body: draft.toJson());
    return _program(body);
  }

  @override
  Future<WorkoutProgram> update(Object? id, ProgramDraft draft) async {
    final body = await _client.patch(
      '/trainee/programs/$id',
      body: draft.toJson(),
    );
    return _program(body);
  }

  @override
  Future<WorkoutProgram> setActive(Object? id, {required bool active}) async {
    final body = await _client.patch(
      '/trainee/programs/$id',
      body: {'is_active': active},
    );
    return _program(body);
  }

  @override
  Future<WorkoutProgram> deactivate(Object? id) async {
    final body = await _client.delete('/trainee/programs/$id');
    return _program(body);
  }

  WorkoutProgram _program(dynamic body) {
    final data = body is Map && body.containsKey('data') ? body['data'] : body;
    return WorkoutProgram(summary: ProgramSummary.fromJson(data));
  }
}

/// Pure join of the two list payloads (unit-tested).
///
/// - Own programs come from `/trainee/programs`; each gets the trainee's
///   active (else latest) assignment of that program as its session anchor.
/// - Coach programs come from assignments whose program owner is `coach`.
ProgramCatalog buildProgramCatalog({
  required List<dynamic> ownRaw,
  required List<dynamic> assignmentsRaw,
}) {
  final assignments = mapList(assignmentsRaw, Assignment.fromJson);
  final byProgram = <String, Assignment>{};
  for (final assignment in assignments) {
    final key = '${assignment.workoutProgramId}';
    final current = byProgram[key];
    if (current == null || (!current.isActive && assignment.isActive)) {
      byProgram[key] = assignment;
    }
  }

  final own = [
    for (final summary in mapList(ownRaw, ProgramSummary.fromJson))
      WorkoutProgram(summary: summary, assignment: byProgram['${summary.id}']),
  ];
  final coach = [
    for (final assignment in assignments)
      if (!assignment.program.isOwn)
        WorkoutProgram(summary: assignment.program, assignment: assignment),
  ];
  return ProgramCatalog(coachPrograms: coach, ownPrograms: own);
}
