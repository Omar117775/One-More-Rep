import '../../core/api_exception.dart';

enum FoodLogFailureKind {
  /// Offline, timeout, TLS or unreadable response (the connectivity gate
  /// already informs the user globally).
  network,

  /// 403 `subscription_feature_required`.
  featureRequired,

  /// 403 `subscription_expired`.
  subscriptionExpired,

  /// 503 `ai_unavailable`.
  aiUnavailable,

  /// 504 `ai_timeout`.
  aiTimeout,

  /// 429 `ai_busy` / `too_many_requests`.
  busy,

  /// 502 `ai_invalid_output`.
  aiInvalidOutput,

  /// 404: the parse expired (AI) or the record is gone.
  notFound,

  /// 422 with field errors.
  validation,

  other,
}

/// Why a food-log request failed, in the shape the UI needs. Mapping only; the
/// backend decides every outcome.
class FoodLogFailure {
  const FoodLogFailure(
    this.kind, {
    this.message,
    this.feature,
    this.retryAfter,
    this.networkKind,
  });

  factory FoodLogFailure.from(Object error) {
    if (error is! ApiException) {
      return const FoodLogFailure(FoodLogFailureKind.other);
    }
    if (error.isNetwork) {
      return FoodLogFailure(
        FoodLogFailureKind.network,
        message: error.message,
        networkKind: error.networkKind,
      );
    }
    final retry = error.retryAfterSeconds == null
        ? null
        : Duration(seconds: error.retryAfterSeconds!);
    final code = error.code;
    final status = error.statusCode;
    if (error.isSubscriptionFeatureRequired) {
      return FoodLogFailure(
        FoodLogFailureKind.featureRequired,
        feature: error.feature,
      );
    }
    if (error.isSubscriptionExpired) {
      return const FoodLogFailure(FoodLogFailureKind.subscriptionExpired);
    }
    if (code == 'ai_unavailable' || status == 503) {
      return FoodLogFailure(
        FoodLogFailureKind.aiUnavailable,
        retryAfter: retry,
      );
    }
    if (code == 'ai_timeout' || status == 504) {
      return FoodLogFailure(FoodLogFailureKind.aiTimeout, retryAfter: retry);
    }
    if (code == 'ai_busy' || code == 'too_many_requests' || status == 429) {
      return FoodLogFailure(FoodLogFailureKind.busy, retryAfter: retry);
    }
    if (code == 'ai_invalid_output' || status == 502) {
      return const FoodLogFailure(FoodLogFailureKind.aiInvalidOutput);
    }
    if (status == 404) return const FoodLogFailure(FoodLogFailureKind.notFound);
    if (error.isValidation) {
      return FoodLogFailure(
        FoodLogFailureKind.validation,
        message: error.firstFieldError,
      );
    }
    return FoodLogFailure(FoodLogFailureKind.other, message: error.message);
  }

  final FoodLogFailureKind kind;
  final String? message;
  final String? feature;
  final Duration? retryAfter;
  final NetworkFailureKind? networkKind;

  bool get isFeatureRequired => kind == FoodLogFailureKind.featureRequired;
}
