import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:mobile/core/api_client.dart';
import 'package:mobile/data/repositories/analytics_repository.dart';
import 'package:mobile/features/home/home_view_model.dart';

import 'fakes.dart';

/// Device QA 2026-11-22 (release APK on staging, emulator in
/// America/Los_Angeles at 18:56 local = 02:56 UTC the next day): the home
/// dashboard sent the UTC date as `to`, the server validates `to` against the
/// trainee's LOCAL today, so every evening west of UTC the home screen showed
/// "the to field must be a date before or equal to (local today)".
void main() {
  test('home asks for the server default window (no client dates)', () async {
    final analytics = FakeAnalyticsRepository();
    final vm = HomeViewModel(
      train: FakeTrainRepository(),
      analytics: analytics,
      // 18:56 local on Nov 22; in UTC this instant is already Nov 23.
      nowProvider: () => DateTime(2026, 11, 22, 18, 56),
    );

    await vm.load();

    expect(analytics.calls, 1);
    expect(analytics.lastFrom, isNull);
    expect(analytics.lastTo, isNull);
    expect(vm.errorMessage, isNull);
  });

  test('the API repository omits from/to unless they are given', () async {
    final queries = <Map<String, String>>[];
    final client = ApiClient(
      baseUrl: 'https://api.example.test/api/v1',
      client: MockClient((request) async {
        queries.add(request.url.queryParameters);
        return http.Response(
          '{"data":{"from":"2026-10-24","to":"2026-11-22"}}',
          200,
        );
      }),
    );
    final repository = ApiAnalyticsRepository(client);

    await repository.fetch();
    await repository.fetch(
      from: DateTime(2026, 10, 1),
      to: DateTime(2026, 10, 31),
    );

    expect(
      queries[0],
      isEmpty,
      reason: 'server picks the trainee-local window',
    );
    expect(queries[1], {'from': '2026-10-01', 'to': '2026-10-31'});
  });
}
