import '../../core/api_client.dart';
import 'achievement.dart';

/// `GET /trainee/achievements` (read-only; awards are computed server-side).
abstract class AchievementsRepository {
  Future<AchievementOverview> overview();
}

class ApiAchievementsRepository implements AchievementsRepository {
  ApiAchievementsRepository(this._client);

  final ApiClient _client;

  @override
  Future<AchievementOverview> overview() async {
    final body = await _client.get('/trainee/achievements');
    final data = body is Map && body['data'] is Map ? body['data'] : body;
    return AchievementOverview.fromJson(
      data is Map<String, dynamic> ? data : const {},
    );
  }
}
