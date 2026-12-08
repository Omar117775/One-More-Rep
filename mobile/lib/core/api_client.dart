import 'dart:async';
import 'dart:convert';

import 'package:flutter/foundation.dart';
import 'package:http/http.dart' as http;

import 'api_exception.dart';
import 'app_config.dart';
import 'transport_stub.dart' if (dart.library.io) 'transport_io.dart';

/// Thin JSON REST client over [http.Client] with bearer-token auth,
/// request timeouts and typed [ApiException] parsing.
class ApiClient {
  ApiClient({http.Client? client, String? baseUrl})
    : _http = client ?? createTransportClient(apiConnectTimeout),
      baseUrl = normalizeApiBaseUrl(baseUrl ?? defaultApiBaseUrl);

  final http.Client _http;
  String baseUrl;

  /// In-memory bearer token; set after sign-in, cleared at sign-out.
  String? authToken;

  /// Total per-request budget (connect + response).
  Duration timeout = apiRequestTimeout;

  /// Longer budget for requests sent before the backend has answered even once
  /// (sleeping free-tier host: cold start 30-60 s). Null = no special case.
  /// Ends with the first HTTP response; [timeout] applies afterwards. An
  /// explicit per-call timeout always wins.
  Duration? wakeTimeout;
  bool _reached = false;

  /// Pause before the single automatic retry of a failed idempotent GET.
  Duration retryBackoff = apiRetryBackoff;

  /// Invoked when an authenticated request is rejected with HTTP 401
  /// (expired/revoked token). The owner clears the session.
  void Function()? onUnauthorized;

  /// Invoked with the decoded body when an authenticated request is rejected
  /// with HTTP 403 `activation_required`. ONE central handler (the app
  /// controller) routes the user to the activation screen; the error is still
  /// thrown to the caller.
  void Function(dynamic body)? onActivationRequired;

  /// Last known interface state (null = unknown), used to tell "no internet"
  /// from a DNS failure. Supplied by the connectivity service.
  bool? Function()? interfaceUp;

  /// Reports a transport failure that [NetworkFailureKind.feedsConnectivity]
  /// (never HTTP statuses, TLS or bad responses).
  void Function(NetworkFailureKind kind)? onNetworkFailure;

  /// Any HTTP response, whatever its status, proves the backend is reachable.
  void Function()? onReachable;

  /// Current UI language code (`ar` | `en`) sent as `Accept-Language` on every
  /// request so the backend localizes messages. Read per request, so it
  /// follows language switches.
  String Function()? languageCode;

  Uri _uri(String path, Map<String, String>? query) {
    final normalizedPath = path.startsWith('/') ? path.substring(1) : path;
    return Uri.parse(
      '$baseUrl/$normalizedPath',
    ).replace(queryParameters: (query == null || query.isEmpty) ? null : query);
  }

  bool get hasToken => authToken?.trim().isNotEmpty == true;

  Future<dynamic> get(String path, {Map<String, String>? query}) async =>
      (await _execute(
        () => _http.get(_uri(path, query), headers: _headers()),
        retryOnNetworkFailure: true,
      )).body;

  /// [timeout] overrides the per-request budget for slow endpoints (AI).
  Future<dynamic> post(String path, {Object? body, Duration? timeout}) async =>
      (await postWithStatus(path, body: body, timeout: timeout)).body;

  /// Like [post] but also reports the HTTP status (e.g. 201 created vs 200
  /// already existed for idempotent endpoints).
  Future<({int statusCode, dynamic body})> postWithStatus(
    String path, {
    Object? body,
    Duration? timeout,
  }) => _execute(
    () => _http.post(
      _uri(path, null),
      headers: _headers(withJson: true),
      body: jsonEncode(body ?? {}),
    ),
    timeout: timeout,
  );

  Future<dynamic> patch(String path, {Object? body}) async => (await _execute(
    () => _http.patch(
      _uri(path, null),
      headers: _headers(withJson: true),
      body: jsonEncode(body ?? {}),
    ),
  )).body;

