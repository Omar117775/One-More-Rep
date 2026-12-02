/// Snapshot of the plan being bought: display labels exactly as the plans API
/// provided them, plus the ids the checkout API needs. Amounts shown at
/// checkout come from the server quote, never from these labels.
library;

import '../../data/contract/plan_codes_contract.dart';
import '../../localization/app_strings.dart';
import '../activation/plan_widgets.dart';
import '../coach/coach_models.dart';
import '../subscriptions/subscription.dart';
import '../subscriptions/subscription_labels.dart' as labels;
import '../../core/formatters.dart';

class CheckoutPlanPreview {
  const CheckoutPlanPreview({
    required this.planId,
    required this.name,
    required this.priceLabel,
    required this.durationLabel,
    this.description,
    this.includesWorkout = false,
    this.includesNutrition = false,
    this.relationshipId,
    this.service,
    this.celebration,
  });

  /// Platform plan from GET /activation/plans.
  factory CheckoutPlanPreview.fromActivationPlan(
    AppStrings strings,
    ActivationPlan plan,
  ) => CheckoutPlanPreview(
    planId: plan.id,
    celebration: PlanRedeemResult(plan: plan),
    name: plan.name,
    priceLabel: planPriceLabel(strings, plan),
    durationLabel: planDurationLabel(strings, plan),
    description: plan.description,
    includesWorkout: plan.includesWorkout,
    includesNutrition: plan.includesNutrition,
  );

  /// Coach service plan from the service-plans catalog.
  factory CheckoutPlanPreview.fromSubscriptionPlan(
    AppStrings strings,
    SubscriptionPlan plan, {
    required int relationshipId,
  }) => CheckoutPlanPreview(
    planId: plan.id,
    relationshipId: relationshipId,
    service: plan.service?.name,
    name: plan.name,
    priceLabel: formatMinorUnits(
      plan.price.minor,
      currency: plan.price.currency,
      locale: strings.localeName,
    ),
    durationLabel: labels.durationLabel(
      strings,
      plan.durationUnit,
      plan.durationValue,
    ),
    description: plan.description,
    includesWorkout: plan.service == CoachService.workout,
    includesNutrition: plan.service == CoachService.nutrition,
  );

  final int planId;

  /// Coach service plans only: the trainee-coach relationship and the
  /// service (`workout` | `nutrition`) the plan buys.
  final int? relationshipId;
  final String? service;

  /// Shown on the activation success screen for a platform plan.
  final PlanRedeemResult? celebration;

  final String name;
  final String priceLabel;
  final String durationLabel;
  final String? description;
  final bool includesWorkout;
  final bool includesNutrition;
}
