import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:mobile/core/app_controller.dart';
import 'package:mobile/core/token_store.dart';
import 'package:mobile/core/api_client.dart';

void main() {
  test(
    'every request method sends Accept-Language and follows switches',
    () async {
      final seen = <String, String?>{};
      final controller = AppController(
        tokenStore: MemoryTokenStore(),
        httpClient: MockClient((request) async {
          seen[request.method] = request.headers['Accept-Language'];
          return http.Response('{}', 200);
        }),
      );
      final api = controller.api;

      // Default language is Arabic.
      await api.get('x');
      await api.post('x');
      await api.patch('x');
      await api.delete('x');
      expect(seen, {'GET': 'ar', 'POST': 'ar', 'PATCH': 'ar', 'DELETE': 'ar'});

      controller.setLocale(const Locale('en'));
      await api.get('x');
      await api.post('x');
      expect(seen['GET'], 'en');
      expect(seen['POST'], 'en');

      controller.setLocale(const Locale('ar'));
      await api.get('x');
      expect(seen['GET'], 'ar');
    },
  );

  test('a bare ApiClient sends no Accept-Language', () async {
    String? header = 'unset';
    final api = ApiClient(
      client: MockClient((request) async {
        header = request.headers['Accept-Language'];
        return http.Response('{}', 200);
      }),
    );
    await api.get('x');
    expect(header, isNull);
  });
}
