/// Models and JSON parsing for plan-based activation codes
/// (docs/architecture/PLAN_CODES.md): GET /activation/plans and the plan-code
/// response of POST /activation-codes/redeem.
///
/// EVERY parser for these payloads lives in this file so a later contract
/// change stays local. The server decides plans, prices, features and code
/// validity; nothing here validates or derives business rules.
library;

import '../../core/api_exception.dart';
import '../../core/parsing.dart';
import 'activation_progress_contract.dart';

/// One active platform trainee plan of GET /activation/plans.
class ActivationPlan {
  const ActivationPlan({
    required this.id,
    required this.name,
    this.description,
    this.durationUnit = '',
    this.durationValue = 0,
    this.durationDays,
    this.priceMinor,
    this.currency = '',
    this.priceDisplay,
    this.includesWorkout = false,
    this.includesNutrition = false,
    this.paymentInstructions,
  });

  final int id;
  final String name;
  final String? description;

  /// Backend unit: `days`, `day`, `week`, `month`, `year`.
  final String durationUnit;
  final int durationValue;

  /// Null for calendar-based plans (e.g. months).
  final int? durationDays;
  final int? priceMinor;
  final String currency;

  /// Server-formatted price; preferred over formatting [priceMinor].
  final String? priceDisplay;
  final bool includesWorkout;
  final bool includesNutrition;

  /// Admin-authored text, displayed verbatim; null when none was written.
  final String? paymentInstructions;
}

String? _text(Object? raw) {
  if (raw is! String) return null;
  return raw.trim().isEmpty ? null : raw;
}

ActivationPlan? _planOf(dynamic raw) {
  if (raw is! Map) return null;
  final id = parseInt(raw['id']);
  if (id == null) return null;
  return ActivationPlan(
    id: id,
    name: raw['name']?.toString() ?? '',
    description: _text(raw['description']),
    durationUnit: raw['duration_unit']?.toString() ?? '',
    durationValue: parseInt(raw['duration_value']) ?? 0,
    durationDays: parseInt(raw['duration_days']),
    priceMinor: parseInt(raw['price_minor']),
    currency: raw['currency']?.toString() ?? '',
    priceDisplay: _text(raw['price_display']),
    includesWorkout: parseBool(raw['includes_workout']),
    includesNutrition: parseBool(raw['includes_nutrition']),
    paymentInstructions: _text(raw['payment_instructions']),
  );
}

/// `{data:[plan, ...]}` of GET /activation/plans. Malformed entries are
/// dropped.
List<ActivationPlan> parseActivationPlans(dynamic body) {
  final data = body is Map ? body['data'] : body;
  return [for (final raw in data is List ? data : const []) ?_planOf(raw)];
}

/// Plan snapshot returned by a successful plan-code redemption.
class PlanRedeemResult {
  const PlanRedeemResult({
    this.plan,
    this.startsAt,
    this.endsAt,
    this.includesWorkout,
    this.includesNutrition,
  });

  final ActivationPlan? plan;
  final DateTime? startsAt;
  final DateTime? endsAt;

  /// `subscription.features`; null when the server did not report them.
  final bool? includesWorkout;
  final bool? includesNutrition;

  /// Workout included, falling back to the plan when features are absent.
  bool get workout => includesWorkout ?? plan?.includesWorkout ?? false;
  bool get nutrition => includesNutrition ?? plan?.includesNutrition ?? false;
}

/// Everything a redeem response can carry.
class ActivationRedeemResponse {
  const ActivationRedeemResponse({this.activation, this.plan});

  /// Top-level `activation` block.
  final ActivationInfo? activation;

  /// Set only when `data.type == 'plan_code'`.
  final PlanRedeemResult? plan;
}

/// Parses the 201 body of POST /activation-codes/redeem.
ActivationRedeemResponse parseRedeemResponse(dynamic body) {
  final activation = parseRedeemActivation(body);
  final data = body is Map ? body['data'] : null;
  if (data is! Map || data['type']?.toString() != 'plan_code') {
    return ActivationRedeemResponse(activation: activation);
  }
  final subscription = data['subscription'];
  final features = subscription is Map ? subscription['features'] : null;
  return ActivationRedeemResponse(
    activation: activation,
    plan: PlanRedeemResult(
      plan: _planOf(data['plan']),
      startsAt: subscription is Map
          ? parseDate(subscription['starts_at'])
          : null,
      endsAt: subscription is Map ? parseDate(subscription['ends_at']) : null,
      includesWorkout: features is Map && features.containsKey('workout')
          ? parseBool(features['workout'])
          : null,
      includesNutrition: features is Map && features.containsKey('nutrition')
          ? parseBool(features['nutrition'])
          : null,
    ),
  );
}

/// How a failed redeem should be presented.
enum RedeemFailureKind {
  emailUnverified,
  planMismatch,
  throttled,
  network,

  /// Unknown, used, expired and revoked codes share one generic 422.
  invalid,
}

/// 422 `code_plan_mismatch`: the code belongs to another plan (not consumed).
bool isCodePlanMismatchError(ApiException error) =>
    error.statusCode == 422 && error.code == 'code_plan_mismatch';

RedeemFailureKind classifyRedeemError(ApiException error) {
  if (isEmailUnverifiedError(
    statusCode: error.statusCode,
    code: error.code,
    message: error.message,
  )) {
    return RedeemFailureKind.emailUnverified;
  }
  if (isCodePlanMismatchError(error)) return RedeemFailureKind.planMismatch;
  if (error.isNetwork) return RedeemFailureKind.network;
  if (error.isRateLimited) return RedeemFailureKind.throttled;
  return RedeemFailureKind.invalid;
}

/// Characters a user may type or paste into a code field: letters, digits,
/// dashes and whitespace. Everything else is dropped.
final RegExp activationCodeDisallowed = RegExp(r'[^0-9A-Za-z\- \t\r\n]');

/// Uppercases and removes whitespace; dashes are kept (the server normalises
/// the code, including the optional `OMR-` prefix, before hashing).
String normalizeActivationCodeInput(String raw) =>
    raw.replaceAll(RegExp(r'\s+'), '').toUpperCase();
