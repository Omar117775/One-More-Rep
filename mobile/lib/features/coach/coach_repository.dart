import '../../core/api_client.dart';
import '../../core/parsing.dart';
import '../../data/repositories/pagination_helper.dart';
import 'coach_models.dart';

/// Trainee-visible coach data. Coaches are assigned by the administrator;
/// there is no request flow, so this repository is read-only.
abstract class CoachRepository {
  /// `GET /trainee/relationships` (all statuses, newest first).
  Future<List<CoachRelationship>> relationships();

  /// `GET /coaches/{id}` (directory entry; 404 if not publicly listed).
  Future<CoachInfo> coach(Object? id);

  /// `GET /trainee/coaches/{id}/workspace` (404 without an active
  /// relationship with that coach).
  Future<CoachWorkspace> workspace(Object? coachId);
}

class ApiCoachRepository implements CoachRepository {
  ApiCoachRepository(this._client);

  final ApiClient _client;

  @override
  Future<List<CoachRelationship>> relationships() async => mapList(
    await fetchAllPageEntries(_client, '/trainee/relationships'),
    CoachRelationship.fromJson,
  );

  @override
  Future<CoachInfo> coach(Object? id) async =>
      CoachInfo.fromJson(await _client.get('/coaches/$id'));

  @override
  Future<CoachWorkspace> workspace(Object? coachId) async =>
      CoachWorkspace.fromJson(
        await _client.get('/trainee/coaches/$coachId/workspace'),
      );
}
