import '../../core/api_client.dart';
import '../../data/contract/activation_progress_contract.dart';

/// Read-only performance progress of the signed-in trainee (owner decision J).
abstract class PerformanceRepository {
  /// Keyset pagination: pass the previous page's `nextCursor`.
  Future<PerformanceHistoryPage> history(
    Object exerciseId, {
    String? cursor,
    int perPage = 30,
  });

  Future<ExercisePerformance> progress(Object exerciseId, {int sessions = 10});

  /// [period] is `week`, `month` or `90d`.
  Future<PerformanceSummary> summary({String period = 'week'});
}

class ApiPerformanceRepository implements PerformanceRepository {
  ApiPerformanceRepository(this._client);

  final ApiClient _client;

  @override
  Future<PerformanceHistoryPage> history(
    Object exerciseId, {
    String? cursor,
    int perPage = 30,
  }) async => parsePerformanceHistory(
    await _client.get(
      '/trainee/performance/exercises/$exerciseId/history',
      query: {
        'per_page': '$perPage',
        if (cursor != null && cursor.isNotEmpty) 'cursor': cursor,
      },
    ),
  );

  @override
  Future<ExercisePerformance> progress(
    Object exerciseId, {
    int sessions = 10,
  }) async => parseExercisePerformance(
    await _client.get(
      '/trainee/performance/exercises/$exerciseId/progress',
      query: {'sessions': '$sessions'},
    ),
  );

  @override
  Future<PerformanceSummary> summary({String period = 'week'}) async =>
      parsePerformanceSummary(
        await _client.get(
          '/trainee/performance/summary',
          query: {'period': period},
        ),
        period,
      );
}
