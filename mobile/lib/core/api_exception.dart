/// Typed API exception surfaced from the ApiClient so repositories and
/// screens can differentiate network/config failures from server errors.
class ApiException implements Exception {
  const ApiException({
    required this.message,
    required this.kind,
    this.statusCode,
    this.fieldErrors = const {},
    this.code,
    this.networkKind,
    this.feature,
    this.retryAfterSeconds,
    this.openRequestId,
  });

  /// Transport-level failure (timeout, DNS, connection refused, TLS,
  /// unreadable response). [networkKind] drives the localized copy; [message]
  /// is an English fallback.
  const ApiException.network(
    this.message, {
    this.networkKind = NetworkFailureKind.noNetwork,
  }) : kind = ApiExceptionKind.network,
       statusCode = null,
       fieldErrors = const {},
       code = null,
       feature = null,
       retryAfterSeconds = null,
       openRequestId = null;

  const ApiException.server({
    required this.message,
    this.statusCode,
    this.fieldErrors = const {},
    this.code,
    this.feature,
    this.retryAfterSeconds,
    this.openRequestId,
  }) : kind = ApiExceptionKind.server,
       networkKind = null;

  /// Network failure with the canonical fallback message for [kind].
  factory ApiException.failure(NetworkFailureKind kind) =>
      ApiException.network(networkFailureMessages[kind]!, networkKind: kind);

  final String message;
  final ApiExceptionKind kind;

  /// Set for [ApiExceptionKind.network] failures.
  final NetworkFailureKind? networkKind;
  final int? statusCode;

  /// 422-style field validation errors keyed by field name.
  final Map<String, List<String>> fieldErrors;

  /// Machine-readable backend error code (e.g. `subscription_expired`).
  final String? code;

  /// `workout` or `nutrition` on a 403 `subscription_feature_required`.
  final String? feature;

  /// Seconds from a `Retry-After` header (429/503), when the server sent one.
  final int? retryAfterSeconds;

  /// `open_request_id` on a 409 `ai_plan_request_open`: the Spartan AI plan
  /// request already in progress, which the client resumes tracking.
  final String? openRequestId;

  bool get isNetwork => kind == ApiExceptionKind.network;

  /// Transport failure that proves nothing reached the backend.
  bool get feedsConnectivity =>
      isNetwork && (networkKind?.feedsConnectivity ?? false);

  /// Classification used by the central message mapper.
  ApiErrorType get type {
    if (isNetwork) {
      return switch (networkKind) {
        NetworkFailureKind.noNetwork || null => ApiErrorType.noNetwork,
        NetworkFailureKind.dnsFailure => ApiErrorType.dnsFailure,
        NetworkFailureKind.connectionRefused => ApiErrorType.connectionRefused,
        NetworkFailureKind.connectTimeout => ApiErrorType.connectTimeout,
        NetworkFailureKind.receiveTimeout => ApiErrorType.receiveTimeout,
        NetworkFailureKind.tls => ApiErrorType.tlsFailure,
        NetworkFailureKind.badResponse => ApiErrorType.badResponse,
      };
    }
    final status = statusCode ?? 0;
    if (status >= 500) return ApiErrorType.serverError;
    return switch (status) {
      401 => ApiErrorType.unauthorized,
      403 => ApiErrorType.forbidden,
      404 => ApiErrorType.notFound,
      409 => ApiErrorType.conflict,
      422 => ApiErrorType.validation,
      429 => ApiErrorType.rateLimited,
      _ => ApiErrorType.unknown,
    };
  }

  /// Specific 403 codes kept for callers: `email_unverified`,
  /// `account_disabled`, `activation_required`, `subscription_expired`,
  /// `subscription_feature_required`.
  bool get isEmailUnverified => code == 'email_unverified';
  bool get isUnauthorized => statusCode == 401;
  bool get isForbidden => statusCode == 403;

