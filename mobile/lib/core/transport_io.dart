import 'dart:io';

import 'package:http/http.dart' as http;
import 'package:http/io_client.dart';

import 'api_exception.dart';

/// Default client with a real TCP/TLS connect timeout.
http.Client createTransportClient(Duration connectTimeout) =>
    IOClient(HttpClient()..connectionTimeout = connectTimeout);

/// Maps a transport-level error to a [NetworkFailureKind].
///
/// [interfaceUp] is the last known state of the network interface (null =
/// unknown, treated as up): "Failed host lookup" with the interface down is
/// [NetworkFailureKind.noNetwork], with it up [NetworkFailureKind.dnsFailure].
/// Only the error type, message and errno are inspected; nothing is logged.
NetworkFailureKind classifyTransportError(Object error, {bool? interfaceUp}) {
  if (error is HandshakeException || error is TlsException) {
    return NetworkFailureKind.tls;
  }
  if (error is SocketException) {
    final code = error.osError?.errorCode;
    final text = '${error.message} ${error.osError?.message ?? ''}'
        .toLowerCase();
    // 111 ECONNREFUSED, 10061 WSAECONNREFUSED, 113 EHOSTUNREACH, 10065.
    if (code == 111 ||
        code == 10061 ||
        code == 113 ||
        code == 10065 ||
        text.contains('connection refused')) {
      return NetworkFailureKind.connectionRefused;
    }
    // 101 ENETUNREACH, 10051 WSAENETUNREACH.
    if (code == 101 ||
        code == 10051 ||
        text.contains('network is unreachable')) {
      return NetworkFailureKind.noNetwork;
    }
    // 110 ETIMEDOUT, 10060 WSAETIMEDOUT.
    if (code == 110 || code == 10060 || text.contains('timed out')) {
      return NetworkFailureKind.connectTimeout;
    }
    if (text.contains('failed host lookup') ||
        text.contains('nodename nor servname') ||
        code == 7 ||
        code == -2) {
      return interfaceUp == false
          ? NetworkFailureKind.noNetwork
          : NetworkFailureKind.dnsFailure;
    }
    return NetworkFailureKind.noNetwork;
  }
  return NetworkFailureKind.noNetwork;
}
