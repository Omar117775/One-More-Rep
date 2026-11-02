import 'dart:async';
import 'dart:convert';

import 'package:http/http.dart' as http;

import 'api_exception.dart';
import 'app_config.dart';

/// Thin JSON REST client over [http.Client] with bearer-token auth,
/// request timeouts and typed [ApiException] parsing.
class ApiClient {
  ApiClient({http.Client? client, String? baseUrl})
    : _http = client ?? http.Client(),
      baseUrl = (baseUrl ?? defaultApiBaseUrl).trim();

  final http.Client _http;
  String baseUrl;

  /// In-memory bearer token; set after sign-in, cleared at sign-out.
  String? authToken;

  Duration timeout = const Duration(seconds: 15);

  /// Invoked when an authenticated request is rejected with HTTP 401
  /// (expired/revoked token). The owner clears the session.
  void Function()? onUnauthorized;

  Uri _uri(String path, Map<String, String>? query) {
    final normalizedPath = path.startsWith('/') ? path.substring(1) : path;
    return Uri.parse(
      '$baseUrl/$normalizedPath',
    ).replace(queryParameters: (query == null || query.isEmpty) ? null : query);
  }

  bool get hasToken => authToken?.trim().isNotEmpty == true;

  Future<dynamic> get(String path, {Map<String, String>? query}) =>
      _execute(() => _http.get(_uri(path, query), headers: _headers()));

  Future<dynamic> post(String path, {Object? body}) => _execute(
    () => _http.post(
      _uri(path, null),
      headers: _headers(withJson: true),
      body: jsonEncode(body ?? {}),
    ),
  );

  Future<dynamic> patch(String path, {Object? body}) => _execute(
    () => _http.patch(
      _uri(path, null),
      headers: _headers(withJson: true),
      body: jsonEncode(body ?? {}),
    ),
  );

  Future<dynamic> delete(String path) =>
      _execute(() => _http.delete(_uri(path, null), headers: _headers()));

  Map<String, String> _headers({bool withJson = false}) {
    final headers = {'Accept': 'application/json'};
    if (hasToken) headers['Authorization'] = 'Bearer $authToken';
    if (withJson) headers['Content-Type'] = 'application/json';
    return headers;
  }

  Future<dynamic> _execute(Future<http.Response> Function() send) async {
    // Token this request is sent with; a late 401 must not end a newer session.
    final sentToken = hasToken ? authToken : null;
    http.Response response;
    try {
      response = await send().timeout(timeout);
    } on TimeoutException {
      throw ApiException.network('Request timed out. Check the API base URL.');
    } catch (e) {
      throw ApiException.network(
        'Could not reach the API. Check the API base URL and network.',
      );
    }

    dynamic decoded;
    if (response.body.isNotEmpty) {
      try {
        decoded = jsonDecode(response.body);
      } catch (_) {
        decoded = null;
      }
    }

    if (response.statusCode == 401 &&
        sentToken != null &&
        sentToken == authToken) {
      onUnauthorized?.call();
    }
    if (response.statusCode < 200 || response.statusCode >= 300) {
      throw _mapError(response, decoded);
    }
    return decoded;
  }

  ApiException _mapError(http.Response response, dynamic decoded) {
    final message = decoded is Map && decoded['message'] is String
        ? decoded['message'] as String
        : 'Request failed (${response.statusCode})';
    final errors = <String, List<String>>{};
    if (decoded is Map && decoded['errors'] is Map) {
      (decoded['errors'] as Map).forEach((key, value) {
        if (key is String && value is List) {
          errors[key] = value.whereType<String>().toList();
        }
      });
    }
    final code = decoded is Map && decoded['code'] is String
        ? decoded['code'] as String
        : null;
    return ApiException.server(
      message: message,
      statusCode: response.statusCode,
      fieldErrors: errors,
      code: code,
    );
  }
}
