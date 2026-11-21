import 'package:http/http.dart' as http;

import 'api_exception.dart';

/// Web/other platforms: the browser owns connect timeouts.
http.Client createTransportClient(Duration connectTimeout) => http.Client();

/// The browser hides the cause of a failed fetch; with the interface known to
/// be down it is [NetworkFailureKind.noNetwork], otherwise the backend is
/// treated as refusing the connection.
NetworkFailureKind classifyTransportError(Object error, {bool? interfaceUp}) =>
    interfaceUp == false
    ? NetworkFailureKind.noNetwork
    : NetworkFailureKind.connectionRefused;
