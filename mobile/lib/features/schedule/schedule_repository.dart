import '../../core/api_client.dart';
import '../../core/parsing.dart';
import 'schedule_entry.dart';

/// Trainee schedule API (`/trainee/schedule*`).
abstract class ScheduleRepository {
  /// Entries between [from] and [to] inclusive (calendar dates, at most
  /// [scheduleMaxRangeDays] apart).
  Future<List<ScheduleEntry>> range({
    required DateTime from,
    required DateTime to,
  });

  Future<ScheduleGenerateResult> generate({
    required Object? assignmentId,
    required DateTime from,
    required DateTime to,
  });

  Future<ScheduleEntry> cancel(Object? entryId);
}

class ApiScheduleRepository implements ScheduleRepository {
  ApiScheduleRepository(this._client);

  final ApiClient _client;

  @override
  Future<List<ScheduleEntry>> range({
    required DateTime from,
    required DateTime to,
  }) async {
    final body = await _client.get(
      '/trainee/schedule',
      query: {'from': formatDateYdm(from)!, 'to': formatDateYdm(to)!},
    );
    final entries = body is Map && body['data'] is List
        ? body['data'] as List
        : body is List
        ? body
        : const [];
    return mapList(entries, ScheduleEntry.fromJson);
  }

  @override
  Future<ScheduleGenerateResult> generate({
    required Object? assignmentId,
    required DateTime from,
    required DateTime to,
  }) async {
    final body = await _client.post(
      '/trainee/schedule/generate',
      body: {
        'assignment_id': assignmentId,
        'from': formatDateYdm(from),
        'to': formatDateYdm(to),
      },
    );
    return ScheduleGenerateResult.fromJson(body);
  }

  @override
  Future<ScheduleEntry> cancel(Object? entryId) async {
    final body = await _client.post('/trainee/schedule/$entryId/cancel');
    final data = body is Map && body.containsKey('data') ? body['data'] : body;
    return ScheduleEntry.fromJson(data);
  }
}