  Future<dynamic> put(String path, {Object? body}) async => (await _execute(
    () => _http.put(
      _uri(path, null),
      headers: _headers(withJson: true),
      body: jsonEncode(body ?? {}),
    ),
  )).body;

  Future<dynamic> delete(String path, {Map<String, String>? query}) async =>
      (await _execute(
        () => _http.delete(_uri(path, query), headers: _headers()),
      )).body;

  Map<String, String> _headers({bool withJson = false}) {
    final headers = {'Accept': 'application/json'};
    final language = languageCode?.call();
    if (language != null && language.isNotEmpty) {
      headers['Accept-Language'] = language;
    }
    if (hasToken) headers['Authorization'] = 'Bearer $authToken';
    if (withJson) headers['Content-Type'] = 'application/json';
    return headers;
  }

  /// Sends a request. Only idempotent GETs set [retryOnNetworkFailure]: they
  /// are retried once, after [retryBackoff], on offline/timeout failures.
  /// POST/PATCH/DELETE are never retried automatically.
  Future<({int statusCode, dynamic body})> _execute(
    Future<http.Response> Function() send, {
    bool retryOnNetworkFailure = false,
    Duration? timeout,
  }) async {
    try {
      return await _attempt(send, timeout);
    } on ApiException catch (e) {
      final retryable = e.feedsConnectivity;
      if (!(retryOnNetworkFailure && retryable)) rethrow;
      await Future<void>.delayed(retryBackoff);
      return _attempt(send, timeout);
    }
  }

  Future<({int statusCode, dynamic body})> _attempt(
    Future<http.Response> Function() send,
    Duration? timeout,
  ) async {
    // Token this request is sent with; a late 401 must not end a newer session.
    final sentToken = hasToken ? authToken : null;
    http.Response response;
    try {
      final wake = wakeTimeout;
      final budget =
          timeout ?? ((!_reached && wake != null) ? wake : this.timeout);
      response = await send().timeout(budget);
    } on TimeoutException {
      throw _transportFailure(NetworkFailureKind.receiveTimeout);
    } catch (e) {
      throw _transportFailure(
        classifyTransportError(e, interfaceUp: interfaceUp?.call()),
      );
    }
    _reached = true;
    onReachable?.call();

    dynamic decoded;
    var unreadable = false;
    if (response.body.isNotEmpty) {
      try {
        decoded = jsonDecode(response.body);
      } catch (_) {
        decoded = null;
        unreadable = true;
      }
    }

    if (response.statusCode == 401 &&
        sentToken != null &&
        sentToken == authToken) {
      onUnauthorized?.call();
    }
    if (response.statusCode == 403 &&
        sentToken != null &&
        sentToken == authToken &&
        decoded is Map &&
        decoded['code'] == 'activation_required') {
      onActivationRequired?.call(decoded);
    }
    if (response.statusCode < 200 || response.statusCode >= 300) {
      throw _mapError(response, decoded);
    }
    if (unreadable) throw ApiException.failure(NetworkFailureKind.badResponse);
    return (statusCode: response.statusCode, body: decoded);
  }

  ApiException _transportFailure(NetworkFailureKind kind) {
    if (kDebugMode) debugPrint('[api] transport failure: ${kind.name}');
    if (kind.feedsConnectivity) onNetworkFailure?.call(kind);
    return ApiException.failure(kind);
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
    final feature = decoded is Map && decoded['feature'] is String
        ? decoded['feature'] as String
        : null;
    final openId = decoded is Map && decoded['open_request_id'] != null
        ? decoded['open_request_id'].toString()
        : null;
    return ApiException.server(
      message: message,
      statusCode: response.statusCode,
      fieldErrors: errors,
      code: code,
      feature: feature,
      openRequestId: openId,
      retryAfterSeconds:
          int.tryParse(response.headers['retry-after']?.trim() ?? '') ??
          (decoded is Map && decoded['retry_after'] is num
              ? (decoded['retry_after'] as num).toInt()
              : null),
    );
  }
}
