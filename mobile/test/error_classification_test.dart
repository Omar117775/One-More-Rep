import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:mobile/core/api_client.dart';
import 'package:mobile/core/api_exception.dart';
import 'package:mobile/core/app_config.dart';
import 'package:mobile/core/connectivity_service.dart';
import 'package:mobile/localization/connection_strings.dart';

http.Response _json(int status, Object body) => http.Response(
  jsonEncode(body),
  status,
  headers: {'content-type': 'application/json'},
);

ApiClient _client(
  Future<http.Response> Function(http.Request) handler, {
  bool? interfaceUp,
}) => ApiClient(client: MockClient(handler), baseUrl: 'https://x.test/api/v1')
  ..retryBackoff = Duration.zero
  ..timeout = const Duration(milliseconds: 50)
  ..interfaceUp = (() => interfaceUp);

Future<ApiException> _fail(Future<dynamic> call) async {
  try {
    await call;
  } on ApiException catch (e) {
    return e;
  }
  fail('expected ApiException');
}

const _en = ConnectionStrings.english;
const _ar = ConnectionStrings.arabic;

void main() {
  group('transport classification', () {
    Future<ApiException> post(Object error, {bool? interfaceUp}) => _fail(
      _client((_) async => throw error, interfaceUp: interfaceUp).post('/x'),
    );

    test('network is unreachable / errno 101 is noNetwork', () async {
      final a = await post(
        const SocketException(
          'Network is unreachable',
          osError: OSError('Network is unreachable', 101),
        ),
      );
      expect(a.networkKind, NetworkFailureKind.noNetwork);
      final b = await post(
        const SocketException('x', osError: OSError('', 101)),
      );
      expect(b.networkKind, NetworkFailureKind.noNetwork);
    });

    test(
      'host lookup: dns while the interface is up, noNetwork if down',
      () async {
        const dns = SocketException('Failed host lookup: pc.test');
        expect(
          (await post(dns, interfaceUp: true)).networkKind,
          NetworkFailureKind.dnsFailure,
        );
        expect(
          (await post(dns)).networkKind,
          NetworkFailureKind.dnsFailure,
          reason: 'unknown interface counts as up',
        );
        expect(
          (await post(dns, interfaceUp: false)).networkKind,
          NetworkFailureKind.noNetwork,
        );
      },
    );

    test('connection refused (errno 111 or message)', () async {
      expect(
        (await post(const SocketException('x', osError: OSError('', 111))))
            .networkKind,
        NetworkFailureKind.connectionRefused,
      );
      expect(
        (await post(const SocketException('Connection refused'))).networkKind,
        NetworkFailureKind.connectionRefused,
      );
    });

    test('connect timeout and receive timeout', () async {
      expect(
        (await post(
          const SocketException(
            'Connection timed out',
            osError: OSError('', 110),
          ),
        )).networkKind,
        NetworkFailureKind.connectTimeout,
      );
      final slow = await _fail(
        _client((_) => Completer<http.Response>().future).post('/x'),
      );
      expect(slow.networkKind, NetworkFailureKind.receiveTimeout);
    });

    test('tls failures', () async {
      expect(
        (await post(const HandshakeException('bad'))).networkKind,
        NetworkFailureKind.tls,
      );
      expect(
        (await post(const TlsException('bad'))).networkKind,
        NetworkFailureKind.tls,
      );
    });

    test('only reachability kinds feed connectivity', () {
      const feeding = {
        NetworkFailureKind.noNetwork,
        NetworkFailureKind.dnsFailure,
        NetworkFailureKind.connectionRefused,
        NetworkFailureKind.connectTimeout,
        NetworkFailureKind.receiveTimeout,
      };
      for (final kind in NetworkFailureKind.values) {
        expect(kind.feedsConnectivity, feeding.contains(kind), reason: '$kind');
      }
    });

    test('network failures are reported, tls is not', () async {
      final reported = <NetworkFailureKind>[];
      final refused = _client(
        (_) async => throw const SocketException('Connection refused'),
      )..onNetworkFailure = reported.add;
      await _fail(refused.post('/x'));
      final tls = _client((_) async => throw const HandshakeException('x'))
        ..onNetworkFailure = reported.add;
      await _fail(tls.post('/x'));
      expect(reported, [NetworkFailureKind.connectionRefused]);
    });
  });

  group('HTTP responses are not connectivity failures', () {
    for (final entry in {
      401: ApiErrorType.unauthorized,
      403: ApiErrorType.forbidden,
      404: ApiErrorType.notFound,
      409: ApiErrorType.conflict,
      422: ApiErrorType.validation,
      429: ApiErrorType.rateLimited,
      500: ApiErrorType.serverError,
      503: ApiErrorType.serverError,
    }.entries) {
      test('${entry.key} is ${entry.value.name} and marks reachable', () async {
        var reachable = 0;
        final reported = <NetworkFailureKind>[];
        final api = _client((_) async => _json(entry.key, {'message': 'm'}))
          ..onReachable = (() => reachable++)
          ..onNetworkFailure = reported.add;
        final e = await _fail(api.get('/x'));
        expect(e.isNetwork, isFalse);
        expect(e.feedsConnectivity, isFalse);
        expect(e.type, entry.value);
        expect(reachable, 1);
        expect(reported, isEmpty);
      });
    }

    test('specific 403 codes are kept', () async {
      for (final code in [
        'activation_required',
        'subscription_expired',
        'subscription_feature_required',
        'email_unverified',
        'account_disabled',
      ]) {
        final api = _client(
          (_) async => _json(403, {'message': 'm', 'code': code}),
        );
        final e = await _fail(api.post('/x'));
        expect(e.code, code);
        expect(e.type, ApiErrorType.forbidden);
      }
    });

    test('a timeout never clears the session; a 401 signs out once', () async {
      var signOuts = 0;
      final slow = _client((_) => Completer<http.Response>().future)
        ..authToken = 't'
        ..onUnauthorized = (() => signOuts++);
      await _fail(slow.get('/x'));
      expect(signOuts, 0);
      expect(slow.authToken, 't');

      final expired = _client((_) async => _json(401, {'message': 'x'}))
        ..authToken = 't'
        ..onUnauthorized = (() => signOuts++);
      await _fail(expired.get('/x'));
      expect(signOuts, 1);
    });

    test('non-JSON success is badResponse', () async {
      final api = _client((_) async => http.Response('<html/>', 200));
      final e = await _fail(api.get('/x'));
      expect(e.networkKind, NetworkFailureKind.badResponse);
      expect(e.type, ApiErrorType.badResponse);
    });

    test('server validation messages are preserved', () async {
      final api = _client(
        (_) async => _json(422, {
          'message': 'Invalid',
          'errors': {
            'email': ['The email has already been taken.'],
          },
        }),
      );
      final e = await _fail(api.post('/x'));
      expect(e.fieldErrors['email'], ['The email has already been taken.']);
    });
  });

  group('actionable messages', () {
    ApiException server(
      int status, {
      String? code,
      Map<String, List<String>>? errors,
      String message = 'srv',
    }) => ApiException.server(
      message: message,
      statusCode: status,
      code: code,
      fieldErrors: errors ?? const {},
    );

    test('English copy', () {
      expect(
        _en.messageFor(ApiException.failure(NetworkFailureKind.noNetwork)),
        'No internet connection. Turn on Wi-Fi or mobile data.',
      );
      expect(
        _en.messageFor(ApiException.failure(NetworkFailureKind.dnsFailure)),
        'Unable to reach One More Rep servers. Check your connection and try again.',
      );
      expect(
        _en.messageFor(
          ApiException.failure(NetworkFailureKind.connectionRefused),
        ),
        'One More Rep server is unavailable. Try again shortly.',
      );
      for (final k in [
        NetworkFailureKind.connectTimeout,
        NetworkFailureKind.receiveTimeout,
      ]) {
        expect(
          _en.messageFor(ApiException.failure(k)),
          'Connection timed out. Check your network and retry.',
        );
      }
      expect(
        _en.messageFor(server(422), login: true),
        'Incorrect email or password.',
      );
      expect(
        _en.messageFor(server(403, code: 'email_unverified')),
        'Verify your email before continuing.',
      );
      expect(
        _en.messageFor(
          server(
            422,
            errors: {
              'email': ['Taken.'],
            },
          ),
        ),
        'Taken.',
      );
      expect(
        _en.messageFor(server(401)),
        'Your session has expired. Please sign in again.',
      );
      expect(
        _en.messageFor(server(403)),
        'You do not have permission to perform this action.',
      );
      expect(
        _en.messageFor(server(429)),
        'Too many attempts. Please wait before retrying.',
      );
      expect(
        _en.messageFor(server(500)),
        'Something went wrong on the server. Try again later.',
      );
      expect(
        _en.messageFor(ApiException.failure(NetworkFailureKind.tls)),
        'Secure connection failed.',
      );
      expect(
        _en.messageFor(ApiException.failure(NetworkFailureKind.badResponse)),
        'Unexpected server response.',
      );
    });

    test('Arabic copy exists for every kind and differs from English', () {
      final errors = [
        for (final k in NetworkFailureKind.values) ApiException.failure(k),
        server(401),
        server(403),
        server(429),
        server(500),
        server(403, code: 'email_unverified'),
      ];
      for (final e in errors) {
        final ar = _ar.messageFor(e);
        expect(ar, isNot(_en.messageFor(e)));
        expect(ar, isNotEmpty);
      }
      expect(
        _ar.messageFor(server(422), login: true),
        isNot(_en.invalidCredentials),
      );
    });

    test('status line varies by kind', () {
      expect(
        _en.statusLine(
          ConnectivityState.backendUnreachable,
          NetworkFailureKind.connectionRefused,
        ),
        'Unable to reach One More Rep servers.',
      );
      // A missing backend host (expired tunnel URL) is not "no internet".
      expect(
        _en.statusLine(
          ConnectivityState.backendUnreachable,
          NetworkFailureKind.dnsFailure,
        ),
        'Unable to reach One More Rep servers.',
      );
      expect(
        _en.statusLine(
          ConnectivityState.noNetwork,
          NetworkFailureKind.noNetwork,
        ),
        'No internet connection. Turn on Wi-Fi or mobile data.',
      );
    });

    test('a host-lookup failure never tells the user to turn on Wi-Fi', () {
      final dns = ApiException.failure(NetworkFailureKind.dnsFailure);
      for (final s in [_en, _ar]) {
        expect(s.messageFor(dns), s.serverUnreachable);
        expect(s.forKind(NetworkFailureKind.dnsFailure), s.serverUnreachable);
        expect(s.messageFor(dns), isNot(s.noInternet));
      }
      expect(_ar.serverUnreachable, isNot(_en.serverUnreachable));
      // The English fallback text round-trips to the dnsFailure kind, so the
      // shared error panel localizes it.
      expect(
        networkKindOfMessage(
          networkFailureMessages[NetworkFailureKind.dnsFailure],
        ),
        NetworkFailureKind.dnsFailure,
      );
    });
  });

  group('base URL', () {
    test('normalizes slashes and the /api/v1 prefix', () {
      expect(
        normalizeApiBaseUrl(' http://h:8000/api/v1/ '),
        'http://h:8000/api/v1',
      );
      expect(normalizeApiBaseUrl('http://h:8000'), 'http://h:8000/api/v1');
      expect(normalizeApiBaseUrl('http://h:8000///'), 'http://h:8000/api/v1');
      expect(normalizeApiBaseUrl(''), '');
    });

    test('API_BASE_URL wins, API_HOST builds the LAN URL in debug', () {
      String resolve({
        String defined = '',
        String host = '',
        bool release = false,
      }) => resolveApiBaseUrl(
        defined: defined,
        host: host,
        isRelease: release,
        isWeb: false,
      );
      expect(resolve(host: '192.168.1.2'), 'http://192.168.1.2:8000/api/v1');
      expect(
        resolve(defined: 'http://10.1.1.1:9000', host: '192.168.1.2'),
        'http://10.1.1.1:9000/api/v1',
      );
      expect(resolve(), emulatorApiBaseUrl);
    });

    test('release ignores API_HOST and still requires https', () {
      expect(
        () => resolveApiBaseUrl(
          defined: '',
          host: '192.168.1.2',
          isRelease: true,
          isWeb: false,
        ),
        throwsA(isA<ApiConfigException>()),
      );
      expect(
        () => resolveApiBaseUrl(
          defined: 'http://api.example.com',
          isRelease: true,
          isWeb: false,
        ),
        throwsA(isA<ApiConfigException>()),
      );
      expect(
        resolveApiBaseUrl(
          defined: 'https://api.example.com/',
          isRelease: true,
          isWeb: false,
        ),
        'https://api.example.com/api/v1',
      );
    });
  });
}
