import 'package:mobile/core/api_client.dart';
import 'package:mobile/core/parsing.dart';
import 'package:mobile/data/models/analytics_summary.dart';

/// Abstraction over aggregate analytics (/trainee/analytics).
abstract class AnalyticsRepository {
  /// Omit [from]/[to] to get the server's default window: the last 30 days
  /// ending on the trainee's local "today" in their profile timezone.
  Future<AnalyticsSummary> fetch({DateTime? from, DateTime? to});
}

class ApiAnalyticsRepository implements AnalyticsRepository {
  ApiAnalyticsRepository(this._client);

  final ApiClient _client;

  @override
  Future<AnalyticsSummary> fetch({DateTime? from, DateTime? to}) async {
    final fromText = formatDateYdm(from);
    final toText = formatDateYdm(to);
    final body = await _client.get(
      '/trainee/analytics',
      query: {'from': ?fromText, 'to': ?toText},
    );
    final data = body is Map && body.containsKey('data') ? body['data'] : body;
    return AnalyticsSummary.fromJson(data);
  }
}