  bool get isValidation => statusCode == 422;
  bool get isNotFound => statusCode == 404;
  bool get isRateLimited => statusCode == 429;

  /// Subscription-protected write rejected because the plan lapsed.
  bool get isSubscriptionExpired =>
      statusCode == 403 && code == 'subscription_expired';

  /// The active plan does not include the feature the write needs.
  bool get isSubscriptionFeatureRequired =>
      statusCode == 403 && code == 'subscription_feature_required';

  /// Trainee not activated yet (strict activation gate, owner decision H).
  bool get isActivationRequired =>
      statusCode == 403 && code == 'activation_required';

  /// Subscription endpoint hit by an account whose type cannot be resolved.
  bool get isAccountTypeAmbiguous =>
      (statusCode == 409 || statusCode == 403) &&
      code == 'account_type_ambiguous';

  String get firstFieldError => fieldErrors.isEmpty
      ? message
      : fieldErrors.values.expand((e) => e).join(' ');

  @override
  String toString() =>
      'ApiException(${kind.name}${statusCode != null ? '/$statusCode' : ''}): $message';
}

enum ApiExceptionKind { network, server }

/// Why a request never produced a usable server answer.
///
/// Only [noNetwork], [dnsFailure], [connectionRefused], [connectTimeout] and
/// [receiveTimeout] ([feedsConnectivity]) say something about reachability
/// and may feed the connectivity manager.
enum NetworkFailureKind {
  noNetwork,
  dnsFailure,
  connectionRefused,
  connectTimeout,
  receiveTimeout,
  tls,
  badResponse;

  bool get feedsConnectivity => switch (this) {
    noNetwork ||
    dnsFailure ||
    connectionRefused ||
    connectTimeout ||
    receiveTimeout => true,
    tls || badResponse => false,
  };

  bool get isTimeout => this == connectTimeout || this == receiveTimeout;
}

/// Coarse classification of any [ApiException] for the central message
/// mapper. HTTP statuses are NOT connectivity failures.
enum ApiErrorType {
  noNetwork,
  dnsFailure,
  connectionRefused,
  connectTimeout,
  receiveTimeout,
  tlsFailure,
  badResponse,
  unauthorized,
  forbidden,
  notFound,
  conflict,
  validation,
  rateLimited,
  serverError,
  unknown,
}

/// Stable English fallback messages per [NetworkFailureKind]. View models pass
/// `error.message` around as plain strings; [networkKindOfMessage] lets the
/// shared error panel recognise them and render localized network copy.
const networkFailureMessages = <NetworkFailureKind, String>{
  NetworkFailureKind.noNetwork:
      'No internet connection. Turn on Wi-Fi or mobile data.',
  NetworkFailureKind.dnsFailure: 'Unable to reach One More Rep servers. Check your connection and try again.',
  NetworkFailureKind.connectionRefused:
      'One More Rep server is unavailable. Try again shortly.',
  NetworkFailureKind.connectTimeout:
      'Connection timed out. Check your network and retry.',
  NetworkFailureKind.receiveTimeout:
      'Connection timed out. Check your network and retry.',
  NetworkFailureKind.tls: 'Secure connection failed.',
  NetworkFailureKind.badResponse: 'Unexpected server response.',
};

/// Recognises a fallback message. Several kinds share copy, so the first
/// matching kind of each group is returned (the localized copy is the same).
NetworkFailureKind? networkKindOfMessage(String? message) {
  if (message == null) return null;
  for (final entry in networkFailureMessages.entries) {
    if (entry.value == message) return entry.key;
  }
  return null;
}

final _requestFailedPattern = RegExp(r'^Request failed \((\d{3})\)$');

/// Status code of the English client fallback `Request failed (NNN)` used when
/// a non-2xx response carries no server message; null for any other message.
String? requestFailedCodeOfMessage(String? message) {
  if (message == null) return null;
  return _requestFailedPattern.firstMatch(message)?.group(1);
}
