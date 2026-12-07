import 'package:mobile/core/api_client.dart';
import 'package:mobile/core/parsing.dart';
import 'package:mobile/data/models/assignment.dart';
import 'package:mobile/data/models/last_performance.dart';
import 'package:mobile/data/models/workout_session.dart';
import 'package:mobile/data/repositories/pagination_helper.dart';

/// Abstraction over assignments + workout sessions.
abstract class TrainRepository {
  Future<List<Assignment>> assignments();

  Future<List<WorkoutSessionModel>> sessions();

  Future<WorkoutSessionModel> createSession({
    required Object? assignmentId,
    required DateTime startedAt,
    DateTime? completedAt,
    String? notes,
    Object? scheduleEntryId,
    String? clientSessionId,
    required List<Map<String, dynamic>> sets,
  });

  Future<WorkoutSessionModel> updateSession(
    Object? sessionId, {
    DateTime? startedAt,
    DateTime? completedAt,
    String? notes,
    String? reason,
    List<Map<String, dynamic>>? sets,
  });

  Future<bool> deleteSession(Object? sessionId);

  /// Last completed performance per exercise (never-completed ones omitted).
  Future<List<LastPerformance>> lastPerformance(List<Object?> exerciseIds);
}

class ApiTrainRepository implements TrainRepository {
  ApiTrainRepository(this._client);

  final ApiClient _client;

  @override
  Future<List<Assignment>> assignments() =>
      fetchAssignmentPages(_client, '/trainee/assignments');

  @override
  Future<List<WorkoutSessionModel>> sessions() async {
    final all = <WorkoutSessionModel>[];
    var page = 1;
    while (true) {
      final body = await _client.get(
        '/trainee/sessions',
        query: {'per_page': '50', 'page': '$page'},
      );
      final entries = body is List
          ? body
          : body is Map && body['data'] is List
          ? body['data'] as List
          : [];
      all.addAll(mapList(entries, WorkoutSessionModel.fromJson));
      final lastPage = _lastPage(body);
      if (lastPage == null || page >= lastPage || page >= 10) break;
      page++;
    }
    return all;
  }

  int? _lastPage(dynamic body) {
    if (body is! Map) return null;
    final meta = body['meta'] is Map ? body['meta'] as Map : null;
    final raw = meta?['last_page'];
    return raw is num
        ? raw.toInt()
        : raw is String
        ? int.tryParse(raw)
        : null;
  }

  @override
  Future<WorkoutSessionModel> createSession({
    required Object? assignmentId,
    required DateTime startedAt,
    DateTime? completedAt,
    String? notes,
    Object? scheduleEntryId,
    String? clientSessionId,
    required List<Map<String, dynamic>> sets,
  }) async {
    final payload = buildSessionPayload(
      clientSessionId: clientSessionId,
      assignmentId: assignmentId,
      startedAt: startedAt,
      completedAt: completedAt,
      notes: notes,
      scheduleEntryId: scheduleEntryId,
      sets: sets,
    );
    final body = await _client.post('/trainee/sessions', body: payload);
    return WorkoutSessionModel.fromJson(_dataOf(body));
  }

  @override
  Future<WorkoutSessionModel> updateSession(
    Object? sessionId, {
    DateTime? startedAt,
    DateTime? completedAt,
    String? notes,
    String? reason,
    List<Map<String, dynamic>>? sets,
  }) async {
    final payload = <String, dynamic>{
      if (startedAt != null) 'started_at': formatApiInstant(startedAt),
      if (completedAt != null) 'completed_at': formatApiInstant(completedAt),
      'notes': ?notes,
      if (reason != null && reason.trim().isNotEmpty) 'reason': reason.trim(),
      'sets': ?sets,
    };
    final body = await _client.patch(
      '/trainee/sessions/$sessionId',
      body: payload,
    );
    return WorkoutSessionModel.fromJson(_dataOf(body));
  }

  @override
  Future<bool> deleteSession(Object? sessionId) async {
    await _client.delete('/trainee/sessions/$sessionId');
    return true;
  }

  @override
  Future<List<LastPerformance>> lastPerformance(
    List<Object?> exerciseIds,
  ) async {
    final ids = exerciseIds.where((id) => id != null).take(50).toList();
    if (ids.isEmpty) return const [];
    final body = await _client.get(
      '/trainee/performance/last',
      query: {
        for (var i = 0; i < ids.length; i++) 'exercise_ids[$i]': '${ids[i]}',
      },
    );
    final data = body is Map ? body['data'] : body;
    return mapList(data, LastPerformance.fromJson);
  }

  dynamic _dataOf(dynamic body) =>
      body is Map && body.containsKey('data') ? body['data'] : body;
}
