import '../../core/api_exception.dart';

/// Why a Spartan AI request failed, in the shape the UI needs. Mapping only:
/// the backend decides every outcome.
enum AiFailureKind {
  /// Offline, timeout, TLS or unreadable response.
  network,

  /// 429 `too_many_requests`.
  rateLimited,

  /// 503 `ai_unavailable`: the provider is not configured.
  unavailable,

  /// 502 `ai_provider_error`.
  providerError,

  /// 502/422 `ai_invalid_output`: the model answer was unusable; nothing saved.
  invalidOutput,

  /// 403 `subscription_expired`.
  subscription,

  /// 403 `subscription_feature_required`: the plan lacks the feature
  /// ([AiFailure.feature]).
  featureRequired,

  /// 403 `activation_required` (account not activated yet).
  activation,

  /// 422 `conversation`: conversation or message cap reached.
  conversationLimit,

  /// 422 `name` on adopt-workout: active-program cap reached.
  workoutCap,

  /// 422 `plan` on adopt-nutrition: nutrition plan cap reached.
  nutritionCap,

  /// 422 `message` on adopt-nutrition: the saved plan was deleted.
  planDeleted,

  /// 409/422 `ai_plan_outdated`: a nutrition plan saved before nutrition
  /// values came from the food database (D29); ask for a new plan.
  planOutdated,

  /// 404.
  notFound,

  /// 429 `ai_plan_daily_limit` / `ai_quota_exhausted`, or a plan request that
  /// failed with `ai_budget_exhausted`: today's allowance is used up.
  dailyLimit,

  /// A plan request was still open after [aiPlanMaxWait]; it was canceled.
  planTimeout,

  /// Any other validation or server error; [AiFailure.message] has the text.
  other,
}

class AiFailure {
  const AiFailure(
    this.kind, {
    this.message,
    this.networkKind,
    this.feature,
    this.openRequestId,
  });

  final AiFailureKind kind;

  /// Set on 409 `ai_plan_request_open`: the request to resume tracking.
  final String? openRequestId;

  /// Maps the `error_code` of a FAILED plan request onto a failure.
  factory AiFailure.fromPlanErrorCode(String? code) => switch (code) {
    'ai_invalid_output' => const AiFailure(AiFailureKind.invalidOutput),
    'ai_unavailable' => const AiFailure(AiFailureKind.unavailable),
    'ai_budget_exhausted' => const AiFailure(AiFailureKind.dailyLimit),
    'ai_conversation_full' || 'ai_conversation_unavailable' => const AiFailure(
      AiFailureKind.conversationLimit,
    ),
    // ai_timeout, ai_internal_error and anything unknown.
    _ => const AiFailure(AiFailureKind.providerError),
  };

  /// `workout` or `nutrition` for [AiFailureKind.featureRequired].
  final String? feature;

  /// Server message for [AiFailureKind.other]; English fallback for network.
  final String? message;
  final NetworkFailureKind? networkKind;

  /// Retrying the identical request can succeed.
  bool get retryable => switch (kind) {
    AiFailureKind.network ||
    AiFailureKind.rateLimited ||
    AiFailureKind.unavailable ||
    AiFailureKind.providerError ||
    AiFailureKind.invalidOutput ||
    AiFailureKind.planTimeout ||
    AiFailureKind.other => true,
    _ => false,
  };

  factory AiFailure.from(Object error) {
    if (error is! ApiException) return const AiFailure(AiFailureKind.other);
    if (error.isNetwork) {
      return AiFailure(
        AiFailureKind.network,
        message: error.message,
        networkKind: error.networkKind,
      );
    }
    final code = error.code;
    final status = error.statusCode;
    if (status == 403 && code == 'activation_required') {
      return const AiFailure(AiFailureKind.activation);
    }
    if (error.isSubscriptionFeatureRequired) {
      return AiFailure(AiFailureKind.featureRequired, feature: error.feature);
    }
    if (error.isSubscriptionExpired) {
      return const AiFailure(AiFailureKind.subscription);
    }
    if (code == 'ai_plan_request_open') {
      return AiFailure(
        AiFailureKind.other,
        message: error.message,
        openRequestId: error.openRequestId,
      );
    }
    // `ai_quota_exhausted` arrives as 503 (provider quota) or 429 (user
    // allowance): both mean "today's allowance / quota is used up".
    if (code == 'ai_plan_daily_limit' || code == 'ai_quota_exhausted') {
      return const AiFailure(AiFailureKind.dailyLimit);
    }
    if (status == 429 || code == 'too_many_requests') {
      return const AiFailure(AiFailureKind.rateLimited);
    }
    if (code == 'ai_invalid_output') {
      return const AiFailure(AiFailureKind.invalidOutput);
    }
    if (code == 'ai_provider_error') {
      return const AiFailure(AiFailureKind.providerError);
    }
    if (status == 503 || code == 'ai_unavailable') {
      return const AiFailure(AiFailureKind.unavailable);
    }
    if (code == 'ai_plan_outdated') {
      return const AiFailure(AiFailureKind.planOutdated);
    }
    if (code == 'ai_invalid_output') {
      return const AiFailure(AiFailureKind.invalidOutput);
    }
    if (status == 502 || code == 'ai_provider_error') {
      return const AiFailure(AiFailureKind.providerError);
    }
    if (status == 404) return const AiFailure(AiFailureKind.notFound);
    // Any other 5xx is a server fault: show the localized "could not answer"
    // copy, never the raw server text (a PHP "Maximum execution time" message
    // reached the chat bubble, QA D11, 2026-11-11).
    if (status != null && status >= 500) {
      return const AiFailure(AiFailureKind.providerError);
    }
    if (error.isValidation) {
      final fields = error.fieldErrors;
      if (fields.containsKey('conversation')) {
        return const AiFailure(AiFailureKind.conversationLimit);
      }
      if (fields.containsKey('name')) {
        return const AiFailure(AiFailureKind.workoutCap);
      }
      if (fields.containsKey('plan')) {
        return const AiFailure(AiFailureKind.nutritionCap);
      }
      if (fields.containsKey('message')) {
        return const AiFailure(AiFailureKind.planDeleted);
      }
    }
    return AiFailure(AiFailureKind.other, message: error.firstFieldError);
  }
}
