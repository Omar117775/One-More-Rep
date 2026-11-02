/// Typed API exception surfaced from the ApiClient so repositories and
/// screens can differentiate network/config failures from server errors.
class ApiException implements Exception {
  const ApiException({
    required this.message,
    required this.kind,
    this.statusCode,
    this.fieldErrors = const {},
    this.code,
  });

  /// Transport-level failure (timeout, DNS, connection refused).
  const ApiException.network(this.message)
    : kind = ApiExceptionKind.network,
      statusCode = null,
      fieldErrors = const {},
      code = null;

  const ApiException.server({
    required this.message,
    this.statusCode,
    this.fieldErrors = const {},
    this.code,
  }) : kind = ApiExceptionKind.server;

  final String message;
  final ApiExceptionKind kind;
  final int? statusCode;

  /// 422-style field validation errors keyed by field name.
  final Map<String, List<String>> fieldErrors;

  /// Machine-readable backend error code (e.g. `subscription_expired`).
  final String? code;

  bool get isNetwork => kind == ApiExceptionKind.network;
  bool get isUnauthorized => statusCode == 401;
  bool get isForbidden => statusCode == 403;

  /// I-8: a trainee with an active coach cannot create own programs.
  bool get isCoachManagedTrainee =>
      statusCode == 403 && code == 'coach_managed_trainee';
  bool get isValidation => statusCode == 422;
  bool get isNotFound => statusCode == 404;
  bool get isRateLimited => statusCode == 429;

  /// Subscription-protected write rejected because the plan lapsed.
  bool get isSubscriptionExpired =>
      statusCode == 403 && code == 'subscription_expired';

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
